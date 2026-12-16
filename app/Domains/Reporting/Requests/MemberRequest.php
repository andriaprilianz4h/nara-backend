<?php

namespace App\Domains\Reporting\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class MemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('MANAGE_CONFIG') === true;
    }

    public function rules(): array
    {
        return $this->isMethod('POST')
            ? ['employee' => ['required', 'uuid']]
            : ['is_active' => ['required', 'boolean']];
    }
}
