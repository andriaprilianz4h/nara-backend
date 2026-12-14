<?php

namespace App\Domains\School\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:255', 'not_regex:/\\x00/']];
    }
}
