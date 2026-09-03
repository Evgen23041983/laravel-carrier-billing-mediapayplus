<?php

namespace App\Http\Controllers\sub;

use App\Enums\ResponseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddNumber;
use App\Library\TMTAPI;
use App\Services\Interfaces\sub_interfaces\PinSubscribeServiceInterface;
use Illuminate\Http\Request;

// Первый шаг флоу подписки: приём MSISDN с лендинга (/confirm-mo-generation,
// старый путь /confirm-pin-generation — алиас, см. routes/api.php).
class PinSubscribeController extends Controller
{
    protected PinSubscribeServiceInterface $pinSubscribeService;
    public function __construct(PinSubscribeServiceInterface $pinSubscribeService)
    {
        $this->pinSubscribeService = $pinSubscribeService;
    }

    // Валидация msisdn/service, дальше вся логика (TMT-резолв оператора,
    // запись сессии) — в PinSubscribeService::addNumber().
    public function addNumber(Request $request, TMTAPI $TMTAPI)
    {
        $validator = new AddNumber($request);

        if ($validator->validateGet()) {
            return $this->pinSubscribeService->addNumber($request, $TMTAPI);
        }

        return response()->json([
            'status' => 'error',
            'message' => $validator->errorMessage
        ], 400);
    }

    // ВНИМАНИЕ: PinSubscribeServiceInterface объявляет только addNumber() — методов
    // closeSubscription()/closeSubscription2() в PinSubscribeService НЕТ. Вызов этих
    // роутов сейчас падает с "Call to undefined method" в рантайме — не подключены
    // ни к одному активному роуту в routes/api.php, поэтому баг не проявляется живьём,
    // но если их когда-то подключат — сначала реализовать в сервисе.
    public function closeSubscription(Request $request){
        $this->pinSubscribeService->closeSubscription($request);
    }

    public function closeSubscription2(){
        $this->pinSubscribeService->closeSubscription2();
    }
}
