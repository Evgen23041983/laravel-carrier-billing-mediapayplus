<?php

namespace App\Repositories\Interfaces;

/**
 * Чёрный список MSISDN — номера, заблокированные для подписки/чарджа
 * (например, после жалоб или фрода). Проверяется в PinSubscribeService::addNumber
 * до определения оператора через TMT.
 */
interface BlackListRepositoryInterface
{
    public function addBlackList($number): void;

    /**
     * $typeSub различает тип операции (например, 'subscription') — блокировка
     * может быть специфична для конкретного флоу, а не глобальной для номера.
     */
    public function blockNumber($number, $blocked, $typeSub);

    /**
     * Возвращает 0, если номер заблокирован (см. проверку `=== 0` в
     * PinSubscribeService::addNumber) — не булево значение, а именно такой код.
     */
    public function getBlockNumber($number, $typeSub);
}
