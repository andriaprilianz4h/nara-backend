<?php

namespace App\Domains\Counseling;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ConsultationController
{
    public function create(ConsultationRequest $request, ConsultationService $service, AuditWriter $audit): JsonResponse
    {
        $data = $service->create($request->user(), $request->validated());
        $audit->record(AuditEvent::ConsultationRequested);

        return response()->json(['data' => $data], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function history(Request $request, ConsultationService $service): JsonResponse
    {
        abort_unless($request->user()->can('readOwnReports', User::class), 403);

        return response()->json(['data' => $service->history($request->user())], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function cancel(string $id, Request $request, ConsultationService $service, AuditWriter $audit): JsonResponse
    {
        abort_unless($request->user()->can('submitReport', User::class), 403);
        $data = $service->cancel($request->user(), $id);
        $audit->record(AuditEvent::ConsultationCancelled);

        return response()->json(['data' => $data], 200, ['Cache-Control' => 'private, no-store']);
    }
}
