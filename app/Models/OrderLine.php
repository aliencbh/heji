<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderLine extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'order_lines';

    protected $fillable = ['order_id', 'product_id', 'name', 'price', 'quantity'];

    protected $casts = ['price' => 'decimal:2', 'quantity' => 'integer'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
