<?php

namespace App\Providers;

use App\Repositories\AffiliateRepository;
use App\Repositories\BlackListRepository;
use App\Repositories\BlogRepository;
use App\Repositories\BusinessNumberRepository;
use App\Repositories\ClickIdRepository;
use App\Repositories\CommandRepository;
use App\Repositories\DeliveryChargeSMSRepository;
use App\Repositories\DeliveryMessageSMSRepository;
use App\Repositories\DeliveryReportsRepository;
use App\Repositories\DeliverySMSRepository;
use App\Repositories\Interfaces\AffiliateRepositoryInterface;
use App\Repositories\Interfaces\BlackListRepositoryInterface;
use App\Repositories\Interfaces\BlogRepositoryInterface;
use App\Repositories\Interfaces\BusinessNumberRepositoryInterface;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\CommandRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryReportsRepositoryInterface;
use App\Repositories\Interfaces\DeliverySMSRepositoryInterface;
use App\Repositories\Interfaces\KeywordRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\MessageTypeRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\PartnerSetupRepositoryInterface;
use App\Repositories\Interfaces\PostBackLinkRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Repositories\Interfaces\RegistrationLinkRepositoryInterface;
use App\Repositories\Interfaces\ReportRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\ServiceSetupDataRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use App\Repositories\Interfaces\UserAgentRepositoryInterface;
use App\Repositories\Interfaces\UserFlagRepositoryInterface;
use App\Repositories\KeywordRepository;
use App\Repositories\MessageStatusRepository;
use App\Repositories\MessageTypeRepository;
use App\Repositories\OperatorRepository;
use App\Repositories\PartnerSetupRepository;
use App\Repositories\PostBackLinkRepository;
use App\Repositories\RebillRepository;
use App\Repositories\RegistrationLinkRepository;
use App\Repositories\ReportRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\ServiceSetupDataRepository;
use App\Repositories\SessionClickIdRepository;
use App\Repositories\TestNumbersRepository;
use App\Repositories\UserAgentRepository;
use App\Repositories\UserFlagRepository;
use Illuminate\Support\ServiceProvider;

// Центральный DI-реестр: каждый репозиторий проекта биндится тут интерфейс → реализация.
// Контроллеры/сервисы получают только интерфейсы через конструктор — это позволяет
// подменять реализацию в тестах через $this->app->instance(Interface::class, mock).
class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(
            BlackListRepositoryInterface::class,
            BlackListRepository::class
        );
        $this->app->bind(
            BusinessNumberRepositoryInterface::class,
            BusinessNumberRepository::class
        );
        $this->app->bind(
            ClickIdRepositoryInterface::class,
            ClickIdRepository::class
        );
        $this->app->bind(
            CommandRepositoryInterface::class,
            CommandRepository::class
        );
        $this->app->bind(
            DeliveryChargeSMSRepositoryInterface::class,
            DeliveryChargeSMSRepository::class
        );
        $this->app->bind(
            DeliveryMessageSMSRepositoryInterface::class,
            DeliveryMessageSMSRepository::class
        );
        $this->app->bind(
            DeliveryMessageSMSRepositoryInterface::class,
            DeliveryMessageSMSRepository::class
        );
        $this->app->bind(
            DeliverySMSRepositoryInterface::class,
            DeliverySMSRepository::class
        );
        $this->app->bind(
            DeliveryReportsRepositoryInterface::class,
            DeliveryReportsRepository::class
        );
        $this->app->bind(
            KeywordRepositoryInterface::class,
            KeywordRepository::class
        );
        $this->app->bind(
            MessageStatusRepositoryInterface::class,
            MessageStatusRepository::class
        );
        $this->app->bind(
            MessageTypeRepositoryInterface::class,
            MessageTypeRepository::class
        );
        $this->app->bind(
            OperatorRepositoryInterface::class,
            OperatorRepository::class
        );
        $this->app->bind(
            PartnerSetupRepositoryInterface::class,
            PartnerSetupRepository::class
        );
        $this->app->bind(
            RebillRepositoryInterface::class,
            RebillRepository::class
        );
        $this->app->bind(
            RegistrationLinkRepositoryInterface::class,
            RegistrationLinkRepository::class
        );
        $this->app->bind(
            ServiceRepositoryInterface::class,
            ServiceRepository::class
        );
        $this->app->bind(
            ServiceSetupDataRepositoryInterface::class,
            ServiceSetupDataRepository::class
        );
        $this->app->bind(
            SessionClickIdRepositoryInterface::class,
            SessionClickIdRepository::class
        );
        $this->app->bind(
            TestNumbersRepositoryInterface::class,
            TestNumbersRepository::class
        );
        $this->app->bind(
            UserFlagRepositoryInterface::class,
            UserFlagRepository::class
        );
        $this->app->bind(
            UserAgentRepositoryInterface::class,
            UserAgentRepository::class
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
