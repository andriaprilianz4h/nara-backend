<?php

namespace App\Domains\Counseling;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use Illuminate\Http\Request;

final class StoryController
{
    public function readiness(Request $request, StoryService $stories): StoryResource
    {
        return new StoryResource($stories->readiness($request->user()));
    }

    public function create(StoryRequest $request, StoryService $stories, AuditWriter $audit): StoryResource
    {
        $result = $stories->create($request->user(), $request->validated());
        $audit->record(AuditEvent::StoryCreated);

        return new StoryResource($result);
    }

    public function history(StoryHistoryRequest $request, StoryService $stories): StoryResource
    {
        return new StoryResource($stories->history($request->user(), (int) $request->validated('page', 1)));
    }

    public function show(string $id, Request $request, StoryService $stories, AuditWriter $audit): StoryResource
    {
        abort_unless($request->user()->can('view', $request->user()), 403);

        $result = $stories->show($request->user(), $id);
        $audit->record(AuditEvent::StoryViewed);

        return new StoryResource($result);
    }
}
