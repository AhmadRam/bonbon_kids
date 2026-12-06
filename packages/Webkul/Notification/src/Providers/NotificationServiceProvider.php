<?php

namespace Webkul\Notification\Providers;

use Illuminate\Support\ServiceProvider;
use Webkul\Notification\Console\Commands\TestTelegramOrderNotification;

class NotificationServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'notification');

        $this->app->register(EventServiceProvider::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                TestTelegramOrderNotification::class,
            ]);
        }
    }
}
