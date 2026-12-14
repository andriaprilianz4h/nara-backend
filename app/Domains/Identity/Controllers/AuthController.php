<?php

namespace App\Domains\Identity\Controllers;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Domains\Identity\Actions\ChangePasswordAction;
use App\Domains\Identity\Actions\LoginAction;
use App\Domains\Identity\Actions\LogoutAction;
use App\Domains\Identity\AuthenticatedUserResource;
use App\Domains\Identity\Requests\ChangePasswordRequest;
use App\Domains\Identity\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuthController
{
    public function login(LoginRequest $request, LoginAction $action): AuthenticatedUserResource|JsonResponse
    {
        return $action($request);
    }

    public function logout(Request $request, LogoutAction $action, AuditWriter $audit): JsonResponse
    {
        $audit->record(AuditEvent::Logout);
        $action($request);

        return response()->json(['message' => 'Berhasil keluar.']);
    }

    public function password(ChangePasswordRequest $request, ChangePasswordAction $action): JsonResponse
    {
        $action($request);

        return response()->json(['message' => 'Kata sandi berhasil diubah.']);
    }
}
