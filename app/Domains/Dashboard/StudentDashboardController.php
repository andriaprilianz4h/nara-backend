<?php

namespace App\Domains\Dashboard;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;

final class StudentDashboardController
{
    public function __invoke(StudentDashboardRequest $request, StudentDashboardService $service, AuditWriter $audit): StudentDashboardResource
    {
        $summary = $service->summary($request->user());
        $audit->record(AuditEvent::StudentDashboard);

        return new StudentDashboardResource($summary);
    }
}
