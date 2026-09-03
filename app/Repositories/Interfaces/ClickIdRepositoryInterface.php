<?php

namespace App\Repositories\Interfaces;

/**
 * Трекинг кликов от партнёров/лендингов и их привязка к подписке — на основе
 * этих данных считается атрибуция (partner_id/pub_id/company_id) и шлются
 * партнёрские постбэки при успешном опт-ине.
 */
interface ClickIdRepositoryInterface
{
    /**
     * Пишет "сырой" лог клика (до того, как он привязан к реальной подписке) —
     * промежуточная запись, из которой позже createClickId() создаст полноценную.
     * @param $core_click_id
     * @param $binom_click_id
     * @param $aff_click_id
     * @param $affiliate_id
     * @param $pid
     * @param $source_id
     * @param $company_id
     * @param $sub1
     * @param $sub2
     * @param $sub3
     * @param $sub4
     * @param $sub5
     * @param null $os
     * @param null $idUserAgent
     * @return mixed
     */
    public function createClickIdLog($core_click_id, $binom_click_id, $aff_click_id, $affiliate_id, $pid, $source_id, $company_id, $sub1, $sub2, $sub3, $sub4, $sub5, $os = null, $idUserAgent=null): mixed;

    public function getClickIdLog($coreClickId);

    /**
     * Обновляет тариф клика и, при необходимости, отключает постбэк партнёру
     * ($disablePostback) — используется при шейвинге/фрод-фильтрации.
     * @param $rate
     * @param $lidId
     * @param $disablePostback
     * @return int
     */
    public function updateClickIdsRate($rate, $lidId, $disablePostback): int;

    /**
     * @param $coreClickId
     * @return mixed
     */
    public function getClickIdFromLog($coreClickId): mixed;

    /**
     * @param $coreClickId
     * @return mixed
     */
    public function getClickData($coreClickId): mixed;

    /**
     * "Фейковый" клик — синтетическая запись для случаев, когда реального клика
     * по этому pubId/сервису не было (например, прямой трафик без трекинга),
     * но атрибуцию всё равно нужно на что-то завести.
     * @param $pubId
     * @return array|null
     */
    public function getFakeClickId($pubId, $serviceName): ?array;

    /**
     * @param $pubId
     * @return array|null
     */
    public function getFakeClickIdPartner($pubId): ?array;

    /**
     * Копирует клики старше $countDays во временную таблицу перед последующим
     * удалением через deleteClickLog() — двухфазная очистка старых логов.
     * @param $countDays
     * @return void
     */
    public function insertClickLogTemp($countDays): void;

    /**
     * @param $countDays
     * @return void
     */
    public function deleteClickLog($countDays): void;

    public function updateClickButton($clickid):void;

    public function updateClickButtonApi($clickid):void;

    /** Проверяет, отправлялся ли уже постбэк по этому клику (защита от дублей). */
    public function checkPostBackByClickId($coreClickId):string;

    public function loadResClickIdLog($dateStart, $dateEnd);

    public function updateOsClickId($clickIdId, $os): int;

    /**
     * Защита от повторного зачёта одной и той же конверсии под разными click id —
     * true, если такая связка (core/binom/partner click id) уже встречалась.
     * @param string $coreClickId
     * @param string $binomClickId
     * @param string $partnerClickId
     * @return bool
     */
    public function getDoubleConversion(string $coreClickId, string $binomClickId, string $partnerClickId): bool;

    /**
     * Создаёт финальную запись click_ids для успешно привязанного клика — именно
     * на неё ссылается delivery_charge_smses_sbs.id_click_id.
     * @param $core_click_id
     * @param $binom_click_id
     * @param $partner_click_id
     * @param $partner_id
     * @param $pub_id
     * @param $source_id
     * @param $company_id
     * @param $come_in_time
     * @param $registerTime
     * @param $sub1
     * @param $sub2
     * @param $sub3
     * @param $sub4
     * @param $sub5
     * @param $sub6
     * @param $isApi
     * @param string $os
     * @param null $idUserAgent
     * @return int
     */
    public function createClickId($core_click_id, $binom_click_id, $partner_click_id, $partner_id, $pub_id, $source_id, $company_id, $come_in_time, $registerTime, $sub1, $sub2, $sub3, $sub4, $sub5, $sub6, $isApi, string $os, $idUserAgent = null): int;

}
