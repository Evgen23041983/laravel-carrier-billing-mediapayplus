<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClickIdRequest;
use App\Services\Interfaces\ClickIdServiceInterface;
use Illuminate\Http\Request;

// Приём/чистка click-логов (партнёрский трекинг клика до захода на лендинг) —
// отдельная от подписки сущность, session_click_ids ссылается на неё по core_click_id.
class ClickIdController extends Controller
{

    protected ClickIdServiceInterface $clickIdService;
    public function __construct(ClickIdServiceInterface $clickIdService)
    {
        $this->clickIdService = $clickIdService;
    }


    // Роут /addData — click-лог от лендинга (partner/binom-параметры трекинга).
    public function insertClickID(Request $request)
    {
        if ($this->validateClickIDGet($request)) {
            return $this->clickIdService->clickIdService($request);
        }
        return 'Error: incorrect parameters';
    }


    // Роут /addDataWRAPI — тот же click-лог, но другой набор полей (API-интеграция,
    // не лендинг напрямую).
    public function insertClickIdAPI(Request $request)
    {
        if ($this->validateClickIDGetApi($request)) {
            return $this->clickIdService->insertClickIdAPI($request);
        }
        return 'Error: incorrect parameters';

    }

    /**
     * @return string
     */
    public function insertClickLogTemp(): string
    {
        return $this->clickIdService->insertClickLogTemp();
    }

    /**
     * @param Request $request
     * @return bool
     */
    private function validateClickIDGet(Request $request): bool
    {
        return (new ClickIdRequest($request))->validateClickIDGet();
    }

    /**
     * @param Request $request
     * @return bool
     */
    private function validateClickIDGetApi(Request $request): bool
    {
        return (new ClickIdRequest($request))->validateClickIDApiGet();
    }

    public function delClickLog(Request $request): string
    {
        return $this->clickIdService->delClickLog($request);
    }


}
