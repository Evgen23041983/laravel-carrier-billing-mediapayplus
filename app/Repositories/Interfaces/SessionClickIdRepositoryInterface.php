<?php

namespace App\Repositories\Interfaces;

/**
 * Сессии, создаваемые на входе в PinSubscribeService::addNumber — по ним позже
 * MO-коллбэк находит оператора/сервис по msisdn. Пишется всегда, даже при
 * отказе (блокировка, неизвестный сервис) — для статистики/саппорта.
 */
interface SessionClickIdRepositoryInterface
{
    /**
     * $operator — TMT-код nwc (не operators.code, см. заметку в
     * OperatorRepositoryInterface); $status — код исхода верхнего уровня ответа ЛП.
     * @param $sessionId
     * @param $description
     * @param $click_id
     * @param $click_ids_log_id
     * @param $msisdn
     * @param $user_ip
     * @param $operator
     * @param $status
     * @param $service
     * @return int
     */
    public function createSessionClickId($sessionId, $description, $click_id, $click_ids_log_id, $msisdn, $user_ip, $operator, $status, $service): int;

    /**
     * @param $msisdn
     * @return mixed
     */
    public function getSessionIdByMsisdn($msisdn): mixed;

}
