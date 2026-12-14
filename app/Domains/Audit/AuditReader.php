<?php

namespace App\Domains\Audit;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class AuditReader
{
    public function __construct(private SchoolContext $context) {}

    public function latest(): Collection
    {
        Gate::authorize('audit.read');
        // Tidak pernah membaca tabel dasar. View harus dipasang dan diizinkan secara terpisah.
        abort_unless(DB::scalar(<<<'SQL'
SELECT EXISTS (
 SELECT FROM pg_class c JOIN pg_namespace n ON c.relnamespace=n.oid
 WHERE n.nspname='audit' AND c.relname='events_v' AND c.relkind='v'
 AND 'security_barrier=true'=ANY(c.reloptions)
 AND has_table_privilege(c.oid,'SELECT')
)
SQL), 403);

        return DB::table('audit.events_v')->where('school_id', $this->context->school()->getKey())
            ->whereIn('event_code', array_column(AuditEvent::cases(), 'value'))
            ->orderByDesc('created_at')->orderByDesc('public_id')->limit(50)
            ->get(['public_id', 'event_code', 'created_at']);
    }
}
