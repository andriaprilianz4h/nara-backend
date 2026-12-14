<?php

namespace App\Domains\Dashboard;

use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StudentDashboardService
{
    public function __construct(private SchoolContext $context) {}

    public function summary(User $actor): StudentDashboard
    {
        // Agregasi terpisah mencegah perkalian baris antarjenis aktivitas.
        $row = DB::selectOne(<<<'SQL'
            SELECT s.public_id, s.full_name,
                (SELECT count(*)
                 FROM reporting.report_identity_t i
                 JOIN reporting.report_t r USING (school_id, report_id, mode)
                 WHERE i.school_id = s.school_id AND i.student_id = s.student_id
                   AND i.mode = 'CONFIDENTIAL' AND i.is_active AND r.is_active
                ) AS confidential_reports,
                (SELECT count(*) FROM counseling.story_t t
                 WHERE t.school_id = s.school_id AND t.student_id = s.student_id AND t.is_active
                ) AS stories,
                (SELECT count(*) FROM counseling.consultation_t c
                 WHERE c.school_id = s.school_id AND c.student_id = s.student_id
                   AND c.is_active AND c.state = 'REQUESTED'
                ) AS pending_consultations
            FROM school.student_m s
            WHERE s.school_id = ? AND s.user_id = ? AND s.is_active
            SQL, [$this->context->school()->getKey(), $actor->getKey()]);

        abort_unless($row, 403);

        return new StudentDashboard($row->public_id, $row->full_name, $row->confidential_reports,
            $row->stories, $row->pending_consultations);
    }
}
