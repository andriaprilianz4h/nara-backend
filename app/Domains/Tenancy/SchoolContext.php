<?php

namespace App\Domains\Tenancy;

use App\Models\School;
use Closure;

final class SchoolContext
{
    private ?School $current = null;

    public function school(): School
    {
        return $this->current ?? abort(403);
    }

    public function within(School $school, Closure $action): mixed
    {
        abort_if($this->current !== null, 503);
        $this->current = $school;
        try {
            return $action();
        } finally {
            $this->current = null;
        }
    }
}
