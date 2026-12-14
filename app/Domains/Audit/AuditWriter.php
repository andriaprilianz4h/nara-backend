<?php

namespace App\Domains\Audit;

use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class AuditWriter
{
    public function __construct(private SchoolContext $context) {}

    public function record(AuditEvent $event): void
    {
        abort_if(in_array($event, [AuditEvent::Activated, AuditEvent::PasswordReset], true), 403);
        $this->append($event, Auth::guard('web')->user());
    }

    // Pemegang kode telah diverifikasi. Jangan gunakan sesi lain yang mungkin masih terbuka.
    public function verifiedRecovery(User $account, bool $activation): void
    {
        $this->append($activation ? AuditEvent::Activated : AuditEvent::PasswordReset, $account);
    }

    private function append(AuditEvent $event, ?User $actor): void
    {
        $school = $this->context->school()->getKey();
        abort_unless(DB::transactionLevel() > 0 && $actor && $actor->exists && (int) $actor->school_id === $school && $actor->is_active && $actor->state === 'ACTIVE', 403);
        $row = (new AuditRow)->setTable($event->table());
        $row->school_id = $school;
        $row->user_id = $actor->getKey();
        $row->event_code = $event->value;
        $row->resource_type = $event->resource();
        abort_unless($row->save(), 503);
    }
}
