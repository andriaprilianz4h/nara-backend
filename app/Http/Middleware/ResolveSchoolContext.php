<?php

namespace App\Http\Middleware;

use App\Domains\Tenancy\SchoolTransaction;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;

final class ResolveSchoolContext
{
    public function __construct(private SchoolTransaction $transaction) {}

    public function handle(Request $request, Closure $next, string $mode = 'public'): Response
    {
        if ($mode !== 'public' && ! $request->isMethod('GET')) {
            abort_unless(in_array($request->header('Origin'), config('cors.allowed_origins'), true) && EnsureFrontendRequestsAreStateful::fromFrontend($request), 419);
        }
        abort_unless($mode !== 'session' || $request->cookies->has(config('session.cookie')), 401);

        return $this->transaction->run($request->attributes->getInt('pilot_school'), fn () => $next($request), write: in_array($mode, ['login', 'password', 'recovery'], true));
    }
}
