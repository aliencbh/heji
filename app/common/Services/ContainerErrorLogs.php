<?php

namespace App\common\Services;

use App\common\Logging\ErrorMessage;
use App\common\Models\BackendErrorLog;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ContainerErrorLogs
{
    public const SOURCES = ['heji.php', 'heji.nginx', 'heji.postgresql', 'heji.redis', 'heji.docker'];

    private const LEVEL_PATTERN = '/\b(emergency|emerg|panic|alert|critical|crit|fatal(?: error)?|error|err|warning|warn|log|info|notice|detail|hint|statement|debug\d*|deprecated)(?=\s*[:\]]|\s{2,})/i';

    /** @param list<mixed> $events */
    public function receive(string $tag, array $events): void
    {
        $rows = [];
        foreach ($events as $event) {
            if (is_array($event) && ($row = $this->normalize(Str::after($tag, 'heji.'), $event)) !== null) {
                $rows[$row['fingerprint']] = $row;
            }
        }

        if ($rows === []) {
            return;
        }

        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, 200) as $batch) {
                DB::table('backend_error_logs')->insertOrIgnore($batch);
            }
        }, attempts: 3);
    }

    /**
     * @param  array<mixed>  $event
     * @return array{kind: string, level: string, source: string, message: string, occurred_at: string, fingerprint: string, created_at: CarbonImmutable, updated_at: CarbonImmutable}|null
     */
    private function normalize(string $kind, array $event): ?array
    {
        $raw = $event['log'] ?? null;
        $timestamp = $event['event_time'] ?? null;

        if (! is_string($raw) || trim($raw) === '' || ! is_string($timestamp)
            || preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:?\d{2})\z/D', $timestamp) !== 1) {
            return null;
        }

        try {
            $eventTime = CarbonImmutable::parse($timestamp)->utc();
            if ($eventTime->year < 1970 || $eventTime->year > 9999) {
                return null;
            }

            $occurred = $eventTime->format('Y-m-d H:i:s.uP');
        } catch (InvalidFormatException) {
            return null;
        }

        $stream = ($event['source'] ?? null) === 'stderr' ? 'stderr' : 'stdout';
        $name = is_string($event['container_name'] ?? null) ? ltrim($event['container_name'], '/') : '';
        $name = preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.-]{0,119}\z/D', $name) === 1 ? $name : $kind;
        $identity = $event['container_id'] ?? null;
        $identity = is_string($identity) && preg_match('/\A[a-f0-9]{12,64}\z/D', $identity) === 1 ? $identity : $name;

        // PHP-FPM can wrap the one-line Laravel record in its worker stderr envelope.
        $fragment = mb_substr($raw, 0, 100000);
        $candidate = trim($fragment);
        $payload = json_decode($candidate, true, 16);
        if (! is_array($payload) && $kind === 'php' && preg_match('/({.*})/s', $fragment, $wrapped) === 1) {
            $payload = json_decode($wrapped[1], true, 16);
        }

        $structuredLevel = is_array($payload) ? ($payload['level_name'] ?? $payload['level'] ?? null) : null;
        $level = is_string($structuredLevel) ? $this->level(strtolower($structuredLevel)) : $this->plainLevel($kind, $fragment, $stream);
        if ($level === null) {
            return null;
        }

        if ($kind === 'php' && is_array($payload) && ($payload['heji_origin'] ?? null) === 'laravel') {
            $kind = 'laravel';
        }

        $body = is_array($payload) ? ($payload['message'] ?? $payload['msg'] ?? null) : null;
        if (! is_string($body)) {
            // Unknown structured fields frequently contain request headers, contexts or credentials.
            $body = is_array($payload) ? '容器发出结构化日志' : Str::before($fragment, "\n");
        }

        $now = CarbonImmutable::now();
        $message = ErrorMessage::redact($body);

        return [
            'kind' => $kind,
            'level' => $level,
            'source' => $name,
            'message' => $message === '' ? '容器未提供日志消息' : $message,
            'occurred_at' => $occurred,
            'fingerprint' => hash('sha256', json_encode([$kind, $identity, $stream, $occurred, $raw], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function plainLevel(string $kind, string $line, string $stream): ?string
    {
        $first = Str::before($line, "\n");
        if ($kind === 'redis' && preg_match('/^\d+:[A-Z]\s+.+?\s([#*.-])\s/', $first, $redis) === 1) {
            return $redis[1] === '#' ? 'warning' : null;
        }

        if (preg_match(self::LEVEL_PATTERN, $first, $matches) === 1) {
            return $this->level(strtolower($matches[1]));
        }

        return $stream === 'stderr' ? 'error' : null;
    }

    private function level(string $name): ?string
    {
        $level = match ($name) {
            'emerg', 'panic' => 'emergency',
            'crit', 'fatal', 'fatal error' => 'critical',
            'err' => 'error',
            'warn' => 'warning',
            default => $name,
        };

        return isset(BackendErrorLog::LEVELS[$level]) ? $level : null;
    }
}
