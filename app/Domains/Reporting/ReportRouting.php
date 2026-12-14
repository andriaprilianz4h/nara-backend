<?php

namespace App\Domains\Reporting;

interface ReportRouting
{
    public function requireReady(int $school, int $category, bool $urgent, bool $conflict): void;

    public function assign(int $school, int $report): void;
}
