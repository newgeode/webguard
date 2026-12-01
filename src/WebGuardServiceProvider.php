<?php

namespace NewGeode\WebGuard;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Config;

class WebGuardServiceProvider extends ServiceProvider
{
    public function register(){

        // Merge package config file.
        $this->mergeConfigFrom(__DIR__.'/../config/webguard.php', 'webguard');
    }

    public function boot(){

        // Publish package config file.
        $this->publishes([
            __DIR__.'/../config/webguard.php' => config_path('webguard.php'),
        ], 'webguard-publish-config');

        // Load package migrations.
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        // Load package routes.
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // Load package views files.
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'WGResourcesViews');

        // Register webguard middleware aliases.
        app('router')->aliasMiddleware(
            'webguard',
            \NewGeode\WebGuard\Http\Middleware\WebGuard::class
        );

        // Automatically define the 'webguard' log channel if it doesn't exist
        $channels = config('webguard.log_config.channel', 'webguard');
        if(!Config::has('logging.channels.'.$channels)){

            $driver = config('webguard.log_config.driver', 'daily');
            $path = config('webguard.log_config.path', storage_path('logs/webguard.log'));
            $level = config('webguard.log_config.level', 'debug');
            $retention_days = (int) config('webguard.log_config.retention_days', 30);

            Config::set('logging.channels.'.$channels, [
                'driver' => $driver,
                'path' => $path,
                'level' => $level,
                'days' => $retention_days,
            ]);
        }
    }
}