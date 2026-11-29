<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ingredient extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name', 'unit', 'notes', 'weekly', 'storable', 'marinate', 'vacuum', 'storage', 'reserve', 'remaining'];

    protected $casts = ['weekly' => 'boolean', 'storable' => 'boolean', 'marinate' => 'boolean', 'vacuum' => 'boolean', 'reserve' => 'decimal:3', 'remaining' => 'decimal:3'];

    public function recipes()
    {
        return $this->belongsToMany(Recipe::class, 'recipe_items')->withPivot('quantity');
    }
}
