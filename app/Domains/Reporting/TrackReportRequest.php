<?php

namespace App\Domains\Reporting;

use Illuminate\Foundation\Http\FormRequest;

final class TrackReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        return [
            'report_no' => ['required', 'string', 'size:32', 'regex:/^[A-F0-9]{32}$/'],
            'key' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'school_id' => ['missing'],
            'student_id' => ['missing'],
        ];
    }
}
