<?php

namespace NewGeode\WebGuard;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Config;

class WebGuardServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register(){

        /* Merge package config file. */
        $this->mergeConfigFrom(__DIR__.'/../config/webguard.php', 'webguard');
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(){

        /* Publish package config file. */
        $this->publishes([
            __DIR__.'/../config/webguard.php' => config_path('webguard.php'),
        ], 'webguard-publish-config');

        /* Load package migrations. */
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        /* Load package routes. */
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        /* Load package views files. */
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'WGResourcesViews');

        /* Register webguard middleware aliases. */
        app('router')->aliasMiddleware(
            'webguard',
            \NewGeode\WebGuard\Http\Middleware\WebGuard::class
        );

        /* Automatically define the 'webguard_file' cache store if it doesn't exist */
        $cache = config('webguard.package.cache.default', 'webguard');
        if(!Config::has('cache.stores.'.$cache)){
            Config::set('cache.stores.'.$cache, config('webguard.package.cache.'.$cache));
        }

        /* Automatically define the 'webguard' log channel if it doesn't exist */
        $channels = config('webguard.package.log.file.channel', 'webguard');
        if(!Config::has('logging.channels.'.$channels)){
            Config::set('logging.channels.'.$channels, (array) config('webguard.package.log.file.webguard', []));
        }
        

        /*
         * Initialize commands.
         * 
         * php artisan webguard:prune-tokens
         * php artisan webguard:under-attack
         * php artisan webguard:auto-disable-under-attack
         */
        if($this->app->runningInConsole()) {
            $this->commands([
                \NewGeode\WebGuard\Console\Commands\PruneExpiredTokens::class,
                \NewGeode\WebGuard\Console\Commands\UnderAttack::class,
                \NewGeode\WebGuard\Console\Commands\AutoDisableUnderAttackMode::class,
            ]);
        }
        
    }
}