<?php

namespace App\Providers;

use App\Services\DbService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->bind('db', function () {
            return new DbService();
        });
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }
}
