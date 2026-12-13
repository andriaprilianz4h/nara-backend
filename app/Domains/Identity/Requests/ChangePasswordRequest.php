<?php

namespace App\Domains\Identity\Requests;

use App\Domains\Identity\Services\Passwords;
use Illuminate\Foundation\Http\FormRequest;

final class ChangePasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'max:128'], 'password' => [...Passwords::rules(), 'different:current_password'], 'password_confirmation' => ['required', 'string', 'max:128']];
    }

    public function messages(): array
    {
        return ['required' => 'Kolom wajib diisi.', 'string' => 'Gunakan teks.', 'min' => 'Minimal 15 karakter.', 'max' => 'Maksimal 128 karakter.', 'confirmed' => 'Konfirmasi kata sandi tidak sesuai.', 'different' => 'Gunakan kata sandi yang berbeda.'];
    }
}
