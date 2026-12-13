<?php

namespace App\Domains\Identity\Services;

use Closure;
use Illuminate\Support\Facades\Hash;

final class Passwords
{
    // Hash sintetis dengan biaya default yang sama untuk akun tanpa hash.
    private const DUMMY = '$argon2id$v=19$m=65536,t=4,p=1$cDRxWTVDMU9oeGdKOENSUw$XDBuizIhvshBnzrklDy5y+XkIPDKBz0IVlo7Y069CFs';

    public static function rules(): array
    {
        return ['required', 'string', 'min:15', 'max:128', 'confirmed', static function (string $field, mixed $value, Closure $fail): void {
            if (is_string($value) && config('hashing.driver') === 'bcrypt' && (strlen($value) > 72 || str_contains($value, "\0"))) {
                $fail('Bcrypt hanya mendukung hingga 72 byte tanpa karakter NUL.');
            }
        }];
    }

    public function check(#[\SensitiveParameter] string $plain, ?string $hash): bool
    {
        $driver = match (password_get_info($hash ?? '')['algoName']) {
            'bcrypt' => 'bcrypt',
            'argon2i' => 'argon',
            'argon2id' => 'argon2id',
            default => null,
        };
        if (! $driver) {
            if (defined('PASSWORD_ARGON2ID')) {
                Hash::driver('argon2id')->check($plain, self::DUMMY);
            } else {
                Hash::make(bin2hex(random_bytes(16)));
            }

            return false;
        }
        $valid = Hash::driver($driver)->check($plain, $hash);

        return $valid && ($driver !== 'bcrypt' || (strlen($plain) <= 72 && ! str_contains($plain, "\0")));
    }
}
