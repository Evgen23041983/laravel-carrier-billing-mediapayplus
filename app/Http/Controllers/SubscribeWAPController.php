<?php

namespace App\Http\Controllers;

use App\Services\Interfaces\SubscribeWAPServiceInterface;
use Illuminate\Http\Request;

// Не навешан ни на один роут в routes/api.php/web.php — недостижимый код
// (похоже, наследие WAP-флоу, которого в текущей MediaPayPlus-интеграции нет).
class SubscribeWAPController extends Controller
{
    protected SubscribeWAPServiceInterface $subscribeWAPService;
    public function __construct(SubscribeWAPServiceInterface $subscribeWAPService)
    {
        $this->subscribeWAPService = $subscribeWAPService;
    }
    public function addNumber(Request $request){
        $this->subscribeWAPService->addNumber($request);
    }
}
