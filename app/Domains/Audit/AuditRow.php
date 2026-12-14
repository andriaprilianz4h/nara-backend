<?php

namespace App\Domains\Audit;

use Illuminate\Database\Eloquent\Model;

/** @internal INSERT tanpa RETURNING karena nara_app tidak memiliki SELECT. */
final class AuditRow extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected static function booted(): void
    {
        self::updating(static fn () => false);
        self::deleting(static fn () => false);
    }
}
