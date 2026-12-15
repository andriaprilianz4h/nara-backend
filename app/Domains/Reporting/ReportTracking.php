<?php

namespace App\Domains\Reporting;

use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class ReportTracking
{
    public function __construct(private SchoolContext $context, private StudentReports $students) {}

    public function anonymous(string $number, string $key): array
    {
        $school = $this->context->school()->getKey();
        $row = DB::table('reporting.report_t as r')
            ->join('reporting.report_access_t as a', function ($join) {
                $join->on('a.report_id', '=', 'r.report_id')->on('a.school_id', '=', 'r.school_id');
            })
            ->where('r.school_id', $school)->where('r.report_no', $number)
            ->where('r.mode', 'ANONYMOUS')->where('a.mode', 'ANONYMOUS')
            ->where('r.is_active', true)->where('a.is_active', true)
            ->first(['r.report_id', 'r.report_no', 'r.report_status_id', 'a.key_hash']);
        $hash = $row?->key_hash ?? Hash::make(bin2hex(random_bytes(32)));
        abort_unless(Hash::check($key, $hash) && $row !== null, 404);

        return $this->result($school, $row->report_id, $row->report_no, $row->report_status_id);
    }

    public function own(User $actor, string $id): array
    {
        abort_unless(Str::isUuid($id), 404);
        $student = $this->students->student($actor);
        $school = $this->context->school()->getKey();
        $row = DB::table('reporting.report_t as r')
            ->join('reporting.report_identity_t as i', function ($join) {
                $join->on('i.report_id', '=', 'r.report_id')->on('i.school_id', '=', 'r.school_id');
            })
            ->where('r.school_id', $school)->where('r.public_id', $id)
            ->where('r.mode', 'CONFIDENTIAL')->where('i.mode', 'CONFIDENTIAL')
            ->where('i.student_id', $student)->where('r.is_active', true)->where('i.is_active', true)
            ->first(['r.report_id', 'r.report_no', 'r.report_status_id']);
        abort_unless($row, 404);

        return $this->result($school, $row->report_id, $row->report_no, $row->report_status_id);
    }

    private function result(int $school, int $report, string $number, int $status): array
    {
        $code = DB::table('master.report_status_m')
            ->where('school_id', $school)->where('report_status_id', $status)->value('code');
        abort_unless($code !== null, 503);
        $timeline = DB::table('reporting.report_status_history_t as h')
            ->join('master.report_status_m as s', function ($join) {
                $join->on('s.report_status_id', '=', 'h.report_status_id')->on('s.school_id', '=', 'h.school_id');
            })
            ->where('h.school_id', $school)->where('h.report_id', $report)->where('h.is_active', true)
            ->orderBy('h.created_at')->orderBy('h.report_status_history_id')
            ->get(['s.code as status', 'h.public_message as message', 'h.created_at'])
            ->map(fn ($row) => ['status' => $row->status, 'message' => $row->message, 'created_at' => $row->created_at])
            ->all();

        return ['report_no' => $number, 'status' => $code, 'timeline' => $timeline];
    }
}
