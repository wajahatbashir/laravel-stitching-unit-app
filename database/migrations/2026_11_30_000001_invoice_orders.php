<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One invoice can bill several orders of the same customer. `invoice_orders` holds every order on an invoice (one row, or many);
 * `invoices.order_id` stays and is set only when the invoice has exactly one order (older code / links keep working).
 * Existing single-order links are copied into the new table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoice_orders')) {
            Schema::create('invoice_orders', function (Blueprint $t) {
                $t->id();
                $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
                $t->foreignId('order_id')->constrained()->restrictOnDelete();
                $t->timestamps();
                $t->unique(['invoice_id', 'order_id']);
            });
        }

        $now = now();
        DB::table('invoices')->whereNotNull('order_id')->orderBy('id')->get(['id', 'order_id'])->each(function ($i) use ($now) {
            DB::table('invoice_orders')->insertOrIgnore(['invoice_id' => $i->id, 'order_id' => $i->order_id, 'created_at' => $now, 'updated_at' => $now]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_orders');
    }
};
