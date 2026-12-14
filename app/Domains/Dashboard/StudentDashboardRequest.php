<?php

namespace App\Domains\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class StudentDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('studentDashboard', User::class);
    }

    public function rules(): array
    {
        return [];
    }
}
