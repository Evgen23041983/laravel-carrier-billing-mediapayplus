<?php

namespace App\Services\Interfaces;

// Контракт неполный: StatisticService реализует ещё много методов отчётности
// (getRawDataAPIAdmin, getRawDataAPICSV, getLookupData, getReportDailyData,
// getReportDataWithRebills и др.), не вынесенных сюда — см. StatasticController.
interface StatisticServiceInterface
{
    // getRawDataAPI() — мёртвый код, роут /raw удалён (см. класс StatisticService).
    public function getRawDataAPI($request): false|string;
    public function checkApiNumber($request);
}
