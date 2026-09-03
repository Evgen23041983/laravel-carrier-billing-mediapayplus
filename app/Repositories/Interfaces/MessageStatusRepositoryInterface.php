<?php

namespace App\Repositories\Interfaces;

/** Справочник message_statuses (0=ERROR..5=UNDELIVERED, см. docs/mediapayplus-api.md). */
interface MessageStatusRepositoryInterface
{
    /**
     * @param $status
     * @return int
     */
    public function getMesaageStatus($status): int;
}
