<?php

namespace App\Http\Requests;

use App\Traits\LogsTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

// Не используется нигде в проекте (проверено grep'ом) — набор полей
// (countryId/operatorId/notificationType и т.п.) похож на старый IDEX-флоу,
// не на текущие MediaPayPlus MO-поля (msisdn/mnc/message/sessionId).
class NotificationRequest extends FormRequest
{
    use LogsTrait;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'msisdn'           => 'required|string',
            'countryId'        => 'required',
            'operatorId'       => 'required|integer',
            'serviceId'        => 'required',
            'notificationType' => 'required|integer',
            'chargeStatus'     => 'nullable',
            'chargeAmount'     => 'nullable',
            'transId'          => 'nullable|string',
            'billingType'      => 'nullable|string',
            'reason'           => 'nullable|string',
            'aggServiceId'     => 'nullable',
            'shortCode'        => 'nullable|string',
            'keyword'          => 'nullable|string',
        ];
    }

    protected function passedValidation(): void
    {
        $this->saveLog('input', 'notification', $this->all());
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->saveLog('error validate notification', 'notification', $validator->errors()->toJson());
        throw new HttpResponseException(response('OK', 200));
    }
}
