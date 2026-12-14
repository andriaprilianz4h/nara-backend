<?php

namespace App\Domains\School;

use App\Domains\School\Requests\ProfileRequest;
use App\Domains\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;

final class ProfileController
{
    public function __invoke(SchoolContext $context): SchoolResource
    {
        $school = $context->school();

        return new SchoolResource(new SchoolProfile($school->public_id, $school->code, $school->name));
    }

    public function update(ProfileRequest $request): JsonResponse
    {
        abort_unless($request->user()->can('school.profile.update'), 403);

        $school = app(SchoolContext::class)->school();
        $school->newQuery()->whereKey($school->getKey())->update(['name' => $request->validated('name'), 'updated_at' => now()]);

        return response()->json(['data' => ['public_id' => $school->public_id, 'code' => $school->code, 'name' => $request->validated('name')]]);
    }
}
