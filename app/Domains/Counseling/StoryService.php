<?php

namespace App\Domains\Counseling;

use App\Domains\Access\RoleAccess;
use App\Domains\Reporting\StudentReports;
use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StoryService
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
        $counselor = $this->eligibleCounselor($actor, $student);
        abort_unless($counselor !== null, 503, 'Konselor belum tersedia. Hubungi sekolah melalui jalur bantuan.');

        $publicId = (string) Str::uuid();
        DB::table('counseling.story_t')->insert([
            'school_id' => $school, 'public_id' => $publicId, 'student_id' => $student,
            'counseling_topic_id' => $topic, 'employee_id' => $counselor,
            'body_enc' => Crypt::encryptString($input['body']),
        ]);

        return ['public_id' => $publicId, 'topic' => $input['topic'], 'created_at' => now()->toIso8601String()];
    }

    public function readiness(User $actor): array
    {
        abort_unless($actor->can('submitReport', User::class), 403);
        $student = $this->students->student($actor);
        $topicsReady = DB::table('master.counseling_topic_m')
            ->where('school_id', $this->context->school()->getKey())
            ->where('is_active', true)->exists();
        $recipientReady = $this->eligibleCounselor($actor, $student) !== null;

        return [
            'recipient_ready' => $recipientReady,
            'topics_ready' => $topicsReady,
            'can_submit' => $recipientReady && $topicsReady,
        ];
    }

    private function eligibleCounselor(User $actor, int $student): ?int
    {
        $school = $this->context->school()->getKey();
        $today = now()->toDateString();
        $counselor = DB::table('school.student_class_k as sc')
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
            ->where('sc.starts_on', '<=', $today)->where(fn ($q) => $q->whereNull('sc.ends_on')->orWhere('sc.ends_on', '>=', $today))
            ->where('c.starts_on', '<=', $today)->where(fn ($q) => $q->whereNull('c.ends_on')->orWhere('c.ends_on', '>=', $today))
            ->where('e.user_id', '!=', $actor->getKey())
            ->whereNotExists(function ($query) use ($today) {
                $query->selectRaw('1')->from('school.homeroom_teacher_k as h')
                    ->whereColumn('h.school_id', 'c.school_id')->whereColumn('h.class_id', 'c.class_id')
                    ->whereColumn('h.employee_id', 'c.employee_id')->where('h.is_active', true)
                    ->where('h.starts_on', '<=', $today)
                    ->where(fn ($q) => $q->whereNull('h.ends_on')->orWhere('h.ends_on', '>=', $today));
            })
            ->orderBy('c.counselor_id')->value('c.employee_id');

        return $counselor === null ? null : (int) $counselor;
    }

    public function history(User $actor, int $page): array
    {
        $student = $this->students->student($actor);

        return DB::table('counseling.story_t as s')
            ->join('master.counseling_topic_m as t', function ($join) {
                $join->on('t.counseling_topic_id', '=', 's.counseling_topic_id')->on('t.school_id', '=', 's.school_id');
            })
            ->where('s.school_id', $this->context->school()->getKey())->where('s.student_id', $student)
            ->where('s.is_active', true)->orderByDesc('s.created_at')->orderByDesc('s.story_id')
            ->forPage($page, 25)->get(['s.public_id', 't.code as topic', 's.created_at'])->all();
    }

    public function show(User $actor, string $id): array
    {
        abort_unless(Str::isUuid($id), 404);
        $school = $this->context->school()->getKey();
        $row = DB::table('counseling.story_t as s')
            ->join('master.counseling_topic_m as t', function ($join) {
                $join->on('t.counseling_topic_id', '=', 's.counseling_topic_id')->on('t.school_id', '=', 's.school_id');
            })
            ->join('school.student_m as st', function ($join) {
                $join->on('st.student_id', '=', 's.student_id')->on('st.school_id', '=', 's.school_id');
            })
            ->leftJoin('school.employee_m as e', function ($join) {
                $join->on('e.employee_id', '=', 's.employee_id')->on('e.school_id', '=', 's.school_id');
            })
            ->where('s.school_id', $school)->where('s.public_id', $id)->where('s.is_active', true)
            ->where('st.is_active', true)
            ->where(function ($q) use ($actor) {
                $q->where('st.user_id', $actor->getKey())->orWhere('e.user_id', $actor->getKey());
            })
            ->first(['s.public_id', DB::raw("convert_from(s.body_enc, 'UTF8') as body_cipher"),
                's.created_at', 't.code as topic', 'st.user_id as student_user', 'e.user_id as counselor_user']);
        abort_unless($row, 404);
        $owner = (int) $row->student_user === (int) $actor->getKey();
        $counselor = (int) $row->counselor_user === (int) $actor->getKey()
            && in_array('COUNSEL_ASSIGNED', app(RoleAccess::class)->grants($actor)['COUNSELOR'] ?? [], true);
        abort_unless($owner || $counselor, 403);

        return ['public_id' => $row->public_id, 'topic' => $row->topic,
            'body' => Crypt::decryptString($row->body_cipher), 'created_at' => $row->created_at];
    }
}
