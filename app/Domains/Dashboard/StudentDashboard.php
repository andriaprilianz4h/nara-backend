<?php

namespace App\Domains\Dashboard;

final readonly class StudentDashboard
{
    public function __construct(
        public string $publicId,
        public string $fullName,
        public int $confidentialReports,
        public int $stories,
        public int $pendingConsultations,
    ) {}
}
