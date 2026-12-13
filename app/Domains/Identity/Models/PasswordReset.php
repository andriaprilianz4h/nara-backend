<?php

namespace App\Domains\Identity\Models;

use Illuminate\Database\Eloquent\Model;

final class PasswordReset extends Model
{
    protected $table = 'auth.password_reset_t';

    protected $primaryKey = 'password_reset_id';

    protected $fillable = ['school_id', 'user_id', 'token_hash', 'expires_at'];

    protected $hidden = ['token_hash'];
}
