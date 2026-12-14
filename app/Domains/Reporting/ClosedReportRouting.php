<?php

namespace App\Domains\Reporting;

final class ClosedReportRouting implements ReportRouting
{
    public function requireReady(int $school, int $category, bool $urgent, bool $conflict): void
    {
        abort(503);
    }

    public function assign(int $school, int $report): void
    {
        abort(503);
    }
}
