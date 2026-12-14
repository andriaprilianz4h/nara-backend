<?php

namespace App\Domains\Reporting;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReferenceService
{
    public function __construct(private SchoolContext $context) {}

    public function resolveSubmission(array $input): array
    {
        $ids = [];
        foreach (['category' => 'report_category', 'reporter_type' => 'reporter_type', 'location' => 'incident_location', 'status' => 'report_status', 'priority' => 'priority'] as $field => $name) {
            $code = match ($field) {
                'status' => 'SUBMITTED','priority' => ($input['urgent'] ?? false) ? 'HIGH' : 'MEDIUM',default => $input[$field] ?? null
            };
            $column = $name.'_id';
            $id = $code === null ? null : DB::table('master.'.$name.'_m')->where('school_id', $this->context->school()->getKey())->where('is_active', true)->where('code', $code)->value($column);
            if ($code !== null && $id === null) {
                abort_if(in_array($field, ['status', 'priority'], true), 503);
                throw ValidationException::withMessages([$field => ['Pilihan tidak tersedia.']]);
            }
            $ids[$column] = $id;
        }

        return $ids;
    }

    public function groups(): array
    {
        return [
            'categories' => $this->active(DB::table('master.report_category_m')),
            'reporter_types' => $this->active(DB::table('master.reporter_type_m')),
            'incident_locations' => $this->active(DB::table('master.incident_location_m')),
        ];
    }

    public function active(Builder $query): array
    {
        $labels = __('references', [], 'id');

        return $query->where('school_id', $this->context->school()->getKey())
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN code = 'OTHER' THEN 1 ELSE 0 END")->orderBy('code')
            ->get(['public_id', 'code', 'label'])
            ->map(fn (object $row) => [
                'public_id' => $row->public_id,
                'code' => $row->code,
                'label' => $labels[$row->code] ?? $row->label,
            ])->all();
    }
}
