<?php

namespace App\Domains\Dashboard;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentDashboard */
final class StudentDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'profile' => ['public_id' => $this->publicId, 'full_name' => $this->fullName],
            'confidential_reports' => $this->confidentialReports,
            'stories' => $this->stories,
            'pending_consultations' => $this->pendingConsultations,
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
    }
}
