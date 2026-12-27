<?php

namespace App\common\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $kind
 * @property string $level
 * @property string $source
 * @property string $message
 * @property string|null $notes
 * @property bool $resolved
 * @property string|null $fingerprint
 * @property CarbonImmutable $occurred_at
 */
final class BackendErrorLog extends Model
{
    public const KINDS = [
        'laravel' => 'Laravel',
        'php' => 'PHP',
        'nginx' => 'Nginx',
        'postgresql' => 'PostgreSQL',
        'redis' => 'Redis',
        'docker' => '其他容器',
        'manual' => '人工记录',
    ];

    public const LEVELS = [
        'emergency' => '紧急',
        'alert' => '告警',
        'critical' => '严重',
        'error' => '错误',
        'warning' => '警告',
    ];

    protected $fillable = ['level', 'message', 'notes', 'resolved'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'resolved' => 'boolean',
        ];
    }
}
