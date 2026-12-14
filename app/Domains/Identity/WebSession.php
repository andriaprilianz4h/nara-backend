<?php

namespace App\Domains\Identity;

use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use LogicException;

final class WebSession
{
    public static function guard(): SessionGuard
    {
        $guard = Auth::guard('web');
        if (! $guard instanceof SessionGuard) {
            throw new LogicException('Guard web harus menggunakan sesi.');
        }

        return $guard;
    }
}
