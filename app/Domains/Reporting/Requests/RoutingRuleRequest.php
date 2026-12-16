<?php

namespace App\Domains\Reporting\Requests;

use App\Domains\Reporting\RoutingAdministration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RoutingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('MANAGE_CONFIG') === true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'team' => [$create ? 'required' : 'sometimes', 'uuid'],
            'category' => ['sometimes', 'nullable', 'uuid'],
            'priority' => ['sometimes', 'nullable', 'uuid'],
            'trigger_code' => [$create ? 'required' : 'sometimes', Rule::in(RoutingAdministration::TRIGGERS)],
            'precedence' => [$create ? 'required' : 'sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
