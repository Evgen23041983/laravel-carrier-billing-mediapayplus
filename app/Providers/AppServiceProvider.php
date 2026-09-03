<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

// Единственная кастомизация — принудительный https-scheme для URL за прод-прокси (см. boot()).
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The app sits behind a reverse proxy that terminates TLS and forwards plain
        // HTTP internally. Without this, Laravel/Livewire generate http:// URLs (e.g.
        // the Livewire update endpoint), which the browser blocks as mixed content on
        // an https:// page.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
