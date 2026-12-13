<?php

namespace App\Domains\Identity\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $username = $this->input('username');
        if (is_string($username)) {
            $this->merge(['username' => Str::lower(trim($username))]);
        }
    }

    public function rules(): array
    {
        return ['username' => ['required', 'string', 'max:128', 'not_regex:/\x00/'], 'password' => ['required', 'string', 'max:128']];
    }

    public function messages(): array
    {
        return ['required' => 'Kolom wajib diisi.', 'string' => 'Gunakan teks.', 'max' => 'Maksimal 128 karakter.', 'not_regex' => 'Nama pengguna tidak valid.'];
    }
}
