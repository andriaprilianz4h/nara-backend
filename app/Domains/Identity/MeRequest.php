<?php

namespace App\Domains\Identity;

use Illuminate\Foundation\Http\FormRequest;

final class MeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->user());
    }

    public function rules(): array
    {
        return [];
    }
}
