<?php

namespace App\Providers;

use App\Providers\Notification\EmailProviderInterface;
use App\Providers\Notification\MockEmailProvider;
use App\Providers\Notification\MockSmsProvider;
use App\Providers\Notification\SmsProviderInterface;
use App\Services\IdempotencyService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsProviderInterface::class, MockSmsProvider::class);
        $this->app->bind(EmailProviderInterface::class, MockEmailProvider::class);

        $this->app->singleton(IdempotencyService::class, function () {
            return new IdempotencyService(
                Cache::store(config('idempotency.store', 'redis')),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
