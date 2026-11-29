<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Recipe extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name', 'kind', 'family', 'method', 'adjustment', 'tasty', 'cooked'];

    protected $casts = ['tasty' => 'boolean', 'cooked' => 'boolean'];

    public function ingredients()
    {
        return $this->belongsToMany(Ingredient::class, 'recipe_items')->withPivot('quantity');
    }

    public function meals()
    {
        return $this->hasMany(Meal::class);
    }
}
