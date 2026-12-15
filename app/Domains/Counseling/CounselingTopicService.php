<?php

namespace App\Domains\Counseling;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CounselingTopicService
{
    public function __construct(
        private SchoolContext $context
    ) {}

    public function topics(): array
    {
        return DB::table('master.counseling_topic_m')
            ->where(
                'school_id',
                $this->context->school()->getKey()
            )
            ->where('is_active', true)
            ->orderBy('counseling_topic_id')
            ->get([
                'public_id',
                'code',
                'label',
            ])
            ->map(fn ($row) => [
                'public_id' => $row->public_id,
                'code' => $row->code,
                'label' => $row->label,
            ])
            ->all();
    }

    public function resolve(string $code): int
    {
        $id = DB::table('master.counseling_topic_m')
            ->where(
                'school_id',
                $this->context->school()->getKey()
            )
            ->where('code', $code)
            ->where('is_active', true)
            ->value('counseling_topic_id');

        if ($id === null) {
            throw ValidationException::withMessages([
                'topic' => ['Topik cerita tidak valid.'],
            ]);
        }

        return (int) $id;
    }
}
