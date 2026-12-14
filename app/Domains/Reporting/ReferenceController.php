<?php

namespace App\Domains\Reporting;

final class ReferenceController
{
    public function __invoke(ReferenceService $service): ReferenceResource
    {
        return new ReferenceResource($service->groups());
    }
}
