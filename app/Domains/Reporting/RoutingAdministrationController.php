<?php

namespace App\Domains\Reporting;

use App\Domains\Reporting\Requests\MemberRequest;
use App\Domains\Reporting\Requests\RoutingRuleRequest;
use App\Domains\Reporting\Requests\TeamRequest;
use App\Domains\Reporting\Resources\MemberResource;
use App\Domains\Reporting\Resources\RoutingRuleResource;
use App\Domains\Reporting\Resources\TeamResource;
use App\Domains\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class RoutingAdministrationController
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->can('MANAGE_CONFIG'), 403);
    }

    public function teams(Request $request, RoutingAdministration $service): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => TeamResource::collection($service->teams())->resolve($request)]);
    }

    public function showTeam(Request $request, RoutingAdministration $service, string $id): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => (new TeamResource($service->team($id)))->resolve($request)]);
    }

    public function createTeam(TeamRequest $request, RoutingAdministration $service): JsonResponse
    {
        return response()->json(['data' => (new TeamResource($service->saveTeam(null, $request->validated())))->resolve($request)], 201);
    }

    public function updateTeam(TeamRequest $request, RoutingAdministration $service, string $id): JsonResponse
    {
        return response()->json(['data' => (new TeamResource($service->saveTeam($id, $request->validated())))->resolve($request)]);
    }

    public function members(Request $request, RoutingAdministration $service, string $id): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => MemberResource::collection($service->members($id))->resolve($request)]);
    }

    public function createMember(MemberRequest $request, RoutingAdministration $service, string $id): JsonResponse
    {
        return response()->json(['data' => (new MemberResource($service->saveMember($id, null, $request->validated())))->resolve($request)], 201);
    }

    public function updateMember(MemberRequest $request, RoutingAdministration $service, string $id, string $member): JsonResponse
    {
        return response()->json(['data' => (new MemberResource($service->saveMember($id, $member, $request->validated())))->resolve($request)]);
    }

    public function rules(Request $request, RoutingAdministration $service): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => RoutingRuleResource::collection($service->rules())->resolve($request)]);
    }

    public function showRule(Request $request, RoutingAdministration $service, string $id): JsonResponse
    {
        $this->authorizeAdmin($request);
        $row = collect($service->rules())->firstWhere('public_id', $id);
        abort_unless($row, 404);

        return response()->json(['data' => (new RoutingRuleResource($row))->resolve($request)]);
    }

    public function createRule(RoutingRuleRequest $request, RoutingAdministration $service): JsonResponse
    {
        return response()->json(['data' => (new RoutingRuleResource($service->saveRule(null, $request->validated())))->resolve($request)], 201);
    }

    public function updateRule(RoutingRuleRequest $request, RoutingAdministration $service, string $id): JsonResponse
    {
        return response()->json(['data' => (new RoutingRuleResource($service->saveRule($id, $request->validated())))->resolve($request)]);
    }

    public function readiness(Request $request, SchoolContext $context, RoutingAdministration $service, DatabaseReportRouting $routing): JsonResponse
    {
        $this->authorizeAdmin($request);
        $check = $routing->readiness((int) $context->school()->getKey());
        $enabled = config('reporting.routing.enabled') && $service->reportingActive();

        return response()->json(['data' => [
            'technical_readiness' => $check['references'],
            'routing_readiness' => $check['routing_ready'],
            'routes' => $check['routes'],
            'feature_flag_enabled' => (bool) config('reporting.routing.enabled'),
            'operational_approval' => false,
            'service_enabled' => $enabled,
        ]]);
    }

    public function publicReadiness(SchoolContext $context, RoutingAdministration $service, DatabaseReportRouting $routing): JsonResponse
    {
        $check = $routing->readiness((int) $context->school()->getKey());

        return response()->json(['data' => ['reporting_available' => (bool) config('reporting.routing.enabled')
            && $service->reportingActive() && $check['routing_ready']]]);
    }

    public function settings(Request $request, RoutingAdministration $service): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => ['reporting_active' => $service->reportingActive()]]);
    }

    public function updateSettings(Request $request, RoutingAdministration $service): JsonResponse
    {
        $this->authorizeAdmin($request);
        if ($request->all() !== ['reporting_active' => false]) {
            throw ValidationException::withMessages(['reporting_active' => 'Hanya penonaktifan pelaporan yang diizinkan.']);
        }
        $service->disableReporting();

        return response()->json(['data' => ['reporting_active' => false]]);
    }
}
