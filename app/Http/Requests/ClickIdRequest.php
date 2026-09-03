<?php

namespace App\Http\Requests;

use App\Traits\LogsTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ClickIdRequest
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
    // Все правила валидации ниже закомментированы — метод сейчас пропускает
    // любой вход без проверок (validator всегда проходит на пустом наборе правил).
    public function validateClickIDGet(): bool
    {
        $this->saveLog('input', 'insertClickID', $this->request->input());
        $validator = Validator::make($this->request->all(), [
//            'core_click_id' => 'required|string',
//            'binom_click_id' => 'required|string',
//            'aff_click_id' => 'required|string',
//            'affiliate_id' => 'required|string',
//            'pid' => 'required|string',
//            'company_id' => 'required|string',
//            'sub1' => 'string',
//            'sub2' => 'string',
//            'sub3' => 'string',
//            'sub4' => 'string',
//            'sub5' => 'string',
        ]);

        if ($validator->fails()) {
            $this->saveLog('error validate', 'insertClickID', $validator->errors()->toJson());
            return false;
        } else {
            return true;
        }
    }

    /**
     * @return bool
     */
    // Аналогично — все правила закомментированы, валидация сейчас пропускает всё.
    public function validateClickIDApiGet(): bool
    {
        $this->saveLog('input', 'insertClickIdAPI', $this->request->input());
        $validator = Validator::make($this->request->all(), [
//            'partnerId' => 'required|string',
//            'affiliateId' => 'required|string',
//            'platformLpId' => 'required|string',
//            'coreClickId' => 'required|string',
//            'affiliateClickId' => 'required|string',
//            'sub2' => 'string',
//            'sub3' => 'string',
//            'serviceName' => 'string',
//            'subscriptionType' => 'string',
//            'binomClickId' => 'string',
        ]);

        if ($validator->fails()) {
            $this->saveLog('error validate', 'insertClickIdAPI', $validator->errors()->toJson());
            return false;
        } else {
            return true;
        }
    }
}
