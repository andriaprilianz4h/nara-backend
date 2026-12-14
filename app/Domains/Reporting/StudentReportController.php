<?php

namespace App\Domains\Reporting;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;

final class StudentReportController
{
    public function __construct(private StudentReports $students, private AuditWriter $audit) {}

    public function submit(SubmitReportRequest $request, ReportSubmission $service): ReportResource
    {
        $data = $service->submit($request->validated(), $this->students->student($request->user()));
        $this->audit->record(AuditEvent::ConfidentialSubmission);

        return new ReportResource($data);
    }

    public function history(HistoryRequest $request): ReportResource
    {
        $data = $this->students->history($this->students->student($request->user()), (int) $request->validated('page', 1));
        $this->audit->record(AuditEvent::OwnReportHistory);

        return new ReportResource($data);
    }
}
