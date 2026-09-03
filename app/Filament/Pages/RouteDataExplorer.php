<?php

namespace App\Filament\Pages;

use App\Http\Controllers\CheckDataController;
use App\Http\Controllers\StatasticController;
use Filament\Pages\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lets an admin fill in a form and actually call one of this app's own read-only
 * endpoints, showing the result as a table.
 *
 * Scope is intentionally limited to endpoints that only *read* data — no
 * confirm-mo-generation / notification / delivery / rebill / blockNumber /
 * addBlackList here. Those charge real money via MediaPayPlus, send real SMS, or
 * mutate the blacklist/session state, and a "click to run" console for them
 * doesn't belong in an admin UI without a lot more guardrails than this page has.
 *
 * Routes are invoked by calling the controller method directly (via the
 * container, so constructor dependencies resolve normally) rather than an HTTP
 * self-call — same code path as the real route, without the extra hop.
 */
class RouteDataExplorer extends Page
{
    protected string $view = 'filament.pages.route-data-explorer';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static ?string $navigationLabel = 'Данные по роутам';

    protected static string|\UnitEnum|null $navigationGroup = 'Документация';

    protected static ?string $title = 'Данные по роутам';

    protected static ?int $navigationSort = 3;

    public ?string $selectedRoute = null;

    /** @var array<string, mixed> */
    public array $params = [];

