<?php

namespace App\common\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $file_name
 * @property string $status
 * @property int|null $file_size
 * @property string|null $sha256
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $failure_message
 * @property int|null $created_by
 */
final class BackendDatabaseBackup extends Model
{
    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const STATUSES = [
        self::RUNNING => '进行中',
        self::COMPLETED => '已完成',
        self::FAILED => '失败',
    ];

    protected $fillable = [
        'file_name',
        'status',
        'file_size',
        'sha256',
        'started_at',
        'completed_at',
        'failure_message',
        'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
