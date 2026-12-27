<?php

namespace App\common\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $name
 * @property bool $active
 */
final class BackendCategory extends Model
{
    protected $fillable = ['name', 'active'];

    protected $casts = ['active' => 'boolean'];
}
