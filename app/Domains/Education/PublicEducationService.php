<?php

namespace App\Domains\Education;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublicEducationService
{
    public function __construct(private SchoolContext $context) {}

    public function categories(): array
    {
        return DB::table('education.content_category_m')
            ->where('school_id', $this->context->school()->getKey())
            ->where('is_active', true)
            ->orderBy('content_category_id')
            ->get(['public_id', 'code', 'label'])
            ->map(fn ($row) => [
                'public_id' => $row->public_id,
                'code' => $row->code,
                'label' => $row->label,
            ])->all();
    }

    public function contents(?string $category, ?string $search, int $page): array
    {
        $query = DB::table('education.content_t as c')
            ->join('education.content_category_m as cat', function ($join) {
                $join->on('cat.content_category_id', '=', 'c.content_category_id')
                    ->on('cat.school_id', '=', 'c.school_id');
            })
            ->where('c.school_id', $this->context->school()->getKey())
            ->where('c.is_active', true)->where('cat.is_active', true)
            ->whereNotNull('c.published_at')->where('c.published_at', '<=', now());
        if ($category !== null && $category !== '') {
            $query->where('cat.code', $category);
        }
        if ($search !== null && $search !== '') {
            $escaped = addcslashes($search, '\\%_');
            $query->whereRaw("c.title ILIKE ? ESCAPE '\\'", ['%'.$escaped.'%']);
        }
        $rows = $query->orderByDesc('c.published_at')->orderByDesc('c.content_id')
            ->offset(($page - 1) * 12)->limit(13)
            ->get(['c.public_id', 'c.title', 'c.body', 'c.published_at', 'cat.code as category_code', 'cat.label as category_label']);
        $hasMore = $rows->count() > 12;

        return [
            'data' => $rows->take(12)->map(fn ($row) => [
                'public_id' => $row->public_id,
                'title' => $row->title,
                'summary' => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($row->body)) ?? ''), 180),
                'published_at' => $row->published_at,
                'category' => ['code' => $row->category_code, 'label' => $row->category_label],
            ])->values()->all(),
            'meta' => ['page' => $page, 'has_more' => $hasMore],
        ];
    }

    public function detail(string $publicId): array
    {
        abort_unless(Str::isUuid($publicId), 404);
        $row = DB::table('education.content_t as c')
            ->join('education.content_category_m as cat', function ($join) {
                $join->on('cat.content_category_id', '=', 'c.content_category_id')
                    ->on('cat.school_id', '=', 'c.school_id');
            })
            ->where('c.school_id', $this->context->school()->getKey())
            ->where('c.public_id', $publicId)
            ->where('c.is_active', true)->where('cat.is_active', true)
            ->whereNotNull('c.published_at')->where('c.published_at', '<=', now())
            ->first(['c.public_id', 'c.title', 'c.body', 'c.published_at', 'cat.code as category_code', 'cat.label as category_label']);
        abort_unless($row, 404);

        return [
            'public_id' => $row->public_id,
            'title' => $row->title,
            'body' => $row->body,
            'published_at' => $row->published_at,
            'category' => ['code' => $row->category_code, 'label' => $row->category_label],
        ];
    }

    public function faqs(): array
    {
        return DB::table('education.faq_m')
            ->where('school_id', $this->context->school()->getKey())
            ->where('is_active', true)
            ->orderBy('faq_id')
            ->get(['public_id', 'question', 'answer'])
            ->map(fn ($row) => [
                'public_id' => $row->public_id,
                'question' => $row->question,
                'answer' => $row->answer,
            ])->all();
    }
}
