<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\TelescopeServiceProvider as VendorTelescopeServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope is a local debugging tool: it is a dev dependency and is only
        // switched on in the local environment. The class_exists() guards keep the
        // app booting when it is not installed (production installs, fresh clones).
        // See README > "Debugging locally".
        if ($this->app->environment('local')
            && config('telescope.enabled', false)
            && class_exists(VendorTelescopeServiceProvider::class) // the package (composer require --dev)
            && class_exists(TelescopeServiceProvider::class)) {    // ours: app/Providers/TelescopeServiceProvider.php
            $this->app->register(VendorTelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Turn every accidental N+1 query into a loud exception while developing and
        // testing. In production it stays off, so a missed eager load never takes
        // the site down: it is only slow.
        Model::preventLazyLoading(! $this->app->isProduction());
    }
}
