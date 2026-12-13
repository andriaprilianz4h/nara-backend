<?php

namespace App\Domains\School;

final readonly class SchoolProfile
{
    public function __construct(public string $publicId, public string $code, public string $name) {}
}
