<?php

namespace App\Domains\Access;

use Illuminate\Foundation\Http\FormRequest;

final class AccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('account.self', $this->user());
    }

    public function rules(): array
    {
        return [];
    }
}
