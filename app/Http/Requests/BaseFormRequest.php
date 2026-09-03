<?php

namespace App\Http\Requests;

use App\Traits\LogsTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Базовый класс для настоящих Laravel FormRequest (с authorize()/rules() и
// авто-логированием прошедшей/неудачной валидации). На деле в проекте не
// используется ни одним наследником — большинство *Request-классов в этой
// папке НЕ FormRequest, а самостоятельные классы с ручным validateGet(),
// создаваемые вручную в контроллере (new XxxRequest($request)), см. AddNumber.php.
abstract class BaseFormRequest extends FormRequest
{
    use LogsTrait;

    protected string $logChannel = 'smsAuthorize';
    protected string $logPrefix  = '';

    public function authorize(): bool
    {
        return true;
    }

    protected function passedValidation(): void
    {
        $this->saveLog($this->logPrefix . __CLASS__, $this->logChannel, $this->all());
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->saveLog('error validate ' . __CLASS__, $this->logChannel, $validator->errors()->toJson());
        parent::failedValidation($validator);
    }
}
