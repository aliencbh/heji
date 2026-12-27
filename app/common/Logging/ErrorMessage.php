<?php

namespace App\common\Logging;

final class ErrorMessage
{
    public static function redact(string $message): string
    {
        $message = trim(str_replace("\0", '', mb_substr($message, 0, 12000)));
        $credential = <<<'REGEX'
            ~\b([a-z0-9_.-]*(?:password|passwd|token|secret|api[-_]?key|credential)[a-z0-9_.-]*["']?\s*[:=]\s*)(?:"(?:\\.|[^"\\\r\n])*(?:"|$)|'(?:\\.|[^'\\\r\n])*(?:'|$)|[^\s,;&}]+)~i
            REGEX;
        $patterns = [
            '~\b((?:proxy-)?authorization|cookie|set-cookie)["\x27]?\s*:\s*[^\r\n]*~i' => '$1: [已遮盖]',
            '~\b(Bearer|Basic)\s+[^\s,;]+~i' => '$1 [已遮盖]',
            '~(://)[^/\s@"\x27]+@~i' => '$1[已遮盖]@',
            '~((?:https?://[^\s"\x27?]+|/[^\s"\x27?]*)\?)[^\s"\x27]*~i' => '$1[已遮盖]',
            $credential => '$1[已遮盖]',
        ];

        return preg_replace(array_keys($patterns), array_values($patterns), $message) ?? '[日志消息无法处理]';
    }
}
