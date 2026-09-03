<?php

namespace App\Providers\Filament;

use App\Filament\Pages\LogViewer;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Конфигурация Filament-админки (путь /admin): темная тема, автообнаружение
// Resources/Pages/Widgets из соответствующих папок, плюс кастомный пункт меню
// на каждый лог-файл (см. logNavigationItems() ниже).
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->darkMode(true)
            ->defaultThemeMode(ThemeMode::Dark)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->navigationItems($this->logNavigationItems())
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * One sidebar item per file under storage/logs (including storage/logs/custom/**),
     * each deep-linking to LogViewer with ?selectedFile=... — rather than a single
     * "Логи" page with an in-page dropdown.
     *
     * @return array<NavigationItem>
     */
    protected function logNavigationItems(): array
    {
        $items = [];
        $sort = 100;

        foreach (LogViewer::listLogFiles() as $path => $label) {
            $items[] = NavigationItem::make($label)
                ->icon('heroicon-o-document-text')
                ->group('Логи')
                ->sort($sort++)
                ->url(fn () => LogViewer::getUrl(['selectedFile' => $path]))
                ->isActiveWhen(fn () => request()->routeIs('filament.admin.pages.log-viewer')
                    && request()->query('selectedFile') === $path);
        }

        return $items;
    }
}
