<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LoginHistory extends Model
{
    protected $table = 'auth.login_history_t';

    protected $primaryKey = 'login_history_id';

    protected $fillable = ['school_id', 'user_id', 'success'];

    public $timestamps = false;
}
