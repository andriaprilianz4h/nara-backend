<?php

namespace App\Domains\Reporting;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

final class ReportSubmission
{
    public function __construct(private SchoolContext $context, private ReferenceService $references, private ReportRouting $routing) {}

    public function submit(array $input, ?int $student = null): array
    {
        $school = $this->context->school()->getKey();
        $refs = $this->references->resolveSubmission($input);
        $urgent = (bool) ($input['urgent'] ?? false);
        $conflict = (bool) ($input['conflict'] ?? false);
        $this->routing->requireReady($school, $refs['report_category_id'], $urgent, $conflict);
        $number = strtoupper(bin2hex(random_bytes(16)));
        $id = ReportRow::insertRow('report', $refs + ['school_id' => $school, 'report_no' => $number, 'mode' => $student === null ? 'ANONYMOUS' : 'CONFIDENTIAL',
            'narrative_enc' => Crypt::encryptString($input['narrative']), 'urgent' => $urgent, 'conflict' => $conflict]);
        $link = ['school_id' => $school, 'report_id' => $id];
        $result = ['report_no' => $number];
        if ($student === null) {
            $key = bin2hex(random_bytes(32));
            ReportRow::insertRow('report_access', $link + ['key_hash' => Hash::make($key)]);
            $result['key'] = $key;
        } else {
            ReportRow::insertRow('report_identity', $link + ['student_id' => $student]);
            $result['status'] = 'SUBMITTED';
        }
        foreach ($input['parties'] ?? [] as $party) {
            ReportRow::insertRow('report_party', $link + ['kind' => $party['kind'], 'details_enc' => Crypt::encryptString($party['details'])]);
        }
        ReportRow::insertRow('report_status_history', $link + ['report_status_id' => $refs['report_status_id']]);
        $this->routing->assign($school, $id);

        return $result;
    }
}
