<?php

namespace App\Domains\Identity\Models;

use Illuminate\Database\Eloquent\Model;

final class Activation extends Model
{
    protected $table = 'auth.activation_t';

    protected $primaryKey = 'activation_id';

    protected $fillable = ['school_id', 'user_id', 'token_hash', 'expires_at'];

    protected $hidden = ['token_hash'];
}
