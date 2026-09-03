<?php

namespace App\Repositories\Interfaces;

/** Параллельная (Ot) схема логирования отправленных MT — см. заметку в DeliveryChargeSMSRepositoryInterface. */
interface DeliverySMSRepositoryInterface
{
    /**
     * @param $command
     * @param $messageId
     * @param $msisdn
     * @param $businessNumber
     * @param $keyword
     * @param $content
     * @param $operatorCode
     * @param $sessionId
     * @param $time
     */
    public function addDeliverySMSOt($command, $messageId, $msisdn, $businessNumber, $keyword, $content, $operatorCode, $sessionId, $time);
}
