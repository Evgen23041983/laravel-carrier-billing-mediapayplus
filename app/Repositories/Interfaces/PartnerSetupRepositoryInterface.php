<?php

namespace App\Repositories\Interfaces;

/** Настройки партнёра/пикселя по ключевому слову — используется для атрибуции постбэков. */
interface PartnerSetupRepositoryInterface
{
    /**
     * @param $keyword
     * @return mixed
     */
    public function  selectKeywordsDataPub($keyword): mixed;

    /**
     * @param $keyword
     * @return mixed
     */
    public function  selectKeywordsDataPartner($keyword): mixed;

    /**
     * @param $serviceId
     * @return mixed
     */
    public function  selectBusinessNumber($serviceId): mixed;

}
