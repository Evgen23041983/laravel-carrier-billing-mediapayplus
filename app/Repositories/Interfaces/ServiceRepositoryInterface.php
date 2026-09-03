<?php

namespace App\Repositories\Interfaces;

/**
 * Справочник сервисов (тариф/шорткод/ключевое слово/текст SMS по типам). На один
 * шорткод+тариф в services 3 строки (по числу поддерживаемых операторов), а не
 * одна — учитывай это при выборке.
 */
interface ServiceRepositoryInterface
{
    /**
     * Основной способ резолва сервиса в PinSubscribeService::addNumber — по имени
     * лендинга (lp_name).
     * @param $name
     * @return mixed
     */
    public function  getServiceDataByNameLP($name): mixed;

    /**
     * @param $serviceCode
     * @return mixed
     */
    public function  getServiceDataByServiceCode($serviceCode): mixed;

    /**
     * @param $keyword
     * @param $businessNumber
     * @param $type
     * @return mixed
     */
    public function selectServiceData($keyword, $businessNumber, $type): mixed;

    /**
     * @param $keyword
     * @return string|null
     */
    public function getServiceByKeyword($keyword) : string|null;

    /**
     * @param $keyword
     * @return string|null
     */
    public function getServiceLpNameByKeyword($keyword) : string|null;

    /**
     * @param $keyword
     * @return mixed
     */
    public function getDaysAccessService($keyword): mixed;

    /**
     * @param $number
     * @return mixed
     */
    public function getDaysAccessByMsisdn($number): mixed;

    public function getKeywordBusinessNumberByServiceName($name): mixed;

    /**
     * Текст SMS по типу (welcome/content/info/goodbye) — содержит плейсхолдеры
     * {service name}/{keyword}/{portal url}, которые обязательно нужно прогонять
     * через substitutePlaceholders() перед отправкой (см. MessagePlaceholdersTrait).
     * @param $serviceId
     * @param string $type
     * @return mixed
     */
    public function getMessageByType($serviceId, string $type): mixed;
}
