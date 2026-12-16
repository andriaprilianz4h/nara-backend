<?php

namespace App\Domains\Reporting;

use Illuminate\Database\Eloquent\Model;

final class ReportAssignmentRow extends Model
{
    protected $table = 'reporting.report_assignment_t';

    protected $primaryKey = 'report_assignment_id';

    public $timestamps = false;
}
