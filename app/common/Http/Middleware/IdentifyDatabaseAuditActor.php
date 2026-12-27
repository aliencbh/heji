<?php

namespace App\common\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class IdentifyDatabaseAuditActor
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user()?->getAuthIdentifier();
        if (! is_int($actor)) {
            return $next($request);
        }

        $connection = DB::connection();
        $connection->selectOne("select set_config('heji.audit_actor', ?, false)", [(string) $actor], false);

        try {
            return $next($request);
        } finally {
            try {
                $connection->selectOne("select set_config('heji.audit_actor', '', false)", [], false);
            } catch (Throwable $exception) {
                $connection->disconnect();

                throw $exception;
            }
        }
    }
}
