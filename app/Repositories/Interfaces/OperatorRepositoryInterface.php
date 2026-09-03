<?php

namespace App\Repositories\Interfaces;

/**
 * Справочник операторов (Cosmote/Vodafone/Wind). ВАЖНО: operators.code — это
 * НЕ то же самое, что TMT-код nwc из session_click_ids (подтверждено на живых
 * данных: WIND в БД имеет code="20209", а TMT отдаёт nwc="20210") — не сопоставляй
 * их напрямую, используй delivery_charge_smses_sbs.id_operator_code как надёжный
 * источник id оператора для уже созданной подписки.
 */
interface OperatorRepositoryInterface
{
    public function  selectOperatorsData(): ?array;

    public function getOperatorTypeId($sessionId);
}
