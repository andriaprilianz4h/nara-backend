<?php

namespace App\Domains\Access;

use Illuminate\Database\Eloquent\Model;

final class RoleAssignment extends Model
{
    protected $table = 'auth.user_role_k';

    protected $primaryKey = 'user_role_id';

    protected $fillable = ['school_id', 'user_id', 'role_id', 'is_active'];
}
