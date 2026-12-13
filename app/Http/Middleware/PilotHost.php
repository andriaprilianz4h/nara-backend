<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PilotHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $schools = config('nara.schools');
        $host = $request->getHost();
        abort_unless(array_key_exists($host, $schools), 403);
        $request->attributes->set('pilot_school', (int) $schools[$host]);

        return $next($request);
    }
}
