<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckDataRequest;
use App\Http\Requests\StatisticRequest;
use App\Services\Interfaces\StatisticServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

// Админская статистика/отчёты (/api/rawAdmin, /api/report-data, /api/report-rebills,
// /api/checkNumber, /api/getLookupData, /api/admin-raw-csv и т.д.) — требуют
// заголовок api-key (middleware api.key), кроме отмеченных ниже исключений.
class StatasticController extends Controller
{
    protected StatisticServiceInterface $statisticService;
    public function __construct(StatisticServiceInterface $statisticService)
    {
        $this->statisticService = $statisticService;
    }

    // Роут /raw, который вёл сюда, удалён из routes/api.php — по HTTP больше
    // не достижим, но метод всё ещё вызывается напрямую из админки
    // (Filament RouteDataExplorer, через контейнер, минуя роутинг).
    public function getRawDataAPI(Request $request){
        if ($this->validateGetRequestRawDataAPI($request)) {
            return $this->statisticService->getRawDataAPI($request);
        }
        return Response::json([
            'status' => 'error',
            'message' => 'Error: incorrect parameters'
        ], 400);

    }

    // Агрегированные leads/profit/clicks по дате/часу (роут /rawAdmin).
    public function getRawDataAPIAdmin(Request $request){
        if ($this->validateGetRequestRawDataAPI($request)) {
            return $this->statisticService->getRawDataAPIAdmin($request);
        }
        return Response::json([
            'status' => 'error',
            'message' => 'Error: incorrect parameters'
        ], 400);

    }

    // Полная история подписок/ребиллов по одному msisdn или binom click id
    // (роут /checkNumber) — для саппорта/админки, не путать с публичным /checkMsisdn.
    public function checkApiNumber(Request $request){
        if ($this->validateMsisdnGetRequest($request)) {
            return $this->statisticService->checkApiNumber($request);
        }

        return Response::json([
            'status' => 'error',
            'message' => 'Error: incorrect parameters'
        ], 400);


    }

    // МЁРТВЫЙ КОД: роут /getRawDataAPI, который вёл сюда, удалён из routes/api.php —
    // и валидация тут даже не вызывается (в отличие от getRawDataAPI() выше).
    public function getRawDataAPIAction(Request $request): bool|string
    {
        return $this->statisticService->getRawDataAPIAction($request);
    }

    /**
     * @param Request $request
     * @return bool
     */
    private function validateGetRequestRawDataAPI(Request $request): bool
    {
        return (new StatisticRequest($request))->validateGetRawDataAPI();
    }

    // Построчный CSV-экспорт подписок/ребиллов (роут /admin-raw-csv).
    public function getRawDataAPICSV(Request $request){
        if ($this->validateReportDailyData($request)) {
            return $this->statisticService->getRawDataAPICSV($request);
        }
        return Response::json([
            'status' => 'error',
            'message' => 'Error: incorrect parameters'
        ], 400);
    }

    // HLR/carrier-check статистика (роут /getLookupData) — не связано с SMS-биллингом,
    // без api.key и без валидации запроса.
    public function getLookupData(Request $request)
    {
        return $this->statisticService->getLookupData($request);
    }

    // Дневная воронка leads→charged→revenue→unsubscribed по (дата, оператор, сервис)
    // (роут /report-data). Ответ оборачивается в лишний внешний массив — так исторически
    // сложилось в контракте, сервис уже возвращает готовый массив строк.
    public function getReportDailyData(Request $request)
    {
        if ($this->validateReportDailyData($request)) {
            return response()->json([
             $this->statisticService->getReportDailyData($request->all())
            ]);
        }

        return Response::json([
            'status' => 'error',
            'message' => 'Error: incorrect parameters'
        ], 400);

    }

    // Тот же период/фильтры, что у /report-data, но одна строка на сессию подписки
    // с её ребиллами (роут /report-rebills) — не агрегат по дате.
    public function getReportDataWithRebills(Request $request){
        if ($this->validateReportDailyData($request)) {
            return response()->json([
                $this->statisticService->getReportDataWithRebills($request->all())
            ]);
        }

        return Response::json([
            'status' => 'error',
            'message' => 'Error: incorrect parameters'
        ], 400);
    }

    private function validateReportDailyData(Request $request): bool
    {
        return (new StatisticRequest($request))->getReportDailyData();
    }

    private function validateMsisdnGetRequest(Request $request): bool
    {
        return (new CheckDataRequest($request))->validateNumberGet();
    }
}
