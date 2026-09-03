<?php

namespace App\Http\Controllers\sub;

use App\Http\Controllers\Controller;
use App\Services\Interfaces\sub_interfaces\RebillServiceInterface;

// Ежедневная cron-точка входа (GET /rebill, /etc/cron.d/gr-rebill на сервере,
// 17:00 Europe/Athens) — дозаряжает подписчиков тем же путём платного MT.
class RebillController extends Controller
{
    protected RebillServiceInterface $rebillService;

    public function __construct(RebillServiceInterface $rebillService)
    {
        $this->rebillService = $rebillService;
    }

    public function smsRebill() {
        return $this->rebillService->smsRebill();
    }


}
