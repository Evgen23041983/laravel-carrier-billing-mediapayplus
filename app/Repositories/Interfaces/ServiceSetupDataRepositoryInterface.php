<?php

namespace App\Repositories\Interfaces;

/** Доп. настройки сервиса по паре businessNumber+keyword. */
interface ServiceSetupDataRepositoryInterface
{
    /**
     * @param $businessNumber
     * @param $keyword
     * @return mixed
     */
    public function getServiceSetupData($businessNumber, $keyword): mixed;
}
