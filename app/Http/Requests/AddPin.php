<?php

namespace App\Http\Requests;

use App\Traits\LogsTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Не используется нигде в проекте (проверено grep'ом) — похоже на наследие
// старого PIN/OTP-флоу. Проверить перед использованием, актуален ли ещё.
class AddPin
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
        // Проверка api-key закомментирована — сейчас не применяется.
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

        // 📌 LOG INPUT
        $this->saveLog(
            'input_pin ' . __CLASS__ . ', method: ' . __FUNCTION__,
            'smsAuthorize',
            json_encode($this->request->all())
        );

        // 📌 VALIDATION
        $validator = Validator::make($this->request->all(), [
            'pin' => 'required',
        ]);

        if ($validator->fails()) {

            $this->errorCode = 400;

            $this->errorMessage = $validator->errors()->has('pin')
                ? 'Missing required parameter: pin.'
                : $validator->errors()->first();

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
