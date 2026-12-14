<?php

namespace App\Domains\Reporting;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class HistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('readOwnReports', User::class);
    }

    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'between:1,1000000']];
    }
}
