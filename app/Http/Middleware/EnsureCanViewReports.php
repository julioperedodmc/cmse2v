<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts the reports API (consumed by Portal.Web) to users holding the
 * `view_reports` permission. Reports expose balances and operations of every
 * client, so an ordinary app token must not be enough.
 */
class EnsureCanViewReports
{
    public const PERMISSION = 'view_reports';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->can(self::PERMISSION)) {
            return response()->json(['message' => 'No autorizado para ver reportes.'], 403);
        }

        return $next($request);
    }
}
