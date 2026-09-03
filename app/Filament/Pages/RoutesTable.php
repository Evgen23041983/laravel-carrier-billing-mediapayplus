<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

// Таблица-справочник всех API-роутов проекта для админов (искать/фильтровать по
// методу и группе) — источник данных ниже, не Route::getRoutes(), см. routeCatalog().
class RoutesTable extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.routes-table';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected static ?string $navigationLabel = 'Роуты API';

    protected static string|\UnitEnum|null $navigationGroup = 'Документация';

    protected static ?string $title = 'Роуты API';

    protected static ?int $navigationSort = 0;

    public function table(Table $table): Table
    {
        return $table
            // Non-Eloquent data source: Filament doesn't apply search/filters/sort to
            // an array automatically (that's normally the query builder's job), so
            // this closure has to do it itself. Parameter names are matched by
            // Filament's closure injection to the current search/filter/sort state.
            ->records(function (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection): array {
                $records = collect(static::routeCatalog());

                if (filled($search)) {
                    $needle = mb_strtolower($search);
                    $records = $records->filter(fn (array $r) => str_contains(mb_strtolower($r['path']), $needle)
                        || str_contains(mb_strtolower($r['controller']), $needle)
                        || str_contains(mb_strtolower($r['notes']), $needle));
                }

                if (filled($group = $filters['group']['value'] ?? null)) {
                    $records = $records->where('group', $group);
                }

                if (filled($method = $filters['method']['value'] ?? null)) {
                    $records = $records->where('method', $method);
                }

                if (filled($sortColumn)) {
                    $records = $records->sortBy($sortColumn, SORT_REGULAR, $sortDirection === 'desc');
                }

                return $records->values()->all();
            })
            ->columns([
                Tables\Columns\TextColumn::make('method')
                    ->label('Метод')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'GET' => 'success',
                        'POST' => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('path')
                    ->label('Путь')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('controller')
                    ->label('Контроллер / метод')
                    ->fontFamily('mono')
                    ->searchable()
                    ->wrap(),
                Tables\Columns\TextColumn::make('group')
                    ->label('Группа')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                Tables\Columns\IconColumn::make('auth')
                    ->label('api-key')
                    ->boolean(),
                Tables\Columns\TextColumn::make('notes')
                    ->label('Поля / заметки')
                    ->wrap()
                    ->limit(200),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('group')
                    ->label('Группа')
                    ->options(fn (): array => collect(static::routeCatalog())->pluck('group', 'group')->unique()->all()),
                Tables\Filters\SelectFilter::make('method')
                    ->label('Метод')
                    ->options(['GET' => 'GET', 'POST' => 'POST']),
            ])
            ->defaultSort('path')
            ->paginated(false);
    }

    /**
     * Static route catalogue mirroring docs/api-reference.md — kept here as plain
     * data (not introspected from Route::getRoutes()) so it can carry the
     * human-written notes (required fields, known bugs, "legacy" caveats) that
     * live alongside each route in that document.
     *
     * @return array<int, array{method: string, path: string, controller: string, group: string, auth: bool, notes: string}>
     */
    public static function routeCatalog(): array
    {
        return [
            // Subscription Flow & Callbacks
            ['method' => 'POST', 'path' => '/api/confirm-mo-generation', 'controller' => 'PinSubscribeController::addNumber', 'group' => 'Subscription Flow', 'auth' => false, 'notes' => 'Обязательные: msisdn, service. Middleware add.number подставляет clickid/userip/url по умолчанию. Старый путь /api/confirm-pin-generation зарегистрирован как алиас на тот же роут.'],
            ['method' => 'POST', 'path' => '/api/sub/notification', 'controller' => 'ReportController::notification', 'group' => 'Subscription Flow', 'auth' => false, 'notes' => 'MediaPayPlus MO callback. AI = opt-in, STOP = opt-out. Middleware mo.notification.'],
            ['method' => 'POST', 'path' => '/api/sub/delivery', 'controller' => 'SubscribeController::smsDeliveryAction', 'group' => 'Subscription Flow', 'auth' => false, 'notes' => 'MediaPayPlus DN callback. status 0/3/5 → одноразовый фолбэк на тариф 0.57. Middleware mo.delivery.'],
            ['method' => 'GET', 'path' => '/api/rebill', 'controller' => 'RebillController::smsRebill', 'group' => 'Subscription Flow', 'auth' => false, 'notes' => 'Без параметров. Ежедневный cron; окно 14 дней, открывается заново каждый месяц в день подписки.'],

            // Click ID Tracking
            ['method' => 'POST', 'path' => '/api/addData', 'controller' => 'ClickIdController::insertClickID', 'group' => 'Click ID Tracking', 'auth' => false, 'notes' => 'Валидация отключена. Поля: core_click_id, binom_click_id, aff_click_id, affiliate_id, pid, company_id, sub1–sub5.'],
            ['method' => 'POST', 'path' => '/api/addDataWRAPI', 'controller' => 'ClickIdController::insertClickIdAPI', 'group' => 'Click ID Tracking', 'auth' => false, 'notes' => 'Валидация отключена. Поля: partnerId, affiliateId, platformLpId, coreClickId, affiliateClickId, sub2, sub3, serviceName, subscriptionType, binomClickId.'],
            ['method' => 'GET', 'path' => '/api/insertClickLogTemp', 'controller' => 'ClickIdController::insertClickLogTemp', 'group' => 'Click ID Tracking', 'auth' => false, 'notes' => 'Без параметров.'],
            ['method' => 'GET', 'path' => '/api/delClickLog', 'controller' => 'ClickIdController::delClickLog', 'group' => 'Click ID Tracking', 'auth' => false, 'notes' => 'Формальной валидации нет, ожидаемые параметры не ясны из кода.'],

            // Check Data
            ['method' => 'POST', 'path' => '/api/checkMsisdn', 'controller' => 'CheckDataController::checkMsisdn', 'group' => 'Check Data', 'auth' => false, 'notes' => 'Обязательно: number.'],
            ['method' => 'POST', 'path' => '/api/checkUnqId', 'controller' => 'CheckDataController::checkUniqueId', 'group' => 'Check Data', 'auth' => true, 'notes' => 'Валидация тела отключена (предполагаемое поле: uniqueid).'],
            ['method' => 'POST', 'path' => '/api/addBlackList', 'controller' => 'CheckDataController::addBlackList', 'group' => 'Check Data', 'auth' => false, 'notes' => 'Обязательно: number.'],
            ['method' => 'POST', 'path' => '/api/events', 'controller' => 'CheckDataController::insertEvents', 'group' => 'Check Data', 'auth' => false, 'notes' => 'pub_id, partner_id, event_type, company, os — уходит в insertEventJob.'],
            ['method' => 'POST', 'path' => '/api/updateDataWR', 'controller' => 'CheckDataController::updateClickButton', 'group' => 'Check Data', 'auth' => false, 'notes' => 'clickId, partnerClickId (оба опциональны).'],
            ['method' => 'POST', 'path' => '/api/blockNumber', 'controller' => 'CheckDataController::blockNumber', 'group' => 'Check Data', 'auth' => false, 'notes' => 'number, is_user_active, type_sub (блокирует при type_sub === onetime).'],

            // Admin / Statistics
            ['method' => 'POST', 'path' => '/api/checkNumber', 'controller' => 'StatasticController::checkApiNumber', 'group' => 'Admin / Statistics', 'auth' => true, 'notes' => 'Обязательно: msisdn.'],
            ['method' => 'POST', 'path' => '/api/rawAdmin', 'controller' => 'StatasticController::getRawDataAPIAdmin', 'group' => 'Admin / Statistics', 'auth' => true, 'notes' => 'date_start, date_end.'],
            ['method' => 'POST', 'path' => '/api/admin-raw-csv', 'controller' => 'StatasticController::getRawDataAPICSV', 'group' => 'Admin / Statistics', 'auth' => false, 'notes' => 'start, end; опционально subscription_type, partner_ids[], affiliate_ids[], service_names[], operator_codes[], partner_names[], offer_names[].'],
            ['method' => 'POST', 'path' => '/api/getLookupData', 'controller' => 'StatasticController::getLookupData', 'group' => 'Admin / Statistics', 'auth' => false, 'notes' => 'date_start, date_end; опционально partner_ids[], affiliate_ids[], group_by[].'],
            ['method' => 'POST', 'path' => '/api/report-data', 'controller' => 'StatasticController::getReportDailyData', 'group' => 'Admin / Statistics', 'auth' => true, 'notes' => 'start, end; опциональные фильтры-массивы.'],
            ['method' => 'POST', 'path' => '/api/report-rebills', 'controller' => 'StatasticController::getReportDataWithRebills', 'group' => 'Admin / Statistics', 'auth' => true, 'notes' => 'start, end; опциональные фильтры-массивы.'],

            // Misc / Legacy
            ['method' => 'GET', 'path' => '/api/user', 'controller' => 'Closure (auth:sanctum)', 'group' => 'Misc / Legacy', 'auth' => false, 'notes' => 'Дефолтный scaffold-роут Laravel/Sanctum, к сервису отношения не имеет.'],
            ['method' => 'GET', 'path' => '/api/test', 'controller' => 'TestController::test', 'group' => 'Misc / Legacy', 'auth' => false, 'notes' => 'dev/debug-эндпоинт, dd() разницы двух захардкоженных массивов номеров. Не для продакшена.'],
            ['method' => 'GET', 'path' => '/', 'controller' => 'Closure', 'group' => 'Misc / Legacy', 'auth' => false, 'notes' => 'Health check, возвращает строку "ok".'],
            ['method' => 'POST', 'path' => '/cz/mo', 'controller' => 'SubscribeController::smsDeliveryAction', 'group' => 'Misc / Legacy', 'auth' => false, 'notes' => 'То же самое, что /api/sub/delivery, но без /api и без middleware NormalizesMoDelivery. Похоже на остаток от шаблона другой страны.'],
            ['method' => 'POST', 'path' => '/cz/mo/report', 'controller' => 'ReportController::notification', 'group' => 'Misc / Legacy', 'auth' => false, 'notes' => 'То же самое, что /api/sub/notification, та же оговорка.'],
        ];
    }
}
