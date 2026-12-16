<?php

namespace App\Domains\Education;

use Illuminate\Http\Request;

final class PublicEducationController
{
    public function categories(PublicEducationService $service): PublicEducationResource
    {
        return new PublicEducationResource($service->categories());
    }

    public function index(Request $request, PublicEducationService $service): PublicEducationResource
    {
        $input = $request->validate([
            'category' => ['sometimes', 'string', 'max:64'],
            'search' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'between:1,100000'],
        ]);
        $result = $service->contents($input['category'] ?? null, $input['search'] ?? null, (int) ($input['page'] ?? 1));

        return new PublicEducationResource($result['data'], $result['meta']);
    }

    public function show(string $id, PublicEducationService $service): PublicEducationResource
    {
        return new PublicEducationResource($service->detail($id));
    }

    public function faqs(PublicEducationService $service): PublicEducationResource
    {
        return new PublicEducationResource($service->faqs());
    }
}
