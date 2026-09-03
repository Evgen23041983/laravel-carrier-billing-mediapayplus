<?php

namespace App\Repositories\Interfaces;

/**
 * Статусы отдельных попыток отправки MT (delivery_message_smses_sbs) — одна
 * подписка (delivery_charge_smses_sbs) может иметь несколько строк здесь:
 * основная попытка + цепочка фолбэков. По этой таблице SubscribeService
 * дедуплицирует DN-коллбэки и считает сумму, набранную за сегодняшний цикл.
 */
interface DeliveryMessageSMSRepositoryInterface
{
    /**
     * @param $messageId
     * @param $sessionId
     * @param $messageStatusId
     * @param $messageTypesId
     * @param $time
     * @return bool
     */
    public function createDeliveryMessageSMS($messageId, $sessionId, $messageStatusId, $messageTypesId, $time): bool;

    /**
     * @param $sessionId
     * @param $messageId
     * @return mixed
     */
    public function getDeliveryMessageSMS($sessionId, $messageId): mixed;

    /**
     * @param $messageStatus
     * @return mixed
     */
    public function getMessageStatusId($messageStatus): mixed;

    /**
     * @param $deliveryMessageSMSId
     * @param $messageStatusesId
     * @return int
     */
    public function updateDeliveryMessageSMS($deliveryMessageSMSId, $messageStatusesId): int;

    /**
     * @param $sessionId
     * @param $idMessageStatus
     * @return mixed
     */
    public function getSessionCancelled($sessionId, $idMessageStatus): mixed;

    public function getOperatorTypeId(mixed $sessionId);

    /**
     * Записывает попытку чарджа: $amount — тариф именно этой попытки (2.29 для
     * основной, 0.57 для фолбэка) — по нему SubscribeService определяет, основная
     * это попытка или фолбэк, не угадывая по порядку/количеству прошлых попыток.
     * @param $messageId
     * @param $sessionId
     * @param $messageStatusId
     * @param $messageTypesId
     * @param $time
     * @param $amount
     * @param $welcome_charge
     * @return bool
     */
    public function createDeliveryMessageSMSSub($messageId, $sessionId, $messageStatusId, $messageTypesId, $time, $amount, $welcome_charge): bool;

    /**
     * @param $deliveryMessageSMSId
     * @param $messageStatusesId
     * @return int
     */
    public function updateDeliveryMessageSmsSbs($deliveryMessageSMSId, $messageStatusesId): int;

    /**
     * Вся история попыток чарджа по сессии — используется для дедупликации DN
     * по messageId и для расчёта суммы, набранной цепочкой фолбэков за сегодня.
     * @param $messageId
     * @return mixed
     */
    public function getMessageId($sessionId): mixed;

    /**
     * Sum of confirmed (id_message_status = 4, DELIVERED) charges for this session
     * within [monthStart, monthEnd), used to enforce the monthly billing cap.
     * @param string $sessionId
     * @param string $monthStart
     * @param string $monthEnd
     * @return float
     */
    public function getMonthlyChargedTotal(string $sessionId, string $monthStart, string $monthEnd): float;
}
