<?php

namespace App\Domains\Reporting;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class SubmitReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->routeIs('reports.anonymous') || $this->user()->can('submitReport', User::class);
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        return ['category' => ['required', 'string', 'max:64'], 'reporter_type' => ['required', 'string', 'max:64'], 'location' => ['nullable', 'string', 'max:64'],
            'narrative' => ['required', 'string', 'max:10000'], 'urgent' => ['sometimes', 'boolean'], 'conflict' => ['sometimes', 'boolean'],
            'parties' => ['sometimes', 'array', 'list', 'max:10'], 'parties.*' => ['array:kind,details'], 'parties.*.kind' => ['required', 'in:AFFECTED,REPORTED,WITNESS,OTHER'], 'parties.*.details' => ['required', 'string', 'max:1000'],
            'student_id' => 'missing', 'school_id' => 'missing', 'user_id' => 'missing', 'priority' => 'missing', 'status' => 'missing'];
    }

    public function messages(): array
    {
        return ['required' => 'Kolom wajib diisi.', 'string' => 'Gunakan teks.', 'max' => 'Nilai melampaui batas.', 'boolean' => 'Gunakan nilai boolean.', 'array' => 'Format tidak sesuai.', 'list' => 'Gunakan daftar.', 'in' => 'Pilihan tidak valid.', 'missing' => 'Kolom ini ditentukan server.'];
    }
}
