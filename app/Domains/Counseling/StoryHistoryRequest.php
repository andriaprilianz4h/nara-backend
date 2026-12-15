<?php

namespace App\Domains\Counseling;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class StoryHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('readOwnReports', User::class) ?? false;
    }

    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'between:1,1000000']];
    }
}
