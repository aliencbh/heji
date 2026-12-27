<?php

namespace App\common\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $source_table
 * @property string $operation
 * @property int|null $actor_id
 * @property string|null $record_key
 * @property Carbon $occurred_at
 * @property array<string, mixed>|null $before_data
 * @property array<string, mixed>|null $after_data
 */
final class DatabaseAuditEntry extends Model
{
    public $timestamps = false;

    protected $table = 'heji_database_audit';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'actor_id' => 'integer',
            'occurred_at' => 'datetime',
            'before_data' => 'array',
            'after_data' => 'array',
        ];
    }
}
