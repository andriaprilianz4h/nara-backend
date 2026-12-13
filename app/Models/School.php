<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class School extends Model
{
    protected $table = 'school.school_m';

    protected $primaryKey = 'school_id';

    protected $visible = ['public_id', 'code', 'name'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
