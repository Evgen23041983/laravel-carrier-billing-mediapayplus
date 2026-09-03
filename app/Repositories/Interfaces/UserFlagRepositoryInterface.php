<?php

namespace App\Repositories\Interfaces;

/** Уникальный флаг/токен на подписку (антифрод/дедупликация показов на ЛП). */
interface UserFlagRepositoryInterface
{
    /**
     * @param $userFlag
     * @return int
     */
    public function addAndGetUserFlag($userFlag): int;

    public function getUserFlagData($uniqueId);

    public function updateUserFlag($userFlagId):void;

    public function getUserFlagIdSub($msisdn, $shortServiceName);

    /** $activeFlag — булев переключатель активности флага (не число/id). */
    public function updateUserFlagNoActive($userFlagId, $activeFlag);

}
