<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\GarmentType;
use App\Models\Order;
use App\Models\ProductionLog;
use App\Models\ProductionReject;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAdjustment;
use App\Support\Finance;
use App\Support\Production;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-07 12:00:00');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'owner@example.com')->first();
        $c = Customer::create(['name' => 'Brand A']);
        $this->order = Order::create(['order_no' => 'ORD-1', 'date' => '2026-09-20', 'customer_id' => $c->id, 'qty' => 1000, 'status' => 'pending',
            'collection_name' => 'Eid Lawn', 'due_date' => '2026-10-05']);
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function log(string $stage, int $qty, array $x = [])
    {
        return $this->postJson('/production-logs', ['order_id' => $this->order->id, 'stage' => $stage, 'date' => '2026-10-06', 'qty' => $qty] + $x);
    }

    public function test_stage_counts_progress_and_over_quantity_guard(): void
    {
        $this->log('cutting', 1000)->assertOk();
        $this->log('stitching', 400)->assertOk();
        $this->log('finishing', 120)->assertOk();
        $this->assertSame('in_progress', $this->order->fresh()->status);   // first log starts the order

        $s = Production::summary($this->order->fresh());
        $this->assertSame(['cutting' => 1000, 'stitching' => 400, 'finishing' => 120, 'quality' => 0, 'packing' => 0], $s['stages']);
        $this->assertSame('finishing', $s['current']);
        $this->assertSame(30, $s["percent"]);

        // 10 % tolerance on the order quantity: 400 + 700 = 1100 ok, one more is refused
        $this->log('stitching', 700)->assertOk();
        $this->log('stitching', 1)->assertStatus(422)->assertJsonValidationErrors('qty');
        $this->log('stitching', 0)->assertStatus(422);
        $this->assertSame(1100, Production::summary($this->order->fresh())['stages']['stitching']);

        // editing an entry is checked against the rest, not against itself
        $e = \App\Models\ProductionLog::where('stage', 'finishing')->first();
        $this->putJson("/production-logs/{$e->id}", ['order_id' => $this->order->id, 'stage' => 'finishing', 'date' => '2026-10-06', 'qty' => 1100])->assertOk();
        $this->putJson("/production-logs/{$e->id}", ['order_id' => $this->order->id, 'stage' => 'finishing', 'date' => '2026-10-06', 'qty' => 1101])->assertStatus(422);

        // idempotent offline replay
        $uuid = 'b1f0c7a0-0000-4000-8000-0000000000aa';
        $this->log('packing', 10, ['uuid' => $uuid])->assertOk();
        $this->log('packing', 10, ['uuid' => $uuid])->assertOk();
        $this->assertSame(10, Production::summary($this->order->fresh())['stages']['packing']);
    }

    public function test_board_and_dashboard_show_stage_and_late_orders(): void
    {
        $this->log('cutting', 500);
        $this->log('stitching', 200);
        $this->get('/production')->assertOk()->assertSee('ORD-1')->assertSee('Stitching')->assertSee('days late')->assertSee('Eid Lawn');
        $this->get('/production?customer_id=999')->assertOk()->assertDontSee('ORD-1');
        $this->get('/dashboard')->assertOk()->assertSee('Overdue orders')->assertSee('2 days late');
        $this->get("/orders/{$this->order->id}")->assertOk()->assertSee('Production')->assertSee('Log pieces');
    }

    public function test_board_has_completed_and_delivered_columns(): void
    {
        $c = $this->order->customer_id;
        $mk = fn ($no, $status, $x = []) => Order::create(['order_no' => $no, 'date' => '2026-09-20', 'customer_id' => $c, 'qty' => 10, 'status' => $status] + $x);
        $done = $mk('ORD-DONE', 'completed');
        $recent = $mk('ORD-RECENT', 'delivered');
        $old = $mk('ORD-OLD', 'delivered');
        $mk('ORD-CANCELLED', 'cancelled');
        \App\Models\Delivery::create(['order_id' => $recent->id, 'challan_no' => 'DC-R', 'date' => '2026-10-01', 'qty' => 10]);
        \App\Models\Delivery::create(['order_id' => $old->id, 'challan_no' => 'DC-O', 'date' => '2026-08-01', 'qty' => 10]);

        $r = $this->get('/production')->assertOk();
        $this->assertSame(['new', 'cutting', 'stitching', 'finishing', 'quality', 'packing', 'completed', 'delivered'], array_keys($r->viewData('columns')));
        $r->assertSee('Completed')->assertSee('Delivered');
        $cards = fn ($k) => collect($r->viewData('cards')[$k])->map(fn ($x) => $x['order']->order_no)->all();
        $this->assertSame(['ORD-DONE'], $cards('completed'));
        $this->assertSame(['ORD-RECENT'], $cards('delivered'));        // delivered 6 days ago; ORD-OLD (2 months ago) is hidden
        $this->assertContains('ORD-1', $cards('new'));
        $r->assertDontSee('ORD-OLD')->assertDontSee('ORD-CANCELLED');

        $all = $this->get('/production?all=1')->assertOk();
        $this->assertEqualsCanonicalizing(['ORD-RECENT', 'ORD-OLD'], collect($all->viewData('cards')['delivered'])->map(fn ($x) => $x['order']->order_no)->all());
        $all->assertDontSee('ORD-CANCELLED');
    }

    public function test_partly_delivered_order_sits_where_the_undelivered_pieces_are_and_offers_a_prefilled_deliver_link(): void
    {
        $this->order->update(['qty' => 32]);
        $this->log('cutting', 32)->assertOk();
        $this->log('packing', 18)->assertOk();

        // 18 packed, none delivered yet: the card is in Packing, 18 are ready for a challan
        $s = Production::summary($this->order->fresh());
        $this->assertSame('packing', $s['current']);
        $this->assertSame(18, $s['ready']);
        $r = $this->get('/production')->assertOk();
        $this->assertSame([$this->order->id], collect($r->viewData('cards')['packing'])->map(fn ($c) => $c['order']->id)->all());
        $r->assertSee('18 pcs finished, ready to deliver')->assertSee('Deliver');
        $this->assertStringContainsString('/deliveries/create?order_id='.$this->order->id.'&amp;qty=18', $r->getContent());

        // the prefilled link really opens the delivery form with the order and the 18 pieces
        $this->get('/deliveries/create?order_id='.$this->order->id.'&qty=18')->assertOk()
            ->assertSee('value="18"', false)->assertSee('selected', false);
        $this->postJson('/deliveries', ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => 18, 'vehicle' => 'Bike', 'received_by' => 'Mr Ali'])->assertOk();

        // after delivering them the 14 left are only cut: the card moves back to Cutting, nothing is "ready"
        $s = Production::summary($this->order->fresh());
        $this->assertSame('cutting', $s['current']);
        $this->assertSame('packing', $s['reached']);
        $this->assertSame(0, $s['ready']);
        $this->assertSame(18, $s['delivered']);
        $r = $this->get('/production')->assertOk();
        $this->assertSame([$this->order->id], collect($r->viewData('cards')['cutting'])->map(fn ($c) => $c['order']->id)->all());
        $this->assertSame([], $r->viewData('cards')['packing']);
        $r->assertSee('18 delivered')->assertSee('14 remaining')->assertDontSee('ready to deliver');
    }

    public function test_delivered_pieces_with_nothing_else_logged_leave_the_order_not_started_and_the_log_form_points_to_deliveries(): void
    {
        $this->postJson('/deliveries', ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => 1])->assertOk();   // 1 of 1000, no stage logs
        $s = Production::summary($this->order->fresh());
        $this->assertNull($s['current']);
        $this->assertSame(0, $s['ready']);
        $r = $this->get('/production')->assertOk();
        $this->assertSame([$this->order->id], collect($r->viewData('cards')['new'])->map(fn ($c) => $c['order']->id)->all());

        $this->get('/production-logs/create')->assertOk()->assertSee('record it under Deliveries');
    }

    public function test_remaining_pieces_and_where_they_are_are_worked_out_from_ordered_minus_delivered(): void
    {
        $send = fn (int $n) => $this->postJson('/deliveries', ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => $n])->assertOk();
        $this->order->update(['qty' => 32]);

        // nothing but cutting: all 32 are cut, none finished → 20% through (32 of 5 x 32)
        $this->log('cutting', 32)->assertOk();
        $s = Production::summary($this->order->fresh());
        $this->assertSame(32, $s['remaining']);
        $this->assertSame(['new' => 0, 'cutting' => 32, 'stitching' => 0, 'finishing' => 0, 'quality' => 0, 'packing' => 0], $s['with_us']);
        $this->assertSame(0, $s['ready']);
        $this->assertSame(20, $s['percent']);

        // 18 delivered: 14 remain and they are only cut. "Ready" is NOT 14 (cut pieces are not finished garments); 65% = (32 + 4 x 18) / 160
        $send(18);
        $s = Production::summary($this->order->fresh());
        $this->assertSame(14, $s['remaining']);
        $this->assertSame(['new' => 0, 'cutting' => 14, 'stitching' => 0, 'finishing' => 0, 'quality' => 0, 'packing' => 0], $s['with_us']);
        $this->assertSame(0, $s['ready']);
        $this->assertSame(65, $s['percent']);
        $r = $this->get('/production')->assertOk()->assertSee('18 delivered')->assertSee('14 remaining')->assertSee('Cut 14')->assertDontSee('ready to deliver');
        $this->assertSame([$this->order->id], collect($r->viewData('cards')['cutting'])->map(fn ($c) => $c['order']->id)->all());
        $this->get("/orders/{$this->order->id}")->assertOk()->assertSee('18 delivered')->assertSee('14 remaining');
    }

    public function test_skipped_stages_still_place_the_pieces_and_nothing_logged_means_not_started(): void
    {
        $this->order->update(['qty' => 32]);
        $this->log('cutting', 32)->assertOk();
        $this->log('packing', 18)->assertOk();          // stitching / finishing never logged: those 18 still passed them
        $s = Production::summary($this->order->fresh());
        $this->assertSame(['new' => 0, 'cutting' => 14, 'stitching' => 0, 'finishing' => 0, 'quality' => 0, 'packing' => 18], $s['with_us']);
        $this->assertSame(18, $s['ready']);

        // HUM-0002 in the owner's words: 14 pieces, 1 delivered, nothing logged → 13 remaining, none started
        $c = $this->order->customer_id;
        $o2 = Order::create(['order_no' => 'ORD-2', 'date' => '2026-09-20', 'customer_id' => $c, 'qty' => 14, 'status' => 'pending']);
        $this->postJson('/deliveries', ['order_id' => $o2->id, 'date' => '2026-10-06', 'qty' => 1])->assertOk();
        $s = Production::summary($o2->fresh());
        $this->assertSame(13, $s['remaining']);
        $this->assertSame(13, $s['with_us']['new']);
        $this->assertSame(7, $s['percent']);            // 5 of 70
    }

    public function test_production_log_form_shows_the_orders_numbers_and_explains_the_pieces_field(): void
    {
        $this->order->update(['qty' => 14]);
        $this->postJson('/deliveries', ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => 1])->assertOk();
        $this->log('cutting', 14)->assertOk();

        $r = $this->get('/production-logs/create?order_id='.$this->order->id.'&stage=stitching')->assertOk();
        $r->assertSee('Pieces that finished this stage')->assertSee('logHelper', false)->assertSee('pieces still to finish', false)
            ->assertSee('just FINISHED', false);
        $d = $r->viewData('extra')['orders'][$this->order->id];
        $this->assertSame(['no' => 'ORD-1 · Brand A · Eid Lawn', 'qty' => 14, 'delivered' => 1, 'stages' => ['cutting' => 14]], collect($d)->only('no', 'qty', 'delivered', 'stages')->all());
        $this->assertNull($r->viewData('extra')['self']);

        $e = ProductionLog::first();
        $this->get("/production-logs/{$e->id}/edit")->assertOk();
        $this->assertSame(['order_id' => $this->order->id, 'stage' => 'cutting', 'qty' => 14], $this->get("/production-logs/{$e->id}/edit")->viewData('extra')['self']);
    }

    public function test_order_dropdowns_show_number_customer_brand_and_collection(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Bin Ilyas']);
        $this->order->update(['brand_id' => $brand->id, 'collection_name' => 'Florent']);
        $plain = Order::create(['order_no' => 'ORD-2', 'date' => '2026-09-20', 'customer_id' => $this->order->customer_id, 'qty' => 5, 'status' => 'pending']);
        $label = 'ORD-1 · Brand A · Bin Ilyas · Florent';

        $this->assertSame($label, order_label($this->order->fresh()));
        $this->assertSame('ORD-2 · Brand A', order_label($plain));                  // no brand / collection: just number and customer
        $this->assertSame($label, order_opts()[$this->order->id]);

        foreach (['/production-logs/create', '/deliveries/create', '/production-rejects/create', '/work-entries/create', '/stock/create'] as $url) {
            $this->get($url)->assertOk()->assertSee($label)->assertSee('ORD-2 · Brand A');
        }
        foreach (['/production-logs', '/deliveries', '/production-rejects', '/work-entries', '/expenses', '/stock'] as $url) {   // the Order filters too
            $this->get($url)->assertOk()->assertSee($label);
        }
        // fully delivered orders are not offered for a new delivery or a production entry, but stay in the list filters
        $this->order->update(['status' => 'delivered']);
        $this->get('/deliveries/create')->assertOk()->assertDontSee($label)->assertSee('ORD-2 · Brand A');
        $this->get('/production-logs/create')->assertOk()->assertDontSee($label);
        $this->get('/deliveries')->assertOk()->assertSee($label);
    }

    public function test_delivery_form_lists_only_orders_with_pieces_left_to_deliver(): void
    {
        $c = $this->order->customer_id;
        $cancelled = Order::create(['order_no' => 'ORD-X', 'date' => '2026-09-20', 'customer_id' => $c, 'qty' => 5, 'status' => 'cancelled']);
        $this->order->update(['qty' => 10]);

        $this->get('/deliveries/create')->assertOk()->assertSee('ORD-1')->assertDontSee('ORD-X');

        // delivering everything makes the order Delivered, and it drops out of the list
        $this->postJson('/deliveries', ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => 10])->assertOk();
        $this->assertSame('delivered', $this->order->fresh()->status);
        $this->get('/deliveries/create')->assertOk()->assertDontSee('ORD-1')->assertDontSee('ORD-X');
        $this->get('/deliveries/create?order_id='.$this->order->id)->assertOk()->assertDontSee('ORD-1 ·');

        // but the delivery that was already recorded can still be opened and edited, with its own order shown
        $d = Delivery::first();
        $this->get("/deliveries/{$d->id}/edit")->assertOk()->assertSee('ORD-1');
        $this->putJson("/deliveries/{$d->id}", ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => 10, 'challan_no' => $d->challan_no])->assertOk();
    }

    public function test_delivery_form_knows_what_is_waiting_to_go_for_each_order(): void
    {
        $c = $this->order->customer_id;
        $this->order->update(['qty' => 32]);                                                       // ORD-1: 32 pcs
        $this->log('cutting', 32)->assertOk();
        $this->log('packing', 18)->assertOk();                                                     // 18 finished
        $b = Order::create(['order_no' => 'ORD-B', 'date' => '2026-09-20', 'customer_id' => $c, 'qty' => 14, 'status' => 'pending']);   // nothing logged
        $this->postJson('/deliveries', ['order_id' => $b->id, 'date' => '2026-10-06', 'qty' => 1])->assertOk();                         // 1 delivered

        $r = $this->get('/deliveries/create')->assertOk()->assertSee('deliveryHelper', false);
        $o = $r->viewData('extra')['orders'];
        $this->assertSame(['qty' => 32, 'delivered' => 0, 'remaining' => 32, 'ready' => 18], $o[$this->order->id]);   // fill 18 (finished), alternative: all 32
        $this->assertSame(['qty' => 14, 'delivered' => 1, 'remaining' => 13, 'ready' => 0], $o[$b->id]);              // nothing finished: fill 13
        $this->assertFalse($r->viewData('extra')['editing']);

        // after delivering the 18, the ORD-1 numbers follow: 18 delivered, 14 remaining, nothing finished and waiting
        $this->postJson('/deliveries', ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => 18])->assertOk();
        $this->assertSame(['qty' => 32, 'delivered' => 18, 'remaining' => 14, 'ready' => 0], $this->get('/deliveries/create')->viewData('extra')['orders'][$this->order->id]);

        // editing: that delivery's own pieces are not counted as "already delivered"; no auto-fill
        $d = Delivery::where('order_id', $this->order->id)->first();
        $e = $this->get("/deliveries/{$d->id}/edit")->assertOk();
        $this->assertTrue($e->viewData('extra')['editing']);
        $this->assertSame(['qty' => 32, 'delivered' => 0, 'remaining' => 32, 'ready' => 18], $e->viewData('extra')['orders'][$this->order->id]);
    }

    public function test_rejects_can_deduct_from_worker_pay_and_stay_in_sync(): void
    {
        $g = GarmentType::where('name', 'Shirt')->first();
        $g->update(['default_rate' => 150]);
        $w = Worker::create(['name' => 'Ayesha', 'type' => 'freelancer', 'pay_cycle' => 'weekly']);
        $this->post('/work-entries', ['worker_id' => $w->id, 'garment_type_id' => $g->id, 'date' => '2026-10-01', 'qty' => 20])->assertRedirect(); // earns 3000
        $this->assertEquals(3000, $w->fresh()->balance());

        $base = ['order_id' => $this->order->id, 'kind' => 'reject', 'stage' => 'stitching', 'date' => '2026-10-06', 'qty' => 5, 'worker_id' => $w->id, 'reason' => 'stains'];

        // a deduction needs a responsible worker
        $this->postJson('/production-rejects', ['worker_id' => null, 'deduct_amount' => 500] + $base)->assertStatus(422)->assertJsonValidationErrors('worker_id');

        $this->postJson('/production-rejects', $base + ['deduct_amount' => 500])->assertOk();
        $r = ProductionReject::first();
        $this->assertEquals(2500, $w->fresh()->balance());                       // earned − deduction
        $this->assertSame('deduction', WorkerAdjustment::first()->type);
        $this->get("/workers/{$w->id}")->assertOk()->assertSee('Deduction')->assertSee('stains');
        $this->assertEquals(0, Finance::profitLoss('2026-10-01', '2026-10-31')['costs']);   // labour is a cost when PAID, nothing has been paid yet
        $this->assertEquals(2500, $w->fresh()->earned('2026-10-01', '2026-10-31'));          // …but 2,500 is what is owed after the deduction

        // changing the amount updates the same adjustment; clearing it removes it
        $this->putJson("/production-rejects/{$r->id}", $base + ['deduct_amount' => 800])->assertOk();
        $this->assertSame(1, WorkerAdjustment::count());
        $this->assertEquals(2200, $w->fresh()->balance());
        $this->putJson("/production-rejects/{$r->id}", $base + ['deduct_amount' => ''])->assertOk();
        $this->assertSame(0, WorkerAdjustment::count());
        $this->assertEquals(3000, $w->fresh()->balance());

        // deleting a reject removes its deduction as well
        $this->putJson("/production-rejects/{$r->id}", $base + ['deduct_amount' => 300])->assertOk();
        $this->assertEquals(2700, $w->fresh()->balance());
        $this->delete("/production-rejects/{$r->id}")->assertRedirect();
        $this->assertSame(0, WorkerAdjustment::count());
        $this->assertEquals(3000, $w->fresh()->balance());

        // rework is counted separately and needs no deduction
        $this->postJson('/production-rejects', ['kind' => 'rework'] + $base)->assertOk();
        $s = Production::summary($this->order->fresh());
        $this->assertSame([0, 5], [$s['rejected'], $s['rework']]);

        // manual bonus / deduction screen
        $this->postJson('/worker-adjustments', ['worker_id' => $w->id, 'type' => 'bonus', 'date' => '2026-10-06', 'amount' => 250, 'reason' => 'overtime'])->assertOk();
        $this->assertEquals(3250, $w->fresh()->balance());
    }

    public function test_deduction_needs_payment_permission_and_open_month(): void
    {
        $w = Worker::create(['name' => 'W', 'type' => 'freelancer', 'pay_cycle' => 'weekly']);
        $base = ['order_id' => $this->order->id, 'kind' => 'reject', 'date' => '2026-10-06', 'qty' => 1, 'worker_id' => $w->id];

        $worker = User::create(['name' => 'Floor', 'email' => 'f@x.com', 'password' => 'password123']);
        $worker->assignRole('User');                               // may log production, may not touch worker pay
        $this->actingAs($worker)->postJson('/production-rejects', $base + ['deduct_amount' => 100])->assertStatus(422)->assertJsonValidationErrors('deduct_amount');
        $this->actingAs($worker)->postJson('/production-rejects', $base)->assertOk();    // reject without a deduction is fine
        $this->actingAs($worker)->get('/deliveries')->assertForbidden();

        // a deduction dated in a closed month is blocked by month close
        $this->actingAs($this->owner);
        \App\Models\PeriodClosure::create(['month' => '2026-08-01']);
        \App\Support\PeriodLock::flush();
        $this->postJson('/production-rejects', ['date' => '2026-08-10', 'deduct_amount' => 50] + $base)->assertStatus(422)->assertJsonValidationErrors('period');
    }

    public function test_deliveries_challan_status_and_limits(): void
    {
        $send = fn (int $qty, array $x = []) => $this->postJson('/deliveries', ['order_id' => $this->order->id, 'date' => '2026-10-06', 'qty' => $qty, 'vehicle' => 'Bike 123', 'received_by' => 'Mr Ali'] + $x);

        $send(400)->assertOk();
        $d1 = Delivery::first();
        $this->assertSame('DC-0001', $d1->challan_no);
        $this->assertSame('in_progress', $this->order->fresh()->status);
        $this->assertSame(400, Production::summary($this->order->fresh())['delivered']);

        $send(701)->assertStatus(422)->assertJsonValidationErrors('qty');          // 400 + 701 > 1100
        $send(600)->assertOk();                                                     // completes the order
        $this->assertSame('delivered', $this->order->fresh()->status);
        $second = Delivery::latest('id')->first()->challan_no;        // numbered from the highest delivery id, so only its shape and uniqueness are fixed
        $this->assertMatchesRegularExpression('/^DC-\d{4}$/', $second);
        $this->assertNotSame('DC-0001', $second);

        // duplicate challan numbers (stale offline form) are renumbered, not rejected
        $send(1, ['challan_no' => 'DC-0001'])->assertOk();
        $this->assertSame(3, Delivery::distinct('challan_no')->count());

        // pages and the PDF
        $this->get("/deliveries/{$d1->id}")->assertOk()->assertSee('DC-0001')->assertSee('Mr Ali')->assertSee('Challan PDF');
        $pdf = $this->get("/deliveries/{$d1->id}/pdf");
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get('/deliveries')->assertOk()->assertSee($second);

        // deleting a delivery re-opens a fully delivered order
        $last = Delivery::latest('id')->first();
        $this->delete("/deliveries/{$last->id}")->assertRedirect();
        $this->delete('/deliveries/'.Delivery::where('qty', 600)->first()->id)->assertRedirect();
        $this->assertSame('in_progress', $this->order->fresh()->status);
    }

    public function test_reports_and_daily_overdue_alert(): void
    {
        $this->log('stitching', 300);
        $this->postJson('/production-rejects', ['order_id' => $this->order->id, 'kind' => 'reject', 'date' => '2026-10-06', 'qty' => 7])->assertOk();

        $this->get('/reports/production')->assertOk()->assertSee('ORD-1')->assertSee('LATE');
        $this->get('/reports/production?export=xlsx')->assertOk();
        $this->get('/reports/production?export=pdf')->assertOk();
        $this->get('/reports/quality')->assertOk()->assertSee('Rejected pieces');
        $this->get('/reports/quality?export=xlsx')->assertOk();

        $this->artisan('lumiere:due-orders')->assertSuccessful();
        $note = $this->owner->notifications()->get()->first(fn ($n) => str_contains($n->data['title'], 'late'));
        $this->assertNotNull($note);
        $this->assertStringContainsString('ORD-1', $note->data['title']);
    }
}
