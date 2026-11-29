<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Purchase extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['client_ref', 'user_id', 'product_id', 'quantity', 'note', 'status', 'created_at'];

    protected $casts = ['quantity' => 'integer', 'created_at' => 'immutable_datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
