<?php

namespace App\Http\Middleware;

use App\Domains\Identity\Actions\LogoutAction;
use App\Domains\Identity\Identity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ActiveSession
{
    public function __construct(private LogoutAction $logout) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $request->session()->has('password_hash_web') || ! $user->can('view', $user) || $user->mfa_secret_enc !== null || ! Identity::roles($user)) {
            ($this->logout)($request);
            abort(401);
        }

        return $next($request);
    }
}
