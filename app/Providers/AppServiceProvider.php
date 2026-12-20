<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureApiRateLimiters();
    }

    protected function configureApiRateLimiters(): void
    {
        $actorKey = function (Request $request): string {
            if ($request->user()?->id) {
                return 'uid:' . $request->user()->id;
            }
            $rawToken = $request->bearerToken() ?: $request->header('X-Auth-Token');
            if (is_string($rawToken) && trim($rawToken) !== '') {
                return 'tok:' . hash('sha256', trim($rawToken));
            }
            return 'ip:' . $request->ip();
        };

        RateLimiter::for('api-auth-public', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('api-visit-public', fn (Request $request) => Limit::perMinute(180)->by($actorKey($request)));
        RateLimiter::for('api-heartbeat', fn (Request $request) => Limit::perMinute(30)->by($actorKey($request)));
        RateLimiter::for('api-user-write', fn (Request $request) => Limit::perMinute(60)->by($actorKey($request)));
    }
}
