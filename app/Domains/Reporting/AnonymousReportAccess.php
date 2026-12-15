<?php

namespace App\Domains\Reporting;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class AnonymousReportAccess
{
    public function __construct(
        private SchoolContext $context
    ) {}

    public function verify(
        string $number,
        string $key
    ): object {
        $school = $this->context->school()->getKey();

        $row = DB::table('reporting.report_t as r')
            ->join('reporting.report_access_t as a', function ($join) {
                $join->on('a.report_id', '=', 'r.report_id')
                    ->on('a.school_id', '=', 'r.school_id');
            })
            ->where('r.school_id', $school)
            ->where('r.report_no', $number)
            ->where('r.mode', 'ANONYMOUS')
            ->where('a.mode', 'ANONYMOUS')
            ->where('r.is_active', true)
            ->where('a.is_active', true)
            ->first([
                'r.report_id',
                'r.school_id',
                'r.report_no',
                'r.report_status_id',
                'a.key_hash',
            ]);

        $hash = $row?->key_hash
            ?? Hash::make(bin2hex(random_bytes(32)));

        abort_unless(
            Hash::check($key, $hash) && $row !== null,
            404
        );

        return (object) [
            'report_id' => (int) $row->report_id,
            'school_id' => (int) $row->school_id,
            'report_no' => $row->report_no,
            'report_status_id' => (int) $row->report_status_id,
        ];
    }
}
