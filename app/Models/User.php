<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable
{
    protected $table = 'auth.user_m';

    protected $primaryKey = 'user_id';

    protected $authPasswordName = 'password_hash';

    protected $rememberTokenName = null;

    protected $hidden = ['password_hash', 'mfa_secret_enc', 'username', 'user_id', 'school_id'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
