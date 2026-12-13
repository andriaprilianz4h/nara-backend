<?php

namespace App\Domains\Identity\Requests;

use App\Domains\Identity\Services\Passwords;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class RecoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->routeIs('activation.issue') || $this->user()->can('issueActivation', User::class);
    }

    public function validationData(): array
    {
        $data = $this->isJson() ? $this->json()->all() : $this->request->all();
        if (is_string($data['username'] ?? null)) {
            $data['username'] = Str::lower(trim($data['username']));
        }

        return $data;
    }

    public function rules(): array
    {
        if ($this->routeIs('activation.issue')) {
            return [];
        }
        $rules = ['username' => ['required', 'string', 'max:128', 'not_regex:/\x00/']];
        if (! $this->routeIs('password.forgot')) {
            $rules[$this->routeIs('activation.consume') ? 'code' : 'token'] = ['required', 'string', 'max:128'];
            $rules['password'] = Passwords::rules();
            $rules['password_confirmation'] = ['required', 'string', 'max:128'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => 'Kolom wajib diisi.', 'string' => 'Gunakan teks.', 'max' => 'Maksimum 128 karakter.', 'min' => 'Minimal 15 karakter.', 'confirmed' => 'Konfirmasi kata sandi tidak sesuai.', 'not_regex' => 'Nama pengguna tidak valid.'];
    }
}
