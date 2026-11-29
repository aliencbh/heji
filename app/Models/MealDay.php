<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MealDay extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'meal_days';

    protected $fillable = ['day', 'skipped', 'rule_day'];

    protected $casts = ['day' => 'immutable_date', 'rule_day' => 'immutable_date', 'skipped' => 'boolean'];
}
