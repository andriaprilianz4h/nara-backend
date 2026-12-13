<?php

namespace App\Domains\Identity\Services;

use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Support\Facades\Log;

final class LoginHistoryService
{
    public function record(?User $user, bool $success): void
    {
        if (! $user) {
            Log::build(['driver' => 'daily', 'path' => storage_path('logs/auth-events.log'), 'days' => 7])->notice('Percobaan login anonim gagal.');

            return;
        }
        LoginHistory::create(['school_id' => $user->school_id, 'user_id' => $user->getKey(), 'success' => $success]);
    }
}
