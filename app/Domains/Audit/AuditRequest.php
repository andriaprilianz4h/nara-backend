<?php

namespace App\Domains\Audit;

use Illuminate\Foundation\Http\FormRequest;

final class AuditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('audit.read');
    }

    public function rules(): array
    {
        return [];
    }
}
