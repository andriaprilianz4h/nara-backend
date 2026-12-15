<?php

namespace App\Domains\Reporting;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Models\User;
use Illuminate\Http\Request;

final class ReportTrackingController
{
    public function anonymous(TrackReportRequest $request, ReportTracking $tracking): TrackingResource
    {
        return new TrackingResource($tracking->anonymous($request->validated('report_no'), $request->validated('key')));
    }

    public function own(string $id, Request $request, ReportTracking $tracking, AuditWriter $audit): TrackingResource
    {
        abort_unless($request->user()->can('readOwnReports', User::class), 403);
        $result = $tracking->own($request->user(), $id);
        $audit->record(AuditEvent::OwnReportDetail);

        return new TrackingResource($result);
    }
}
