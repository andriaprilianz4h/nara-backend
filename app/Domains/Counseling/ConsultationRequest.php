<?php

namespace App\Domains\Counseling;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('submitReport', User::class) ?? false;
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'max:64'],
            'requested_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:now'],
            'student_id' => ['missing'],
            'school_id' => ['missing'],
            'employee_id' => ['missing'],
            'state' => ['missing'],
        ];
    }
}
