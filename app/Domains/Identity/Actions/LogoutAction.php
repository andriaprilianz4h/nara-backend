<?php

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\WebSession;
use Illuminate\Http\Request;

final class LogoutAction
{
    public function __invoke(Request $request): void
    {
        WebSession::guard()->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
