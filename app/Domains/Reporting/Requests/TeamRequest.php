<?php

namespace App\Domains\Reporting\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class TeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('MANAGE_CONFIG') === true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:255'],
            'independent' => [$create ? 'required' : 'sometimes', 'boolean'],
            'is_active' => [$create ? 'prohibited' : 'sometimes', 'boolean'],
        ];
    }
}
