<?php

namespace App\Repositories;

use App\Repositories\Interfaces\OperatorRepositoryInterface;
use Illuminate\Support\Facades\DB;

class OperatorRepository implements OperatorRepositoryInterface
{
    /**
     * @param $code
     * @return array|null
     */
    public function getOperatorData($code): ?array
    {
        return DB::table('operators')
            ->where('code', '=', $code)
            ->select(DB::raw('
            operators.id as operatorId,
            operators.id_operators_type as operatorTypeId,
            operators.price as price,
            operators.name as operatorName
            '))
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    /**
     * @return array|null
     */
    public function  selectOperatorsData(): ?array
    {
        return DB::table('operators')
            ->select(DB::raw('
            operators.name as name,
            operators.code as code,
            operators_type.operator_type as type'))
            ->join('operators_type', 'operators.id_operators_type', '=', 'operators_type.id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Похоже на баг: фильтр идёт по delivery_message_smses_ot.session_id, но эта таблица
    // не заджойнена (заджойнена только delivery_charge_smses_ot) — не трогаю, не моя задача.
    public function getOperatorTypeId(mixed $sessionId)
    {
        return DB::table('operators')
            ->join('delivery_charge_smses_ot', 'operators.id', '=', 'delivery_charge_smses_ot.id_operator_code')
            ->join('operators_type', 'operators.id_operators_type', '=', 'operators_type.id')
            ->where('delivery_message_smses_ot.session_id', '=', $sessionId)
            ->value('operators_type.operator_type');
    }

    // Резолв по operators.code — ОСТОРОЖНО: TMT-код (nwc, session_click_ids.operator)
    // не совпадает надёжно с этим полем (см. non-negotiable в skill
    // mediapayplus-billing-flow — DB хранит WIND как "20209", TMT отдаёт "20210").
    public function getOperatorIdByCode($code)
    {
        return DB::table('operators')
            ->where('code', '=', $code)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    // Резолв по operators.id — правильный источник для DN/фолбэк-флоу, см.
    // DeliveryChargeSMSRepository::getSUbBySession()->id_operator_code.
    public function getOperatorIdById($id)
    {
        return DB::table('operators')
            ->where('id', '=', $id)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }



}
