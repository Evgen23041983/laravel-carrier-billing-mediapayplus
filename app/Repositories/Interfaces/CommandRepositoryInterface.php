<?php

namespace App\Repositories\Interfaces;

/**
 * Справочник команд агрегаторского протокола (например, 'getSubscription',
 * 'deliverSessionState') — привязывается к строкам delivery_charge_smses как FK.
 */
interface CommandRepositoryInterface
{
    /**
     * @param string $command
     * @return int|null id команды или null, если такой команды нет в справочнике
     */
    public function getCommandId(string $command): ?int;
}
