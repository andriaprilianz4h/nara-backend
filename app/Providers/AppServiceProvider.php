<?php

namespace App\Providers;

use App\Domains\Identity\Console\CreateAdmin;
use App\Domains\Reporting\ClosedReportRouting;
use App\Domains\Reporting\DatabaseReportRouting;
use App\Domains\Reporting\ReportRouting;
use App\Domains\Tenancy\SchoolContext;
use App\Http\Middleware\ResolveSchoolContext;
use App\Policies\AccessPolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SchoolContext::class);
        $this->app->bind(ReportRouting::class, fn ($app) => config('reporting.routing.enabled')
            ? $app->make(DatabaseReportRouting::class)
            : $app->make(ClosedReportRouting::class));
    }

    public function boot(): void
    {
        $this->app->booted(function (): void {
            /** @var \Illuminate\Foundation\Http\Kernel $kernel */
            $kernel = $this->app->make(Kernel::class);
            $kernel->prependToMiddlewarePriority(ResolveSchoolContext::class);
        });
        if ($this->app->environment('local') && $this->app->runningInConsole()) {
            $this->commands([CreateAdmin::class]);
        }
        foreach ([
            'audit.read' => 'audit', 'account.self' => 'account', 'dashboard.view' => 'dashboard',
            'READ_AGGREGATE' => 'aggregate', 'MANAGE_ROSTER' => 'roster', 'MANAGE_CONFIG' => 'configuration',
            'reports.view' => 'report', 'cases.view' => 'assignedCase',
            'consultations.view' => 'consultation', 'stories.view' => 'story',
            'roles.delegate' => 'rolesDelegate',
            'school.profile.update' => 'schoolProfileUpdate',
        ] as $ability => $method) {
            Gate::define($ability, [AccessPolicy::class, $method]);
        }
        Gate::define('account.state', [UserPolicy::class, 'state']);
        Gate::define('account.manage', [UserPolicy::class, 'manage']);

        RateLimiter::for('report-submissions', static function (Request $request) {
            $key = hash_hmac('sha256', implode('|', [$request->attributes->getInt('pilot_school'), $request->route()->getName(), $request->ip()]), config('app.key'));

            return Limit::perMinute(5)->by($key);
        });
        RateLimiter::for('report-tracking', static function (Request $request) {
            $key = hash_hmac('sha256', implode('|', [$request->attributes->getInt('pilot_school'), $request->ip()]), config('app.key'));

            return Limit::perMinute(5)->by($key);
        });
        RateLimiter::for('recovery', static function (Request $request) {
            $key = hash_hmac('sha256', json_encode([$request->attributes->getInt('pilot_school'), $request->route()->getName(), $request->ip()]), config('app.key'));

            return Limit::perMinute(10)->by($key);
        });
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);
    }
}
