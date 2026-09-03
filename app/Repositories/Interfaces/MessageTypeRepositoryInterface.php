<?php

namespace App\Repositories\Interfaces;

/** Справочник message_types: welcome/content/info/goodbye (реальные значения в БД). */
interface MessageTypeRepositoryInterface
{
    /**
     * @param string $type
     * @return int|null
     */
    public function getMessageTypeId(string $type): ?int;
}
