<?php

namespace App\Http\Controllers\sub;

use App\Http\Controllers\Controller;
use App\Services\Interfaces\sub_interfaces\ReportServiceInterface;
use Illuminate\Http\Request;

// MO-коллбэк MediaPayPlus (роут /sub/notification, миддлварь mo.notification):
// подписчик отправил SMS на шорткод — opt-in/opt-out по ключевому слову.
class ReportController extends Controller
{
    protected ReportServiceInterface $reportService;
    public function __construct(ReportServiceInterface $reportService)
    {
        $this->reportService = $reportService;
    }

    public function notification(Request $request): string
    {
        return $this->reportService->notification($request);
    }
}
