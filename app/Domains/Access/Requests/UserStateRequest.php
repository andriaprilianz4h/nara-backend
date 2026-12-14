<?php

namespace App\Domains\Access\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UserStateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['state' => ['required', 'string', 'in:ACTIVE,SUSPENDED,INACTIVE']];
    }
}
