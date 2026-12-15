<?php

namespace App\Domains\Counseling;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class StoryRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:10000'],
            'student_id' => ['missing'],
            'school_id' => ['missing'],
            'employee_id' => ['missing'],
            'mood_id' => ['missing'],
        ];
    }
}
