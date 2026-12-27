<?php

namespace App\common\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $scope
 * @property string $status
 * @property string $title
 * @property string|null $notes
 * @property array{passed: int, failed: int, errors: int, skipped: int}|null $summary
 * @property CarbonImmutable $created_at
 */
final class BackendTestLog extends Model
{
    public const STATUSES = [
        'passed' => '通过',
        'failed' => '失败',
        'skipped' => '跳过',
    ];

    protected $fillable = ['scope', 'status', 'title', 'notes', 'summary', 'report_hash'];

    /** @return array<string, string> */
    public static function scopes(string $module): array
    {
        $scopes = [
            'common' => '公共功能',
            'backend' => $module.'.laravel.backend',
        ];

        if (in_array($module, ['shop', 'stock'], true)) {
            $scopes['frontend'] = $module.'.laravel.frontend';
        }

        return $scopes;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['summary' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
