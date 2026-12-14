<?php

namespace App\Domains\Reporting;

final class AnonymousReportController
{
    public function __invoke(SubmitReportRequest $request, ReportSubmission $service): ReportResource
    {
        return new ReportResource($service->submit($request->validated()));
    }
}
