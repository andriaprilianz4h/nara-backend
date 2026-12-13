<?php

namespace App\Providers;

use App\Domains\Identity\Console\CreateAdmin;
use App\Domains\Tenancy\SchoolContext;
use App\Http\Middleware\ResolveSchoolContext;
use App\Policies\AccessPolicy;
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
    }

    public function boot(): void
    {
        $this->app->booted(fn () => $this->app->make(Kernel::class)->prependToMiddlewarePriority(ResolveSchoolContext::class));
        if ($this->app->environment('local') && $this->app->runningInConsole()) {
            $this->commands([CreateAdmin::class]);
        }
        foreach ([
            'account.self' => 'account', 'dashboard.view' => 'dashboard',
            'READ_AGGREGATE' => 'aggregate', 'MANAGE_ROSTER' => 'roster', 'MANAGE_CONFIG' => 'configuration',
            'reports.view' => 'report', 'cases.view' => 'assignedCase',
            'consultations.view' => 'consultation', 'stories.view' => 'story',
        ] as $ability => $method) {
            Gate::define($ability, [AccessPolicy::class, $method]);
        }
        RateLimiter::for('recovery', static function (Request $request) {
            $key = hash_hmac('sha256', json_encode([$request->attributes->getInt('pilot_school'), $request->route()->getName(), $request->ip()]), config('app.key'));

            return Limit::perMinute(10)->by($key);
        });
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);
    }
}
