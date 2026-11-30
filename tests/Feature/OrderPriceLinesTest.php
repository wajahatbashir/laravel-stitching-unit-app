<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One order, several prices: 32 pcs where 16 are Rs 7,500 and 16 "with lining" are Rs 8,000. Totals stay on the order. */
class OrderPriceLinesTest extends TestCase
{
    use RefreshDatabase;

    private Customer $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'owner@example.com')->first());
        $this->c = Customer::create(['name' => 'Huma Qadeer', 'order_code' => 'HUM']);
    }

    private function store(array $lines, array $x = [])
    {
        return $this->postJson('/orders', $x + ['date' => '2026-11-18', 'customer_id' => $this->c->id, 'status' => 'pending', 'lines' => $lines]);
    }

    public function test_price_lines_give_the_order_its_total_pieces_amount_and_average_rate(): void
    {
        $this->store([
            ['description' => 'Normal', 'qty' => 16, 'rate' => 7500],
            ['description' => 'With lining', 'qty' => 16, 'rate' => 8000],
        ])->assertOk();

        $o = Order::first()->load('items');
        $this->assertSame(32, $o->qty);
        $this->assertEquals(248000, $o->amount);                     // 16 x 7,500 + 16 x 8,000
        $this->assertEquals(7750, $o->rate);                         // average
        $this->assertSame(['Normal', 'With lining'], $o->items->pluck('description')->all());
        $this->assertEquals([120000, 128000], $o->items->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertSame('Rs 7,500.00 – 8,000.00', $o->rateLabel());

        // list, page and the production cap all see 32 pieces; the order page lists both lines
        $this->get('/orders')->assertOk()->assertSee('Rs 7,500.00 – 8,000.00')->assertSee('248,000.00');
        $this->get("/orders/{$o->id}")->assertOk()->assertSee('Pieces & prices')->assertSee('With lining')->assertSee('128,000.00');
        $this->assertSame(35, \App\Support\Production::cap($o));     // 32 + 10 %
    }

    public function test_a_single_price_order_is_just_one_line_and_shows_one_rate(): void
    {
        $this->store([['qty' => 24, 'rate' => 8500]])->assertOk();
        $o = Order::first()->load('items');
        $this->assertSame(24, $o->qty);
        $this->assertEquals(204000, $o->amount);
        $this->assertEquals(8500, $o->rate);
        $this->assertSame('Rs 8,500.00', $o->rateLabel());
        $this->assertNull($o->items->first()->description);
    }

    public function test_bad_lines_are_rejected_and_nothing_is_saved(): void
    {
        $this->store([['qty' => 0, 'rate' => 100]])->assertStatus(422)->assertJsonValidationErrors('lines.0.qty');
        $this->store([['qty' => 5, 'rate' => 100], ['qty' => 'x', 'rate' => 100]])->assertStatus(422)->assertJsonValidationErrors('lines.1.qty');
        $this->store([['qty' => 5, 'rate' => -1]])->assertStatus(422)->assertJsonValidationErrors('lines.0.rate');
        $this->store([])->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->assertSame(0, Order::count());
    }

    public function test_editing_replaces_the_lines_and_the_totals_follow(): void
    {
        $this->store([['qty' => 32, 'rate' => 7500]])->assertOk();
        $o = Order::first();

        $this->putJson("/orders/{$o->id}", ['order_no' => $o->order_no, 'date' => '2026-11-18', 'customer_id' => $this->c->id, 'status' => 'pending',
            'lines' => [['description' => 'Normal', 'qty' => 20, 'rate' => 7500], ['description' => 'With lining', 'qty' => 12, 'rate' => 8000]]])->assertOk();
        $o = $o->fresh()->load('items');
        $this->assertSame(32, $o->qty);
        $this->assertEquals(246000, $o->amount);                     // 150,000 + 96,000
        $this->assertCount(2, $o->items);

        $this->putJson("/orders/{$o->id}", ['order_no' => $o->order_no, 'date' => '2026-11-18', 'customer_id' => $this->c->id, 'status' => 'pending',
            'lines' => [['qty' => 30, 'rate' => 7000]]])->assertOk();
        $o = $o->fresh()->load('items');
        $this->assertSame(30, $o->qty);
        $this->assertEquals(210000, $o->amount);
        $this->assertCount(1, $o->items);
    }

    public function test_an_older_order_without_lines_opens_as_one_line_that_keeps_its_total_and_old_flat_posts_still_work(): void
    {
        // an order from before price lines: qty 14, a manual total that is not qty x rate
        $o = Order::create(['order_no' => 'HUM-0002', 'date' => '2026-11-04', 'customer_id' => $this->c->id, 'qty' => 14, 'rate' => 7000, 'amount' => 100000, 'status' => 'pending']);
        $this->get("/orders/{$o->id}/edit")->assertOk()->assertSee('orderLines', false)->assertSee('7142.86', false);   // 100,000 / 14: the line reproduces the saved total

        // flat posts (older form / offline queue) keep working and clear any lines
        $this->postJson('/orders', ['date' => '2026-11-18', 'customer_id' => $this->c->id, 'status' => 'pending', 'qty' => 10, 'rate' => 500])->assertOk();
        $flat = Order::where('qty', 10)->first();
        $this->assertEquals(5000, $flat->amount);
        $this->assertSame(0, $flat->items()->count());
        $this->postJson('/orders', ['date' => '2026-11-18', 'customer_id' => $this->c->id, 'status' => 'pending', 'qty' => 10, 'rate' => 500, 'amount' => 4800])->assertOk();
        $this->assertEquals(4800, Order::where('amount', 4800)->first()->amount);          // the old manual total still wins on a flat post
        $this->postJson('/orders', ['date' => '2026-11-18', 'customer_id' => $this->c->id, 'status' => 'pending', 'rate' => 500])->assertStatus(422)->assertJsonValidationErrors('lines');
    }

    public function test_ticking_an_order_on_an_invoice_adds_one_line_per_price_line(): void
    {
        $this->store([['description' => 'Normal', 'qty' => 16, 'rate' => 7500], ['description' => 'With lining', 'qty' => 16, 'rate' => 8000]])->assertOk();
        $o = Order::first();
        $single = Order::create(['order_no' => 'HUM-0009', 'date' => '2026-11-18', 'customer_id' => $this->c->id, 'qty' => 5, 'rate' => 900, 'amount' => 4500, 'status' => 'pending']);

        $map = $this->get('/invoices/create')->viewData('extra')['orders'];
        $this->assertSame([['description' => 'Normal', 'qty' => 16, 'rate' => 7500.0], ['description' => 'With lining', 'qty' => 16, 'rate' => 8000.0]], $map[$o->id]['items']);
        $this->assertSame([], $map[$single->id]['items']);                                  // no lines: the invoice form falls back to qty x rate
        $this->get('/invoices/create')->assertOk()->assertSee('o.items', false);
    }

    public function test_deleting_an_order_removes_its_price_lines(): void
    {
        $this->store([['qty' => 5, 'rate' => 100], ['qty' => 6, 'rate' => 200]])->assertOk();
        $o = Order::first();
        $this->delete("/orders/{$o->id}")->assertRedirect();
        $this->assertSame(0, \DB::table('order_items')->count());
    }
}
