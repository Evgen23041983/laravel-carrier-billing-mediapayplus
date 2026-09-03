<?php

namespace App\Providers;

use App\Services\BlogService;
use App\Services\CheckDataService;
use App\Services\ClickIdService;
use App\Services\Interfaces\BlogServiceInterface;
use App\Services\Interfaces\CheckDataServiceInterface;
use App\Services\Interfaces\ClickIdServiceInterface;
use App\Services\Interfaces\ot_interfaces\ReportOtServiceInterface;
use App\Services\Interfaces\ot_interfaces\SubscribeOtServiceInterface;
use App\Services\Interfaces\StatisticServiceInterface;
use App\Services\Interfaces\sub_interfaces\PinSubscribeServiceInterface;
use App\Services\Interfaces\sub_interfaces\RebillServiceInterface;
use App\Services\Interfaces\sub_interfaces\ReportServiceInterface;
use App\Services\Interfaces\sub_interfaces\SubscribeServiceInterface;
use App\Services\Interfaces\SubscribeWAPServiceInterface;
use App\Services\Interfaces\TestServiceInterface;
use App\Services\ot\ReportOtService;
use App\Services\ot\SubscribeOtService;
use App\Services\StatisticService;
use App\Services\sub\PinSubscribeService;
use App\Services\sub\RebillService;
use App\Services\sub\ReportService;
use App\Services\sub\SubscribeService;
use App\Services\SubscribeWAPService;
use App\Services\TestService;
use Illuminate\Support\ServiceProvider;

// DI-биндинги интерфейс → реализация для сервисного слоя (аналог RepositoryServiceProvider,
// но для App\Services\*) — по одному bind() на каждый сервис проекта.
class ServiceServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(
            CheckDataServiceInterface::class,
            CheckDataService::class
        );
        $this->app->bind(
            ClickIdServiceInterface::class,
            ClickIdService::class
        );
        $this->app->bind(
            ReportServiceInterface::class,
            ReportService::class
        );
        $this->app->bind(
            StatisticServiceInterface::class,
            StatisticService::class
        );
        $this->app->bind(
            SubscribeServiceInterface::class,
            SubscribeService::class
        );
        $this->app->bind(
            PinSubscribeServiceInterface::class,
            PinSubscribeService::class
        );
        $this->app->bind(
            SubscribeWAPServiceInterface::class,
            SubscribeWAPService::class
        );
        $this->app->bind(
            RebillServiceInterface::class,
            RebillService::class
        );
        $this->app->bind(
            SubscribeOtServiceInterface::class,
            SubscribeOtService::class
        );
        $this->app->bind(
            ReportOtServiceInterface::class,
            ReportOtService::class
        );
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }
}
