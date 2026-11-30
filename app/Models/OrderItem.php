<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One price line of an order: pieces at a rate (e.g. "With lining": 9 pcs × 8,000). */
class OrderItem extends Model
{
    protected $guarded = [];
    protected $casts = ['rate' => 'decimal:2', 'amount' => 'decimal:2'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
