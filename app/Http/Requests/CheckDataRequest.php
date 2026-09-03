<?php

namespace App\Http\Requests;

use App\Traits\LogsTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Валидаторы для CheckDataController (доступ к контенту, чёрный список, флаги).
class CheckDataRequest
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
    // Осторожно с названием: несмотря на "Msisdn" в имени, требует поле 'number',
    // а не 'msisdn' (см. validateNumberGet ниже — там наоборот). Реально используется
    // контроллером (в отличие от validateNumberGet).
    public function validateMsisdnGet(): bool
    {
        $this->saveLog('input', 'user_flag', $this->request->input());
        $validator = Validator::make($this->request->all(), [
            'number' => 'required|string',
        ]);

        if ($validator->fails()) {
            $this->saveLog('error validate', 'user_flag', $validator->errors()->toJson());
            return false;
        } else {
            return true;
        }
    }

    // Используется StatasticController::checkApiNumber (роут /checkNumber).
    public function validateNumberGet(): bool
    {
        $this->saveLog('input', 'user_flag', $this->request->input());
        $validator = Validator::make($this->request->all(), [
            // Тот же формат, что и на входе в флоу подписки (см. AddNumber.php).
            'msisdn'         => ['required_without:binom_click_id', 'nullable', 'regex:/^\d{8,15}$/'],
            'binom_click_id' => ['required_without:msisdn', 'nullable', 'string'],
        ]);

        if ($validator->fails()) {
            $this->saveLog('error validate', 'user_flag', $validator->errors()->toJson());
            return false;
        } else {
            return true;
        }
    }

    /**
     * @return bool
     */
    public function validateUniqueIdGet(): bool
    {
        $this->saveLog('input', 'user_flag', $this->request->input());
        $validator = Validator::make($this->request->all(), [
//            'uniqueid' => 'required|string',
        ]);

        if ($validator->fails()) {
            $this->saveLog('error validate', 'user_flag', $validator->errors()->toJson());
            return false;
        } else {
            return true;
        }
    }

    public function validateUpdateClickButtonRequest(): bool
    {
        $this->saveLog('input', 'user_flag', $this->request->input());
        $validator = Validator::make($this->request->all(), [
            'clickId' => 'string',
            'partnerClickId' => 'string'
        ]);

        if ($validator->fails()) {
            $this->saveLog('error validate', 'user_flag', $validator->errors()->toJson());
            return false;
        } else {
            return true;
        }
    }
}
