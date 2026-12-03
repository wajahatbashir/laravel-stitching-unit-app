<?php

namespace Tests\Feature;

use App\Models\CashTransfer;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\Investment;
use App\Models\Investor;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Models\Worker;
use App\Models\WorkerPayment;
use App\Support\Finance;
use App\Support\PeriodLock;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Money log: every movement of Money available (bank + cash) with date, time entered and a running balance.
 *
 * Hand-calculated scenario (bank / cash):
 *   1 Nov  investment 100,000 bank                    bank 100,000   cash 0
 *   2 Nov  customer payment 50,000 bank               bank 150,000   cash 0
 *   3 Nov  moved 20,000 bank -> cash                  bank 130,000   cash 20,000   (total unchanged: 150,000)
 *   4 Nov  expense 10,000 cash                        bank 130,000   cash 10,000
 *   5 Nov  wages 5,000 cash                           bank 130,000   cash  5,000
 *   6 Nov  vendor payment 3,000 bank                  bank 127,000   cash  5,000
 *   7 Nov  withdrawal 2,000 bank                      bank 125,000   cash  5,000   -> money available 130,000
 *   8 Nov  expense 4,000 partly on credit, 1,500 paid in cash now                       -> bank 125,000, cash 3,500, total 128,500
 */
class MoneyLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        PeriodLock::flush();
        $this->actingAs(User::where('email', 'owner@example.com')->first());

        $inv = Investor::create(['name' => 'Founder']);
        $c = Customer::create(['name' => 'Test Boutique', 'order_code' => 'TBQ']);
        $w = Worker::create(['name' => 'Asif', 'is_active' => true]);
        $v = Vendor::create(['name' => 'Lace House']);

        $stamp = fn ($m, $at) => $m->forceFill(['created_at' => Carbon::parse($at), 'updated_at' => Carbon::parse($at)])->saveQuietly();
        $stamp(Investment::create(['investor_id' => $inv->id, 'type' => 'investment', 'mode' => 'bank', 'date' => '2026-11-01', 'amount' => 100000]), '2026-11-01 10:00:00');
        $stamp(CustomerPayment::create(['customer_id' => $c->id, 'date' => '2026-11-02', 'amount' => 50000, 'mode' => 'bank']), '2026-11-02 11:30:00');
        $stamp(CashTransfer::create(['date' => '2026-11-03', 'direction' => 'bank_to_cash', 'amount' => 20000]), '2026-11-03 09:15:00');
        $stamp(Expense::create(['type' => 'unit', 'title' => 'Thread', 'date' => '2026-11-04', 'amount' => 10000, 'base_amount' => 10000, 'payment_mode' => 'cash']), '2026-11-04 12:00:00');
        $stamp(WorkerPayment::create(['worker_id' => $w->id, 'type' => 'payment', 'date' => '2026-11-05', 'amount' => 5000, 'mode' => 'cash']), '2026-11-05 13:45:00');
        $stamp(VendorPayment::create(['vendor_id' => $v->id, 'date' => '2026-11-06', 'amount' => 3000, 'mode' => 'bank']), '2026-11-06 14:00:00');
        $stamp(Investment::create(['investor_id' => $inv->id, 'type' => 'withdrawal', 'mode' => 'bank', 'date' => '2026-11-07', 'amount' => 2000]), '2026-11-07 15:00:00');
        $stamp(Expense::create(['type' => 'unit', 'title' => 'Zips', 'date' => '2026-11-08', 'amount' => 4000, 'base_amount' => 4000, 'payment_mode' => 'partial', 'paid_now' => 1500, 'paid_via' => 'cash', 'vendor_id' => $v->id]), '2026-11-08 16:20:00');
    }

    public function test_log_ties_out_to_the_dashboard_balances_to_the_cent(): void
    {
        $cb = Finance::cashBank();
        $this->assertEquals(125000, $cb['bank']['balance']);
        $this->assertEquals(3500, $cb['cash']['balance']);

        $log = Finance::moneyLog();
        $this->assertCount(8, $log);
        $this->assertEquals($cb['bank']['balance'], round($log->sum('bank'), 2));            // bank effects add up to the bank balance
        $this->assertEquals($cb['cash']['balance'], round($log->sum('cash'), 2));            // cash effects add up to cash in hand
        $this->assertEquals(128500, round($log->sum(fn ($m) => $m['bank'] + $m['cash']), 2)); // a transfer moves money, it does not change the total

        $t = $log->firstWhere('transfer', true);
        $this->assertSame([-20000.0, 20000.0], [$t['bank'], $t['cash']]);
        $this->assertSame(['investment', 'customer_payment', 'transfer', 'expense', 'worker_payment', 'vendor_payment', 'withdrawal', 'expense'], $log->pluck('kind')->all());
        $this->assertSame('2026-11-08 16:20', $log->last()['entered']->format('Y-m-d H:i'));   // the time it was entered
    }

    public function test_page_shows_newest_first_with_running_balance_time_and_links(): void
    {
        $r = $this->get('/money-log')->assertOk();
        $r->assertSee('Money available')->assertSee('128,500.00')->assertSee('125,000.00')->assertSee('3,500.00');
        $r->assertSee('Zips')->assertSee('Thread')->assertSee('Founder')->assertSee('Cash taken out of the bank')->assertSee('Bank → Cash');
        $r->assertSee('16:20');                                                                      // time entered
        $r->assertSeeInOrder(['Zips', 'Withdrawal / return', 'Lace House', 'Wages paid', 'Thread', 'Cash taken out of the bank', 'Customer payment', 'Investment']);

        $rows = $r->viewData('rows');
        $this->assertSame(128500.0, $rows[0]['balance']);                                           // newest row = balance now
        $this->assertSame(100000.0, $rows[7]['balance']);                                           // oldest row
        $this->assertSame(150000.0, $rows[5]['balance']);                                           // after the transfer the TOTAL is unchanged (150,000)
        $this->assertTrue($rows[5]['moved']);
        $this->assertStringContainsString('/expenses/', $r->getContent());                          // rows link to their record
        $this->assertStringContainsString('/worker-payments/', $r->getContent());
    }

    public function test_filters_keep_the_balance_real_and_summarise_the_period(): void
    {
        // date range: 4-7 Nov. Opening = balance before 4 Nov (150,000 total); in 0; out 10,000 + 5,000 + 3,000 + 2,000
        $r = $this->get('/money-log?date_from=2026-11-04&date_to=2026-11-07')->assertOk();
        $this->assertSame(['opening' => 150000.0, 'in' => 0.0, 'out' => 20000.0, 'closing' => 130000.0], $r->viewData('sum'));
        $this->assertSame(4, $r->viewData('count'));
        $r->assertDontSee('Zips')->assertDontSee('Test Boutique');   // ("Customer payment" is also a menu item, so look for the name)

        // money in only (the transfer is neither in nor out of the total)
        $in = $this->get('/money-log?dir=in')->viewData('rows')->items();
        $this->assertSame(['customer_payment', 'investment'], collect($in)->pluck('kind')->all());                    // newest first; the transfer is not "money in"
        $this->assertSame(['transfer'], collect($this->get('/money-log?account=cash&dir=in')->viewData('rows')->items())->pluck('kind')->all());   // ...but it is money in to the CASH account
        $this->assertSame(0, $this->get('/money-log?dir=out&q=zzz')->viewData('count'));

        // search
        $this->assertSame(1, $this->get('/money-log?q=thread')->viewData('count'));

        // account views: bank sees the transfer as money OUT, cash as money IN; balances are that account's real balance
        $bank = $this->get('/money-log?account=bank')->assertOk();
        $this->assertSame(5, $bank->viewData('count'));                                             // investment, customer payment, transfer, vendor payment, withdrawal (no cash items)
        $b = collect($bank->viewData('rows')->items());
        $this->assertSame(125000.0, $b->first()['balance']);
        $this->assertSame(['in' => 150000.0, 'out' => 25000.0], ['in' => $bank->viewData('sum')['in'], 'out' => $bank->viewData('sum')['out']]);   // out = 20,000 moved + 3,000 + 2,000

        $cash = $this->get('/money-log?account=cash')->assertOk();
        $c = collect($cash->viewData('rows')->items());
        $this->assertSame(4, $cash->viewData('count'));                                             // the transfer in, the cash expense, the wages, the part-paid expense
        $this->assertSame(3500.0, $c->first()['balance']);
        $this->assertSame(['in' => 20000.0, 'out' => 16500.0], ['in' => $cash->viewData('sum')['in'], 'out' => $cash->viewData('sum')['out']]);        // out = 10,000 + 5,000 + 1,500
        $this->assertSame(3500.0, $cash->viewData('sum')['closing']);
    }

    public function test_history_before_the_first_filter_date_is_not_lost_and_a_quiet_period_keeps_the_balance(): void
    {
        $r = $this->get('/money-log?date_from=2026-12-01')->assertOk();                             // nothing after 8 Nov
        $this->assertSame(['opening' => 128500.0, 'in' => 0.0, 'out' => 0.0, 'closing' => 128500.0], $r->viewData('sum'));
        $r->assertSee('No movements match your filters');
        $this->assertSame(0, $this->get('/money-log?date_to=2026-10-01')->viewData('count'));
        $this->assertSame(0.0, $this->get('/money-log?date_to=2026-10-01')->viewData('sum')['closing']);
        $this->get('/money-log?date_from=garbage&date_to=%00')->assertOk();                         // bad dates are ignored, never an error
    }

    public function test_export_has_every_row_and_the_period_totals(): void
    {
        Excel::fake();
        Excel::matchByRegex();
        $this->get('/money-log?export=xlsx')->assertOk();
        Excel::assertDownloaded('/money-log-.*\.xlsx/', function ($x) {
            $rows = collect($x->array());
            $this->assertSame(['Date', 'Entered', 'Account', 'Details', 'Money in', 'Money out', 'Balance'], $x->headings());
            $this->assertTrue($rows->contains(fn ($r) => $r[0] === 'Closing balance' && $r[1] == 128500.0));
            $this->assertTrue($rows->contains(fn ($r) => str_contains((string) ($r[3] ?? ''), 'Zips') && $r[6] == 128500.0));

            return true;
        });
        $this->get('/money-log?export=pdf&account=cash')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_only_people_who_may_see_the_money_position_can_open_it(): void
    {
        auth()->logout();
        $u = User::create(['name' => 'Worker', 'email' => 'w@x.test', 'password' => 'secret123']);
        $u->assignRole('User');
        $this->actingAs($u)->get('/money-log')->assertForbidden();

        $u->givePermissionTo('reports.cash');
        $this->actingAs($u->fresh())->get('/money-log')->assertOk();
        // without edit permission the rows are plain text (no link to the record's edit form)
        $this->assertStringNotContainsString('/investments/', $this->get('/money-log')->getContent());
    }

    public function test_dashboard_card_links_to_the_log_and_keeps_its_note_in_a_tooltip(): void
    {
        $r = $this->get('/dashboard')->assertOk();
        $r->assertSee(route('money.index'), false)->assertSee('View money log')->assertSee('role="tooltip"', false)->assertSee('Bank + cash together.');
        $r->assertSee('bank Rs 125,000.00 · cash Rs 3,500.00');                                      // the split now lives in the tooltip

        // negative cash (the owner's real situation): the tooltip carries the hint and the ⓘ turns amber
        Expense::create(['type' => 'unit', 'title' => 'Big', 'date' => '2026-11-09', 'amount' => 20000, 'base_amount' => 20000, 'payment_mode' => 'cash']);
        $this->get('/dashboard')->assertOk()->assertSee('record the cash you took from the bank')->assertSee('text-amber-700 hover:text-amber-800', false);
        $this->get('/money-log')->assertOk()->assertSee('Cash in hand is below zero');
    }

    public function test_sort_order_and_records_per_page(): void
    {
        // default: newest first, 50 per page; the balance column is the real balance either way
        $d = $this->get('/money-log')->assertOk();
        $this->assertSame('desc', $d->viewData('order'));
        $this->assertSame(50, $d->viewData('per'));
        $this->assertSame([25, 50, 100, 200, 500], $d->viewData('perOptions'));
        $this->assertSame([128500.0, 100000.0], [$d->viewData('rows')[0]['balance'], $d->viewData('rows')[7]['balance']]);
        $d->assertSee('Showing')->assertSee('1–8')->assertSeeInOrder(['Zips', 'Investment']);

        // oldest first: the investment comes first with ITS balance (100,000); the newest ends the list at 128,500
        $a = $this->get('/money-log?order=asc')->assertOk();
        $this->assertSame('asc', $a->viewData('order'));
        $rows = $a->viewData('rows');
        $this->assertSame(['investment', 'expense'], [$rows[0]['kind'], $rows[7]['kind']]);
        $this->assertSame([100000.0, 128500.0], [$rows[0]['balance'], $rows[7]['balance']]);
        $a->assertSeeInOrder(['Investment', 'Zips'])->assertSee('Oldest first.');
        $this->assertSame($d->viewData('sum'), $a->viewData('sum'));                          // the totals do not depend on the sort

        // records per page: every offered size is accepted; the paginator reports the total, whatever the size
        $p = $this->get('/money-log?per=25&order=asc')->viewData('rows');
        $this->assertSame(25, $p->perPage());
        $this->assertSame(8, $p->total());
        $this->assertSame(1, $p->firstItem());
        $this->assertSame(100, $this->get('/money-log?per=100')->viewData('per'));
        $this->assertSame(500, $this->get('/money-log?per=500')->viewData('per'));

        // anything outside the offered sizes falls back to 50; a bad sort falls back to newest first
        $x = $this->get('/money-log?per=7&order=sideways')->viewData('per');
        $this->assertSame(50, $x);
        $this->assertSame('desc', $this->get('/money-log?order=sideways')->viewData('order'));

        // the paging links keep the chosen filters (sort, size, account)
        Expense::create(['type' => 'unit', 'title' => 'More 1', 'date' => '2026-11-09', 'amount' => 1, 'base_amount' => 1, 'payment_mode' => 'bank']);
        $links = $this->get('/money-log?per=25&order=asc&account=bank')->viewData('rows');
        $this->assertStringContainsString('per=25', $links->url(2));
        $this->assertStringContainsString('order=asc', $links->url(2));
        $this->assertStringContainsString('account=bank', $links->url(2));

        // export follows the chosen order and includes every row, not just one page
        Excel::fake();
        Excel::matchByRegex();
        $this->get('/money-log?export=xlsx&order=asc&per=25')->assertOk();
        Excel::assertDownloaded('/money-log-.*\.xlsx/', function ($x) {
            $rows = collect($x->array())->filter(fn ($r) => is_numeric($r[6] ?? null) && $r[0] !== 'Closing balance')->values();
            $this->assertCount(9, $rows);                                                      // 8 movements + the extra expense, whatever the page size
            $this->assertStringContainsString('Founder', $rows->first()[3]);                   // oldest first

            return true;
        });
    }
}
