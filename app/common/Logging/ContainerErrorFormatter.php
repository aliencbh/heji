<?php

namespace App\common\Logging;

use Illuminate\Database\QueryException;
use Monolog\Formatter\FormatterInterface;
use Monolog\LogRecord;

final class ContainerErrorFormatter implements FormatterInterface
{
    public function format(LogRecord $record): string
    {
        $message = ($record->context['exception'] ?? null) instanceof QueryException
            ? 'Laravel 数据库查询失败'
            : ErrorMessage::redact($record->message);

        return json_encode([
            'heji_origin' => 'laravel',
            'level_name' => strtolower($record->level->getName()),
            'message' => $message,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }

    /** @param array<LogRecord> $records */
    public function formatBatch(array $records): string
    {
        return implode('', array_map($this->format(...), $records));
    }
}
