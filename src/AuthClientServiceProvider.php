<?php

namespace Tabrasschaat\AuthClient;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

class AuthClientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/auth-client.php', 'auth-client');
        $this->app->bind(AuthServer::class, fn ($app) => new AuthServer(
            $app->make(Factory::class), $app['config']->get('auth-client'), $app->isProduction(),
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/auth-client.php' => config_path('auth-client.php')], 'auth-client-config');
    }
}
