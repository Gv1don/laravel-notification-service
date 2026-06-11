<?php

namespace App\Providers;

use App\Services\DeduplicationService;
use App\Services\NotificationService;
use App\Services\QueueService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DeduplicationService::class);
        $this->app->singleton(QueueService::class, function () {
            return new QueueService();
        });
        $this->app->singleton(NotificationService::class, function ($app) {
            return new NotificationService(
                $app->make(DeduplicationService::class),
                $app->make(QueueService::class),
            );
        });
    }

    public function boot(): void
    {
        //
    }
}
