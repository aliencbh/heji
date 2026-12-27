<?php

namespace App\common\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string|null $system_key
 * @property list<string> $pages
 */
final class BackendRole extends Model
{
    use HasUlids;

    public const DEVELOPER = 'developer';

    public const ADMINISTRATOR = 'administrator';

    protected $fillable = ['name', 'pages'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pages' => 'array'];
    }
}
