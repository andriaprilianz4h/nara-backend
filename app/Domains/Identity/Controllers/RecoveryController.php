<?php

namespace App\Domains\Identity\Controllers;

use App\Domains\Identity\RecoveryResource;
use App\Domains\Identity\Requests\RecoveryRequest;
use App\Domains\Identity\Services\RecoveryService;

final class RecoveryController
{
    public function __construct(private RecoveryService $service) {}

    public function issue(RecoveryRequest $request, string $id): RecoveryResource
    {
        return new RecoveryResource($this->service->activation($id));
    }

    public function forgot(RecoveryRequest $request): RecoveryResource
    {
        $this->service->forgot($request->validated('username'));

        return new RecoveryResource(['message' => 'Jika akun memenuhi syarat, periksa kanal pemulihan pribadi Anda.']);
    }

    public function consume(RecoveryRequest $request): RecoveryResource
    {
        $activation = $request->routeIs('activation.consume');
        $this->service->consume($request->validated('username'), $request->validated($activation ? 'code' : 'token'), $request->validated('password'), $activation);

        return new RecoveryResource($activation ? ['state' => 'ACTIVE'] : ['message' => 'Kata sandi berhasil diatur ulang.']);
    }
}
