<?php

namespace App\Domains\Access\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        if ($this->isMethod('put')) {
            return ['roles' => ['required', 'array'], 'roles.*' => ['required', 'string', 'max:128']];
        }

        return [];
    }
}
