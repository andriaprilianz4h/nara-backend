<?php

namespace App\Domains\Counseling;

use App\Domains\Reporting\StudentReports;
use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConsultationService
{
    public function __construct(
        private SchoolContext $context,
        private StudentReports $students,
        private CounselingTopicService $topics
    ) {}

    public function create(User $actor, array $input): array
    {
        $school = $this->context->school()->getKey();
        $student = $this->students->student($actor);
        $topic = $this->topics->resolve($input['topic']);
        $today = now()->toDateString();
        $counselorAvailable = DB::table('school.student_class_k as sc')
            ->join('school.counselor_k as c', function ($join) {
                $join->on('c.class_id', '=', 'sc.class_id')->on('c.school_id', '=', 'sc.school_id');
            })
            ->join('school.employee_m as e', function ($join) {
                $join->on('e.employee_id', '=', 'c.employee_id')->on('e.school_id', '=', 'c.school_id');
            })
            ->join('auth.user_m as u', function ($join) {
                $join->on('u.user_id', '=', 'e.user_id')->on('u.school_id', '=', 'e.school_id');
            })
            ->join('auth.user_role_k as ur', function ($join) {
                $join->on('ur.user_id', '=', 'u.user_id')->on('ur.school_id', '=', 'u.school_id');
            })
            ->join('auth.role_m as r', function ($join) {
                $join->on('r.role_id', '=', 'ur.role_id')->on('r.school_id', '=', 'ur.school_id');
            })
            ->where('sc.school_id', $school)->where('sc.student_id', $student)
            ->where('sc.is_active', true)->where('c.is_active', true)->where('e.is_active', true)
            ->where('u.is_active', true)->where('u.state', 'ACTIVE')
            ->where('ur.is_active', true)->where('r.is_active', true)->where('r.code', 'COUNSELOR')
            ->where('sc.starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('sc.ends_on')->orWhere('sc.ends_on', '>=', $today))
            ->where('c.starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('c.ends_on')->orWhere('c.ends_on', '>=', $today))
            ->exists();
        abort_unless($counselorAvailable, 503, 'Layanan konsultasi belum tersedia. Hubungi sekolah.');

        return DB::transaction(function () use ($actor, $input, $school, $student, $topic): array {
            $id = DB::table('counseling.consultation_t')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'school_id' => $school,
                'student_id' => $student,
                'counseling_topic_id' => $topic,
                'state' => 'REQUESTED',
                'requested_at' => $input['requested_at'],
            ], 'consultation_id');
            DB::table('counseling.consultation_history_t')->insert([
                'school_id' => $school,
                'consultation_id' => $id,
                'user_id' => $actor->getKey(),
                'state' => 'REQUESTED',
            ]);

            return ['state' => 'REQUESTED'];
        });
    }

    public function history(User $actor): array
    {
        $student = $this->students->student($actor);

        return DB::table('counseling.consultation_t as c')
            ->join('master.counseling_topic_m as t', function ($join) {
                $join->on('t.counseling_topic_id', '=', 'c.counseling_topic_id')
                    ->on('t.school_id', '=', 'c.school_id');
            })
            ->where('c.school_id', $this->context->school()->getKey())
            ->where('c.student_id', $student)->where('c.is_active', true)
            ->orderByDesc('c.created_at')->orderByDesc('c.consultation_id')
            ->limit(25)
            ->get(['c.public_id', 'c.state', 'c.requested_at', 'c.created_at', 't.label as topic'])
            ->all();
    }

    public function cancel(User $actor, string $publicId): array
    {
        abort_unless(Str::isUuid($publicId), 404);
        $student = $this->students->student($actor);
        $school = $this->context->school()->getKey();

        return DB::transaction(function () use ($actor, $publicId, $student, $school): array {
            $row = DB::table('counseling.consultation_t')
                ->where('school_id', $school)->where('student_id', $student)
                ->where('public_id', $publicId)->where('is_active', true)
                ->lockForUpdate()->first(['consultation_id', 'state']);
            abort_unless($row, 404);
            abort_unless($row->state === 'REQUESTED', 409);
            DB::table('counseling.consultation_t')
                ->where('school_id', $school)->where('consultation_id', $row->consultation_id)
                ->update(['state' => 'CANCELLED', 'updated_at' => now()]);
            DB::table('counseling.consultation_history_t')->insert([
                'school_id' => $school,
                'consultation_id' => $row->consultation_id,
                'user_id' => $actor->getKey(),
                'state' => 'CANCELLED',
            ]);

            return ['state' => 'CANCELLED'];
        });
    }
}
