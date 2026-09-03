<?php

namespace App\Repositories\Interfaces;

/**
 * Ежедневные ребиллы (таблица `rebills`) — параллельная `delivery_message_smses_sbs`
 * структура специально для повторных списаний после первой подписки. Здесь же
 * действует та же логика дедупликации по messageId и каскада фолбэков, что и
 * для первичного чарджа (см. SubscribeService::smsDeliveryAction).
 */
interface RebillRepositoryInterface
{
    /**
     * @param $data
     * @return array
     */
    public function getRebilAdmin($data): array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function getRebillDate($dateStart, $dateEnd): array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function getRebillDateService($dateStart, $dateEnd): array;

    /**
     * Sum of confirmed (id_message_status = 4, DELIVERED) rebill charges for this
     * session within [monthStart, monthEnd), used to enforce the monthly billing cap.
     * @param string $sessionId
     * @param string $monthStart
     * @param string $monthEnd
     * @return float
     */
    public function getMonthlyChargedTotal(string $sessionId, string $monthStart, string $monthEnd): float;
}