    /** @var array<int|string, mixed>|null */
    public ?array $result = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->selectedRoute = array_key_first(static::routeDefinitions());
        $this->resetParamsForSelectedRoute();
    }

    public function updatedSelectedRoute(): void
    {
        $this->result = null;
        $this->error = null;
        $this->resetParamsForSelectedRoute();
    }

    protected function resetParamsForSelectedRoute(): void
    {
        $this->params = [];

        foreach ($this->currentDefinition()['fields'] ?? [] as $key => $field) {
            $this->params[$key] = $field['default'] ?? null;
        }
    }

    protected function currentDefinition(): ?array
    {
        return static::routeDefinitions()[$this->selectedRoute] ?? null;
    }

    // Собственно вызов выбранного read-only роута с параметрами формы и рендер результата
    // (либо текста ошибки, если контроллер выбросил исключение).
    public function run(): void
    {
        $this->error = null;
        $this->result = null;

        $definition = $this->currentDefinition();

        if (! $definition) {
            return;
        }

        try {
            $request = Request::create('/', $definition['http'], $this->params);
            $controller = app($definition['controller']);
            $response = $controller->{$definition['method']}($request);

            $this->result = $this->normalize($response);
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function normalize(mixed $response): array
    {
        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);

            return is_array($data) ? $data : ['result' => $data];
        }

        if ($response instanceof Response) {
            return ['raw' => $response->getContent()];
        }

        if (is_array($response)) {
            return $response;
        }

        return ['result' => is_scalar($response) ? $response : json_encode($response)];
    }

    /**
     * Finds the most "table-like" part of the result: a list of associative
     * arrays. Falls back to treating the whole result as a single row so
     * something always renders, even for odd/legacy response shapes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTableRows(): array
    {
        if (! $this->result) {
            return [];
        }

        if ($this->isListOfRows($this->result)) {
            return $this->result;
        }

        foreach ($this->result as $value) {
            if (is_array($value) && $this->isListOfRows($value)) {
                return $value;
            }
        }

        return [$this->flattenForRow($this->result)];
    }

    protected function isListOfRows(array $value): bool
    {
        return array_is_list($value) && isset($value[0]) && is_array($value[0]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function flattenForRow(array $value): array
    {
        $row = [];

        foreach ($value as $key => $item) {
            $row[$key] = is_array($item) ? json_encode($item) : $item;
        }

        return $row;
    }

    /**
     * @return array<int, string>
     */
    public function getTableColumns(): array
    {
        $columns = [];

        foreach ($this->getTableRows() as $row) {
            $columns = array_unique([...$columns, ...array_keys($row)]);
        }

        return $columns;
    }

    /**
     * The read-only route catalogue this page can call. Field types drive which
     * input the Blade view renders ("date" or plain "text").
     *
     * @return array<string, array{label: string, controller: class-string, method: string, http: string, fields: array<string, array{label: string, type: string, default?: mixed}>}>
     */
    public static function routeDefinitions(): array
    {
        return [
            'checkNumber' => [
                'label' => 'POST /api/checkNumber — StatasticController::checkApiNumber',
                'controller' => StatasticController::class,
                'method' => 'checkApiNumber',
                'http' => 'POST',
                'fields' => [
                    'msisdn' => ['label' => 'MSISDN', 'type' => 'text', 'default' => '306900000001'],
                ],
            ],
            'raw' => [
                // Роут /api/raw удалён из routes/api.php, но метод контроллера остался и
                // вызывается тут напрямую (см. докблок класса) — рабочий, просто без роута.
                'label' => 'StatasticController::getRawDataAPI (роут /api/raw удалён)',
                'controller' => StatasticController::class,
                'method' => 'getRawDataAPI',
                'http' => 'POST',
                'fields' => [
                    'date_start' => ['label' => 'Дата с', 'type' => 'date', 'default' => now()->subDay()->toDateString()],
                    'date_end' => ['label' => 'Дата по', 'type' => 'date', 'default' => now()->toDateString()],
                ],
            ],
            'rawAdmin' => [
                'label' => 'POST /api/rawAdmin — StatasticController::getRawDataAPIAdmin',
                'controller' => StatasticController::class,
                'method' => 'getRawDataAPIAdmin',
                'http' => 'POST',
                'fields' => [
                    'date_start' => ['label' => 'Дата с', 'type' => 'date', 'default' => now()->subDay()->toDateString()],
                    'date_end' => ['label' => 'Дата по', 'type' => 'date', 'default' => now()->toDateString()],
                ],
            ],
            'report-data' => [
                'label' => 'POST /api/report-data — StatasticController::getReportDailyData',
                'controller' => StatasticController::class,
                'method' => 'getReportDailyData',
                'http' => 'POST',
                'fields' => [
                    'start' => ['label' => 'Дата с', 'type' => 'date', 'default' => now()->subDay()->toDateString()],
                    'end' => ['label' => 'Дата по', 'type' => 'date', 'default' => now()->toDateString()],
                ],
            ],
            'report-rebills' => [
                'label' => 'POST /api/report-rebills — StatasticController::getReportDataWithRebills',
                'controller' => StatasticController::class,
                'method' => 'getReportDataWithRebills',
                'http' => 'POST',
                'fields' => [
                    'start' => ['label' => 'Дата с', 'type' => 'date', 'default' => now()->subDay()->toDateString()],
                    'end' => ['label' => 'Дата по', 'type' => 'date', 'default' => now()->toDateString()],
                ],
            ],
            'getLookupData' => [
                'label' => 'POST /api/getLookupData — StatasticController::getLookupData',
                'controller' => StatasticController::class,
                'method' => 'getLookupData',
                'http' => 'POST',
                'fields' => [
                    'date_start' => ['label' => 'Дата с', 'type' => 'date', 'default' => now()->subDay()->toDateString()],
                    'date_end' => ['label' => 'Дата по', 'type' => 'date', 'default' => now()->toDateString()],
                ],
            ],
            'checkMsisdn' => [
                'label' => 'POST /api/checkMsisdn — CheckDataController::checkMsisdn',
                'controller' => CheckDataController::class,
                'method' => 'checkMsisdn',
                'http' => 'POST',
                'fields' => [
                    'number' => ['label' => 'Номер', 'type' => 'text', 'default' => '306900000001'],
                ],
            ],
            'checkUnqId' => [
                'label' => 'POST /api/checkUnqId — CheckDataController::checkUniqueId',
                'controller' => CheckDataController::class,
                'method' => 'checkUniqueId',
                'http' => 'POST',
                'fields' => [
                    'uniqueid' => ['label' => 'Unique ID', 'type' => 'text', 'default' => ''],
                ],
            ],
        ];
    }
}
