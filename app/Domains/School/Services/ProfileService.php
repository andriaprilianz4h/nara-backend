<?php

namespace App\Domains\School\Services;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Facades\DB;

final class ProfileService
{
    public function __construct(private SchoolContext $context) {}

    public function updateName(string $name): array
    {
        $school = $this->context->school();

        DB::transaction(function () use ($school, $name) {
            $school->newQuery()->whereKey($school->getKey())->update(['name' => $name, 'updated_at' => now()]);
        });

        return ['public_id' => $school->public_id, 'code' => $school->code, 'name' => $name];
    }
}
