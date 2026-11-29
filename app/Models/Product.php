<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name', 'sku', 'price', 'stock', 'active', 'photo', 'description'];

    protected $casts = ['price' => 'decimal:2', 'stock' => 'integer', 'active' => 'boolean'];
}
