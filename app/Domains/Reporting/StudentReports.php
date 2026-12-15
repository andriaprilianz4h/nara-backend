<?php

namespace App\Domains\Reporting;

use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StudentReports
{
    public function __construct(private SchoolContext $context) {}

    public function student(User $actor): int
    {
        $id = DB::table('school.student_m')->where('school_id', $this->context->school()->getKey())->where('user_id', $actor->getKey())->where('is_active', true)->value('student_id');
        abort_unless($id !== null, 403);

        return $id;
    }

    public function history(int $student, int $page): array
    {
        return DB::table('reporting.report_identity_t as i')->join('reporting.report_t as r', 'r.report_id', '=', 'i.report_id')->whereColumn('r.school_id', 'i.school_id')
            ->join('master.report_status_m as s', 's.report_status_id', '=', 'r.report_status_id')->whereColumn('s.school_id', 'r.school_id')
            ->where('i.school_id', $this->context->school()->getKey())->where('i.student_id', $student)->where('i.is_active', true)->where('r.is_active', true)
            ->where('i.mode', 'CONFIDENTIAL')->where('r.mode', 'CONFIDENTIAL')->orderByDesc('r.created_at')->orderByDesc('r.report_id')
            ->forPage($page, 25)->get(['r.public_id', 'r.report_no', 's.code as status', 'r.created_at'])->all();
    }
}
