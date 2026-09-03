<?php

namespace App\Repositories\Interfaces;

/**
 * Центральный репозиторий факта подписки/начисления. Методы с суффиксом `Sbs`
 * работают с актуальной таблицей `delivery_charge_smses_sbs` (текущий
 * MediaPayPlus-флоу); методы с суффиксом `Ot`/без суффикса — параллельная схема
 * (другой шаблон гео/агрегатора в этой же кодовой базе) — перед использованием
 * уточняй, какая таблица реально живая для нужного флоу.
 */
interface DeliveryChargeSMSRepositoryInterface
{

    /**
     * @param $serviceId
     * @param $commandId
     * @param $messageId
     * @param $sessionId
     * @param $msisdn
     * @param $content
     * @param $operatorId
     * @param $operatorTypeId,
     * @param $userFlagId
     * @param $time
     */
    public function createDeliveryChargeSmsOt($serviceId, $commandId, $messageId, $sessionId, $msisdn, $content,  $operatorId, $userFlagId, $time);

    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdmin($msIsDn): array;
    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminClickId($msIsDn): array;
    /**
     * @param $binomId
     * @return array
     */
    public function getForAdminClickIdBinomId($binomId): array;
    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminOt($msIsDn): array;
    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminClickIdOt($msIsDn): array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSV($dateStart, $dateEnd): array;
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCsvOt($dateStart, $dateEnd): array;
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCsvOtOld($dateStart, $dateEnd): array;
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSVClickIdNullOt($dateStart, $dateEnd) : array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSVClickIdNull($dateStart, $dateEnd): array;
    /**
     * Помечает опт-аут (STOP) по ключевому слову — вызывается из ReportService.
     * @param $sessionId
     * @return int
     */
    public function updateIsUnsubscribed($sessionId);

    /**
     * @param $number
     * @param $businessNumber
     * @param $keyword
     * @return mixed
     */
    public function checkSubscriptionNumber($number, $businessNumber, $keyword): mixed;
    /**
     * @param $sessionId
     * @param $clickIdId
     * @return int
     */
    public function updateIdClickId($sessionId, $idClickId): int;

    /**
     * @param $sessionId
     * @return mixed
     */
    public function getClickIdData($sessionId): mixed;

    /**
     * @param $messageId
     * @return array|null
     */
    public function getSbsRecordByMessageId($messageId): ?array;

    /**
     * Создаёт строку факта подписки (delivery_charge_smses_sbs) — на неё дальше
     * ссылаются delivery_message_smses_sbs (статусы попыток чарджа) и click_ids.
     * @param $serviceId
     * @param $comandId
     * @param $message_id
     * @param $sessionId
     * @param $msisdn
     * @param $content
     * @param $contentStop
     * @param $operatorCodeId
     * @param $userFlagId
     * @param $event_date
     * @return int
     */
    public function createDeliveryChargeSms($serviceId, $comandId, $message_id, $sessionId, $msisdn, $content, $contentStop, $operatorCodeId, $userFlagId, $event_date): int;

    /**
     * @param $msisdn
     * @return mixed
     */
    public function checkMsisdnSub(string $msisdn): mixed;

    /**
     * Есть ли уже активная (недавняя) подписка на этот номер+сервис — используется
     * в PinSubscribeService, чтобы не создавать дублирующую подписку.
     * @param $msisdn
     * @param $service
     * @return mixed
     */
    public function checkMsisdnSubscribe(string $msisdn, string $service): mixed;
}
