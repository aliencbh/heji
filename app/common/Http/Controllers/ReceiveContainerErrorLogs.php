<?php

namespace App\common\Http\Controllers;

use App\common\Services\ContainerErrorLogs;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use JsonException;

final class ReceiveContainerErrorLogs extends Controller
{
    public function __invoke(Request $request, ContainerErrorLogs $logs, string $profile): Response
    {
        $selected = config('heji.profile');
        $token = config('logging.container_ingest_token');
        abort_unless(is_string($selected) && in_array($selected, [$profile, $profile.'.dev'], true)
            && is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1, 404);
        abort_unless($request->isSecure() && hash_equals($token, $request->bearerToken() ?? ''), 403);
        abort_unless($request->isJson(), 415);

        $tag = $request->header('X-Heji-Source');
        abort_unless(is_string($tag) && in_array($tag, ContainerErrorLogs::SOURCES, true), 422);
        $body = $request->getContent();
        abort_if(strlen($body) > 12 * 1024 * 1024, 413);

        try {
            $events = json_decode($body, true, 16, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (JsonException) {
            abort(422);
        }

        abort_unless(str_starts_with(ltrim($body), '[') && is_array($events) && array_is_list($events) && count($events) <= 20000, 422);

        try {
            $logs->receive($tag, $events);
        } catch (QueryException) {
            // Let the collector retry without writing this failure back to its own pipeline.
            return response('Log storage unavailable', 503, ['Cache-Control' => 'no-store']);
        }

        return response()->noContent(204, ['Cache-Control' => 'no-store']);
    }
}
