<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use PHPOpenSourceSaver\JWTAuth\Http\Parser\AuthHeaders;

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
        // Outside production, lazy loading a relationship throws, so N+1 queries surface early.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Login and registration: 10 attempts per minute per IP address.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Token refresh: runs on every page load and when an access token expires.
        RateLimiter::for('refresh', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        // Read JWTs only from the "Authorization: Bearer" header. By default jwt-auth also
        // accepts ?token=, a "token" body field, route parameters and a "token" cookie: URLs
        // end up in server logs and browser history, and a cookie would expose the API to CSRF.
        // Runs after every provider has booted, because jwt-auth adds its parsers during boot.
        $this->app->booted(function () {
            $this->app['tymon.jwt.parser']->setChain([new AuthHeaders]);
        });
    }
}
