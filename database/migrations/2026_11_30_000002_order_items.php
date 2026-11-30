<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An order can have several price lines (e.g. 16 pcs at Rs 7,500 and 16 pcs "with lining" at Rs 8,000).
 * orders.qty / orders.amount stay as the TOTALS (and orders.rate as the average), so production, deliveries, reports and costing are unchanged.
 * Existing orders get no lines until they are edited and saved (their qty / rate / amount keep working as they are).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('description', 120)->nullable();
            $t->unsignedInteger('qty');
            $t->decimal('rate', 12, 2)->default(0);
            $t->decimal('amount', 14, 2)->default(0);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
