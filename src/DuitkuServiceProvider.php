<?php

namespace Abdasis\Duitku;

use Abdasis\Duitku\Client\DuitkuClient;
use Illuminate\Support\ServiceProvider;

class DuitkuServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/duitku.php', 'duitku');

        $this->app->singleton(DuitkuClient::class);
        $this->app->singleton(DuitkuService::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/webhook.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/duitku.php' => config_path('duitku.php'),
            ], 'duitku-config');

            $this->publishes([
                __DIR__.'/../database/migrations/' => database_path('migrations'),
            ], 'duitku-migrations');
        }
    }
}
