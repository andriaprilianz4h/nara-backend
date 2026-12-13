<?php

namespace App\Domains\Access;

use Illuminate\Database\Eloquent\Model;

final class RoleHistory extends Model
{
    protected $table = 'auth.user_role_history_t';

    protected $primaryKey = 'user_role_history_id';

    protected $fillable = ['school_id', 'user_id', 'role_id', 'actor_id', 'action', 'reason'];

    public $timestamps = false;
}
