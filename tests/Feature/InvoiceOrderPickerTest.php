<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The invoice's Order list shows the chosen customer's orders only, and the server refuses a mismatch. */
class InvoiceOrderPickerTest extends TestCase
{
    use RefreshDatabase;

    private Customer $swa;
    private Customer $hum;
    private Order $a;
    private Order $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'owner@example.com')->first());
        $this->swa = Customer::create(['name' => 'Swaiba Rahman', 'order_code' => 'SWA']);
        $this->hum = Customer::create(['name' => 'Huma Qadeer', 'order_code' => 'HUM']);
        $this->a = Order::create(['order_no' => 'SWA-0006', 'date' => '2026-11-01', 'customer_id' => $this->swa->id, 'qty' => 24, 'rate' => 8500]);
        $this->b = Order::create(['order_no' => 'HUM-0001', 'date' => '2026-11-01', 'customer_id' => $this->hum->id, 'qty' => 16, 'rate' => 9000]);
    }

    private Order $c;

    private function save(Customer $c, $orders = null, array $x = [])
    {
        $ids = collect($orders instanceof Order ? [$orders] : ($orders ?? []))->map(fn ($o) => $o->id)->all();

        return $this->postJson('/invoices', $x + ['number' => 'T-'.uniqid(), 'date' => '2026-11-21', 'customer_id' => $c->id, 'order_ids' => $ids,
            'items' => [['description' => 'Stitching', 'qty' => 1, 'rate' => 100]]]);
    }

    public function test_form_embeds_each_orders_customer_so_the_list_can_be_filtered(): void
    {
        $r = $this->get('/invoices/create?customer_id='.$this->hum->id)->assertOk();
        $orders = $r->viewData('extra')['orders'];
        $this->assertSame($this->hum->id, $orders[$this->b->id]['customer_id']);
        $this->assertSame('Huma Qadeer', $orders[$this->b->id]['customer']);
        $r->assertSee('orderList()', false)->assertSee('Pick a customer to see only their orders')->assertSee('name="order_ids[]"', false);
        $r->assertDontSee('>SWA-0006</option>', false);       // no server-side option list, the list is built in the browser
    }

    public function test_several_orders_of_one_customer_go_on_one_invoice(): void
    {
        $a2 = Order::create(['order_no' => 'SWA-0007', 'date' => '2026-11-02', 'customer_id' => $this->swa->id, 'qty' => 10, 'rate' => 900]);

        $this->save($this->swa, [$this->a, $a2])->assertOk();
        $inv = Invoice::first();
        $this->assertNull($inv->order_id);                                                       // single-order column only for a one-order invoice
        $this->assertSame('SWA-0006, SWA-0007', $inv->orderNumbers());
        $this->assertEqualsCanonicalizing([$this->a->id, $a2->id], $inv->orders()->pluck('orders.id')->all());

        // each order knows about the invoice; the page, the PDF and the list show every order
        $this->assertSame([$inv->id], $this->a->invoices()->pluck('invoices.id')->all());
        $this->assertSame([$inv->id], $a2->invoices()->pluck('invoices.id')->all());
        $this->get("/invoices/{$inv->id}")->assertOk()->assertSee('Orders:', false)->assertSee('SWA-0006')->assertSee('SWA-0007');
        $html = view('invoices.pdf', ['inv' => Invoice::with('customer', 'orders.brand', 'items')->find($inv->id)])->render();
        $this->assertStringContainsString('Orders: SWA-0006, SWA-0007', $html);
        $this->get("/orders/{$a2->id}")->assertOk()->assertSee($inv->number);
        $this->get('/invoices')->assertOk()->assertSee('SWA-0006, SWA-0007');
        $this->get('/invoices?q=SWA-0007')->assertOk()->assertSee($inv->number);

        // an order with an invoice cannot be deleted
        $this->delete("/orders/{$a2->id}")->assertSessionHasErrors('delete');
    }

    public function test_one_order_keeps_the_single_order_column_and_legacy_posts_still_work(): void
    {
        $this->save($this->swa, $this->a)->assertOk();
        $inv = Invoice::first();
        $this->assertSame($this->a->id, $inv->order_id);
        $this->assertSame('SWA-0006', $inv->orderNumbers());

        // an older form / offline queue posts the single `order_id`
        $this->postJson('/invoices', ['number' => 'T-old', 'date' => '2026-11-21', 'customer_id' => $this->swa->id, 'order_id' => $this->a->id,
            'items' => [['description' => 'x', 'qty' => 1, 'rate' => 5]]])->assertOk();
        $this->assertSame('SWA-0006', Invoice::where('number', 'T-old')->first()->orderNumbers());
    }

    public function test_any_order_of_another_customer_is_rejected_and_nothing_is_saved(): void
    {
        $this->save($this->hum, $this->a)->assertStatus(422)->assertJsonValidationErrors('order_ids');
        $this->save($this->swa, $this->b)->assertStatus(422)->assertJsonValidationErrors('order_ids');
        $this->save($this->swa, [$this->a, $this->b])->assertStatus(422)->assertJsonValidationErrors('order_ids');   // one wrong order spoils it
        $this->assertSame(0, Invoice::count());

        $this->save($this->hum, null)->assertOk();            // orders stay optional
        $this->assertSame(0, Invoice::first()->orders()->count());
    }

    public function test_editing_keeps_the_saved_orders_and_can_change_them(): void
    {
        $a2 = Order::create(['order_no' => 'SWA-0007', 'date' => '2026-11-02', 'customer_id' => $this->swa->id, 'qty' => 10, 'rate' => 900]);
        $this->save($this->swa, [$this->a, $a2])->assertOk();
        $inv = Invoice::first();

        $r = $this->get("/invoices/{$inv->id}/edit")->assertOk();
        $this->assertEqualsCanonicalizing([(string) $this->a->id, (string) $a2->id], $r->viewData('extra')['pickedOrders']);

        $put = fn (array $ids) => $this->putJson("/invoices/{$inv->id}", ['number' => $inv->number, 'date' => '2026-11-21', 'customer_id' => $this->swa->id, 'order_ids' => $ids,
            'items' => [['description' => 'Stitching', 'qty' => 1, 'rate' => 100]]]);
        $put([$a2->id])->assertOk();                                       // back to one order: single-order column set again
        $this->assertSame($a2->id, $inv->fresh()->order_id);
        $this->assertSame('SWA-0007', $inv->fresh()->orderNumbers());
        $put([])->assertOk();                                              // none
        $this->assertNull($inv->fresh()->order_id);
        $this->assertSame(0, $inv->fresh()->orders()->count());
    }

    public function test_existing_single_order_invoices_are_copied_into_the_link_table_by_the_migration(): void
    {
        $this->save($this->swa, $this->a)->assertOk();
        \DB::table('invoice_orders')->delete();                           // as before the migration: only invoices.order_id knew the order
        $migration = require base_path('database/migrations/2026_11_30_000001_invoice_orders.php');
        $migration->up();                                                  // safe to re-run: the table exists, only the copy runs

        $this->assertSame([$this->a->id], Invoice::first()->orders()->pluck('orders.id')->all());
    }
}
