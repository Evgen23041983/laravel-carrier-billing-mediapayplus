<?php

namespace App\Http\Controllers\sub;

use App\Http\Controllers\Controller;
use App\Services\Interfaces\sub_interfaces\SubscribeServiceInterface;
use Illuminate\Http\Request;

// DN-коллбэк MediaPayPlus (роут /sub/delivery, миддлварь mo.delivery): статус
// доставки/списания конкретной попытки MT + каскадный фолбэк на пониженный тариф.
class SubscribeController extends Controller
{
    protected SubscribeServiceInterface $SubscribeService;
    public function __construct(SubscribeServiceInterface $SubscribeService)
    {
        $this->SubscribeService = $SubscribeService;
    }
    // Ответ "OK" обязателен по контракту вендора независимо от исхода —
    // вся логика (и её ошибки) остаётся внутри smsDeliveryAction(), наружу не всплывает.
    public function smsDeliveryAction(Request $request): string
    {
        $this->SubscribeService->smsDeliveryAction($request);
        return 'OK';
    }
}
