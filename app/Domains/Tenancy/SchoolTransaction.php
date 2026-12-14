<?php

namespace App\Domains\Tenancy;

use App\Models\School;
use Closure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class SchoolTransaction
{
    public function __construct(private SchoolContext $context) {}

    public function run(int $school, Closure $action, bool $write = false): mixed
    {
        $nested = app()->runningUnitTests() && DB::transactionLevel() === 1 && DB::connection()->getPdo()->inTransaction();
        abort_if(app()->runningUnitTests() && $write && ! $nested, 503);
        abort_unless($school > 0 && ($nested || DB::transactionLevel() === 0) && DB::getDriverName() === 'pgsql', 503);

        if ($nested && ! $write) {
            DB::beginTransaction();
        }
        try {
            return DB::transaction(function () use ($school, $action, $write, $nested) {
                if (! $write) {
                    DB::statement('SET TRANSACTION READ ONLY');
                }
                DB::statement('SET LOCAL ROLE nara_app');
                DB::selectOne("SELECT set_config('nara.school_id', ?, true)", [(string) $school]);
                $active = School::where('is_active', true)->find($school);
                abort_unless($active, 403);
                $response = $this->context->within($active, $action);
                // Pipeline Laravel dapat mengubah exception menjadi respons di dalam transaksi.
                $exception = $response instanceof Response ? (get_object_vars($response)['exception'] ?? null) : null;
                if ($exception instanceof \Throwable) {
                    throw $exception;
                }

                // RELEASE SAVEPOINT mempertahankan SET LOCAL hingga transaksi luar selesai.
                if ($nested && $write) {
                    DB::statement("SET LOCAL nara.school_id = ''");
                    DB::statement('SET LOCAL ROLE NONE');
                }

                return $response;
            });
        } finally {
            if ($nested && ! $write) {
                DB::rollBack(1);
            }
        }
    }
}
