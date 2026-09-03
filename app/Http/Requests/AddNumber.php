<?php

namespace App\Http\Requests;

use App\Traits\LogsTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Валидатор входа в флоу подписки (/confirm-mo-generation) — НЕ Laravel
// FormRequest, обычный класс: контроллер создаёт его вручную (new AddNumber($request))
// и зовёт validateGet(). Обязательные поля: service, msisdn (см. ниже).
class AddNumber
{
    use LogsTrait;

    protected Request $request;

    public string $errorMessage = '';
    public int $errorCode = 400;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    public function validateGet(): bool
    {
        // 🔐 API KEY CHECK
        // Проверка api-key закомментирована — сейчас этот роут открыт без ключа,
        // переменная $apiKey ниже фактически не используется.
        $apiKey = $this->request->header('api-key');

//        if (!$apiKey) {
//            $this->errorCode = 403;
//            $this->errorMessage = 'Forbidden';
//            return false;
//        }
//
//        if ($apiKey !== config('services.admin_api_key')) {
//            $this->errorCode = 401;
//            $this->errorMessage = 'Unauthorized';
//            return false;
//        }

        // 📌 VALIDATION
        $this->saveLog(
            'incomeNumber' . __CLASS__ . ', method: ' . __FUNCTION__,
            'smsAuthorize',
            $this->request->input()
        );

        $validator = Validator::make($this->request->all(), [
            'service' => 'required|string',
            // International format, digits only, no leading '+' (matches real traffic,
            // e.g. "306900000001") — E.164 allows up to 15 digits total.
            'msisdn' => ['required', 'regex:/^\d{8,15}$/'],
        ]);

        if ($validator->fails()) {

            $this->errorCode = 400;

            if ($validator->errors()->has('msisdn')) {
                $this->errorMessage = $this->request->filled('msisdn')
                    ? 'Invalid parameter: number.'
                    : 'Missing required parameter: number.';
            } else {
                $this->errorMessage = $validator->errors()->first();
            }

            $this->saveLog(
                'error validate ' . __CLASS__,
                'smsAuthorize',
                $validator->errors()->toJson()
            );

            return false;
        }

        return true;
    }
}
