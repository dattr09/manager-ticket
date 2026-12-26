<?php

namespace App\Providers;

use App\Database\PreciseMySqlConnection;
use App\Services\SystemHealth;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Connection::resolverFor('mysql', fn ($pdo, $database, $prefix, $config) => new PreciseMySqlConnection($pdo, $database, $prefix, $config));
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        // Worker báo còn sống, tối đa một lần mỗi phút.
        Event::listen(Looping::class, function () {
            if (Cache::add('worker-heartbeat', 1, 60)) {
                SystemHealth::beat('worker');
            }
        });
    }
}
