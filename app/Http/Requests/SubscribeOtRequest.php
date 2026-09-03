<?php

namespace App\Http\Requests;

use App\Traits\LogsTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Не используется нигде в проекте (проверено grep'ом) — похоже на наследие
// старого флоу (OT = other/старая версия?). Все правила ниже закомментированы,
// так что даже если подключить — валидация ничего не проверяет.
class SubscribeOtRequest
{
    use LogsTrait;
    protected Request $request;
    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /**
     * @return bool
     */
    public function validateGet(): bool
    {
        $this->saveLog('input', 'subscribeDeliveryOt', $this->request->input());
        $validator = Validator::make($this->request->all(), [
//            'messageId' => 'required|string',
//            'businessNumber' => 'required|string',
//            'time' => 'required|string',
//            'sessionId' => 'required|string',
//            'msisdn' => 'required|string',
//            'operatorCode' => 'required|string',
//            'keyword' => 'required|string|min:2',
//            'command' => 'required|string',
//            'content' => 'required|string|max:128'
        ]);

        if ($validator->fails()) {
            $this->saveLog('error validate', 'subscribeDeliveryOt', $validator->errors()->toJson());
            return false;
        } else {
            return true;
        }
    }
}
