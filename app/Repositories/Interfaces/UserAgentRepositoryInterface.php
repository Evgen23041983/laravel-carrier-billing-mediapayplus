<?php

namespace App\Repositories\Interfaces;

/** Разобранные (парсер ParseUserAgentTrait) User-Agent устройств кликов. */
interface UserAgentRepositoryInterface
{
    public function addUserAgent(array $userAgent): int;
}
