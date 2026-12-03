<?php

namespace App\Providers;

use App\Support\RequiredEnv;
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
        // Fail closed: outside the test suite the platform refuses to boot without its secrets.
        // Console commands are exempt; every secret is also required at the point of use.
        if (! $this->app->environment('testing') && ! $this->app->runningInConsole()) {
            RequiredEnv::assertPresent(RequiredEnv::PLATFORM);
            if (! $this->app->environment('local')) {
                RequiredEnv::assertPresent(RequiredEnv::NON_LOCAL);
            }
        }
    }
}
