<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Register PointsService
        $this->app->singleton(\App\Services\PointsService::class, function ($app) {
            return new \App\Services\PointsService();
        });
    }
}
