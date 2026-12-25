<?php

namespace App\Providers;

use App\Models\AccessToken;
use App\Support\FastMySqlConnector;
use App\Support\TableColumns;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('db.connector.mysql', FastMySqlConnector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(AccessToken::class);
        Event::listen(MigrationsEnded::class, fn () => TableColumns::forget());
    }
}
