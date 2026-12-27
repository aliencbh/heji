<?php

namespace App\common\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property bool $enabled
 * @property int $interval_minutes
 * @property int|null $updated_by
 * @property CarbonImmutable $updated_at
 */
final class BackendDatabaseBackupSetting extends Model
{
    public const SINGLETON_ID = 1;

    protected $table = 'backend_backup_settings';

    protected $fillable = ['enabled', 'interval_minutes', 'updated_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'interval_minutes' => 'integer',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
