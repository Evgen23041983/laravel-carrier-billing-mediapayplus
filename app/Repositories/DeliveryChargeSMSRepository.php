<?php

namespace App\Repositories;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Карта файла (2700+ строк, много почти одинаковых отчётных запросов):
 *
 * - Таблицы с суффиксом `_sbs` — основной, актуальный флоу подписки/биллинга
 *   (MediaPayPlus). `delivery_charge_smses_sbs` — факт подписки/сессии,
 *   `delivery_message_smses_sbs` — статусы отправленных MT.
 * - Таблицы с суффиксом `_ot` (one-time) — второй, отдельный флоу разовых
 *   покупок, свои `click_ids_ot`/`delivery_message_smses_ot` и т.д.
 * - `id_click_id = 1` в `delivery_charge_smses_sbs`/`_ot` — это НЕ null/отсутствие
 *   FK, а специальный sentinel-ряд в `click_ids`, означающий "трафик без
 *   привязки к реальному клику" (например, прямой заход). Отсюда условия вида
 *   `where('id_click_id', '!=', 1)` (только реальные клики) и `'=', 1`
 *   (специально не привязанные).
 * - Методы с суффиксом `Old`/`OldUnsub`, а также обращающиеся к
 *   `DB::connection('old_db')` или таблицам `nth_cz.*`/camelCase-именами
 *   (`deliveryChargeSMS`, `clickids`, `unsibscribeDeliverySMS` и т.п.) —
 *   мёртвый код от предыдущей (до-MediaPayPlus) NTH/mobile-gw интеграции.
 *   Не вызываются ни одним активным эндпоинтом (проверено ранее в сессии),
 *   оставлены нетронутыми по решению не трогать мёртвый код в этом файле.
 * - `extracted()`/`extractedSub()`/`extractedOld()` — почти байт-в-байт
 *   одинаковые приватные хелперы фильтрации (partner/pub/company/operator +
 *   group by) для разных наборов таблиц/коннекшенов; сознательно не
 *   объединены здесь.
 */
class DeliveryChargeSMSRepository implements DeliveryChargeSMSRepositoryInterface
{
    /**
     * @param $serviceId
     * @param $comandId
     * @param $message_id
     * @param $sessionId
     * @param $msisdn
     * @param $alias
     * @param $content
     * @param $contentStop
     * @param $operatorCodeId
     * @param $userFlagId
     * @param $event_date
     * @return int
     */
    public function createDeliveryChargeSms($serviceId, $comandId, $message_id, $sessionId, $msisdn, $content, $contentStop, $operatorCodeId, $userFlagId, $event_date): int
    {
        return
        DB::table('delivery_charge_smses_sbs')->insertGetId([
            'id_service' => $serviceId,
            'id_command' => $comandId,
            'message_id' => $message_id,
            'session_id' => $sessionId,
            'msisdn' => $msisdn,
            'content' => $content,
            'content_stop' => $contentStop,
            'id_operator_code' => $operatorCodeId,
            'id_user_flag' => $userFlagId,
            'subscription_time' => $event_date,
            'last_send_sms_time' => $event_date,

        ]);
    }

    public function createTrialDeliveryChargeSms($serviceId, $comandId, $sessionId, $msisdn, $operatorCodeId): int
    {
        return DB::table('trial_delivery_charge_SMSes')->insertGetId([
            'id_service' => $serviceId,
            'id_command' => $comandId,
            'session_id' => $sessionId,
            'msisdn' => $msisdn,
            'id_operator_code' => $operatorCodeId,
            'subscription_time' => date("Y-m-d H:i:s"),
            'last_send_sms_time' => date("Y-m-d H:i:s"),
            'is_unsubscribed' => 0
        ]);
    }

    public function createDeliveryChargeSmsOt($serviceId, $commandId, $messageId, $sessionId, $msisdn, $content, $operatorId, $userFlagId, $time)
    {
        DB::table('delivery_charge_smses_ot')->insert([
            'id_service' => $serviceId,
            'id_command' => $commandId,
            'message_id' => $messageId,
            'session_id' => $sessionId,
            'msisdn' => $msisdn,
            'content' => $content,
            'id_operator_code' => $operatorId,
            'id_user_flag' => $userFlagId,
            'id_click_id' => '1',
            'subscription_time' => $time,
            'last_send_sms_time' => $time,
        ]);
    }

    // === getForAdmin* — история подписок по одному msisdn/click_id для админки/саппорта ===
    // (не путать с loadAllSmsSubscribeAdmin* ниже — та группа считает агрегаты по датам).

    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdmin($msIsDn): array
    {

        return DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
            services.short_name as serviceName,
            services.short_name as service_short_name,
            delivery_charge_smses_sbs.subscription_time as subscriptionDay,
            delivery_charge_smses_sbs.unsubscription_time as unsubscribeDay,
            CASE WHEN delivery_message_smses_sbs.id_message_status = 1 THEN 4 ELSE 0 END as messageStatus_id,
            delivery_charge_smses_sbs.session_id,
            null as affiliate_id,
            null as flow,
            null as affRealClickId,
            null as is_api,
            null as company_id,
            null as rotator,
            null as os,
            null as binom_click_id,
            1 as is_content_allowed,
            operators.name as operator,
            operators.code as operatorCode,
            "subscription" as type_sub,
            "MT" as charge_type,
            1 as is_user_active'
            ))
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->join('message_types', 'delivery_message_smses_sbs.id_message_type', '=', 'message_types.id')
            ->join('message_statuses', 'delivery_message_smses_sbs.id_message_status', '=', 'message_statuses.id')
            ->where('delivery_charge_smses_sbs.msisdn', '=', $msIsDn)
            ->where('delivery_charge_smses_sbs.id_click_id', '=', 1)
            ->where('message_types.id', '=', 2)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminOt($msIsDn): array
    {
        return  DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
                services.name,
                delivery_charge_smses_ot.subscription_time as subscriptionDay,
                delivery_charge_smses_ot.unsubscription_time as unsubscribeDay,
                CASE WHEN delivery_message_smses_ot.id_message_status = 4 THEN 1 ELSE 0 END as statusId,
                delivery_charge_smses_ot.session_id,
                null as affiliate_id,
                null as flow,
                null as affRealClickId,
                operators.name as operator'
            ))
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->join('delivery_message_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->where('delivery_charge_smses_ot.msisdn', '=', $msIsDn)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminClickId($msIsDn): array
    {
        return DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
            services.name,
            services.short_name as serviceName,
            services.short_name as service_short_name,
            delivery_charge_smses_sbs.subscription_time as subscriptionDay,
            delivery_charge_smses_sbs.unsubscription_time as unsubscribeDay,
            CASE WHEN delivery_message_smses_sbs.id_message_status = 4 THEN 4 ELSE 0 END as messageStatus_id,
            delivery_charge_smses_sbs.session_id,
            click_ids.partner_id as affiliate_id,
            click_ids.pub_id as aff_pid,
            click_ids.partner_click_id as aff_click_id,
            click_ids.binom_click_id,
            click_ids.is_api,
            click_ids.company_id,
            click_ids.sub_2 as rotator,
            click_ids.os,
            user_flags.is_active as is_content_allowed,
            operators.name as operator,
            operators.code as operatorCode,
            "subscription" as type_sub,
            "MT" as charge_type,
            COALESCE(blacklisted_numbers.is_blocked, 1) as is_user_active'
            ))
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->leftJoin('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->join('message_types', 'delivery_message_smses_sbs.id_message_type', '=', 'message_types.id')
            ->join('message_statuses', 'delivery_message_smses_sbs.id_message_status', '=', 'message_statuses.id')
            ->join('user_flags', 'delivery_charge_smses_sbs.id_user_flag', '=','user_flags.id')
            ->leftJoin('blacklisted_numbers', 'delivery_charge_smses_sbs.msisdn', '=', 'blacklisted_numbers.msisdn')
            ->where('delivery_charge_smses_sbs.msisdn', '=', $msIsDn)
            ->where('delivery_charge_smses_sbs.id_click_id', '!=', 1)
            ->where('message_types.id', '=', 2)
            ->where('message_statuses.status', '!=', 1)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function getForAdminClickIdBinomId($binomId): array
    {
        return DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
            services.name,
            services.short_name as serviceName,
            delivery_charge_smses_sbs.subscription_time as subscriptionDay,
            delivery_charge_smses_sbs.unsubscription_time as unsubscribeDay,
            CASE WHEN delivery_message_smses_sbs.id_message_status = 1 THEN 4 ELSE 0 END as messageStatus_id,
            delivery_charge_smses_sbs.session_id,
            delivery_charge_smses_sbs.msisdn,
            click_ids.partner_id as affiliate_id,
            click_ids.pub_id as aff_pid,
            click_ids.partner_click_id as aff_click_id,
            click_ids.binom_click_id,
            click_ids.is_api,
            click_ids.company_id,
            click_ids.sub_2 as rotator,
            click_ids.os,
            user_flags.is_active as is_content_allowed,
            operators.name as operator,
            operators.code as operatorCode,
            "subscription" as type_sub,
            "MT" as charge_type,
            COALESCE(blacklisted_numbers.is_blocked, 1) as is_user_active'
            ))
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->leftJoin('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->join('message_types', 'delivery_message_smses_sbs.id_message_type', '=', 'message_types.id')
            ->join('message_statuses', 'delivery_message_smses_sbs.id_message_status', '=', 'message_statuses.id')
            ->join('user_flags', 'delivery_charge_smses_sbs.id_user_flag', '=','user_flags.id')
            ->leftJoin('blacklisted_numbers', 'delivery_charge_smses_sbs.msisdn', '=', 'blacklisted_numbers.msisdn')
            ->where('click_ids.binom_click_id', '=', $binomId)
            ->where('delivery_charge_smses_sbs.id_click_id', '!=', 1)
            ->where('message_types.id', '=', 2)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminClickIdOt($msIsDn): array
    {
        return DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            services.name,
            delivery_charge_smses_ot.subscription_time as subscriptionDay,
            delivery_charge_smses_ot.unsubscription_time as unsubscribeDay,
            CASE WHEN delivery_message_smses_ot.id_message_status = 4 THEN 1 ELSE 0 END as statusId,
            delivery_charge_smses_ot.session_id,
            click_ids_ot.partner_id as affiliate_id,
            click_ids_ot.pub_id as aff_pid,
            click_ids_ot.partner_click_id as aff_click_id,
            click_ids_ot.binom_click_id,
            operators.name as operator'
            ))
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('click_ids_ot', 'delivery_charge_smses_ot.id_click_id', '=', 'click_ids_ot.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->join('delivery_message_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->where('delivery_charge_smses_ot.msisdn', '=', $msIsDn)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // === loadAllSmsSubscribeCSV*/loadAllSubscribeSmsSubscribeCSV* — построчный CSV-экспорт
    // для админки (сырые строки подписок, без агрегации по датам).

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSV($dateStart, $dateEnd): array
    {
        return DB::table('delivery_charge_SMSes_sub')
            ->select(DB::raw('
            "sb" as subscriptionType,
            CASE
            WHEN delivery_message_SMSes.id_message_status = 4 THEN 1
            ELSE 0 END as statusId,
            delivery_charge_SMSes_sub.msisdn,
            operators.code as operatorCode,
            delivery_charge_SMSes_sub.subscription_time as subscriptionDay,
            delivery_charge_SMSes_sub.id as uniqueId,
            delivery_charge_SMSes_sub.unsubscription_time as unsubscribeTime,
            click_ids.pub_id as affFlow,
            click_ids.partner_id as affiliateId,
            click_ids.company_id as companyId,
            click_ids.sub_1 as sub1,
            click_ids.sub_2 as sub2,
            click_ids.sub_3 as sub3,
            "true" as dataWithCkickId,
            "50" as billingPricePoint,
            0 as isRetry,
            delivery_charge_SMSes_sub.subscription_time as SMSSendTime,
            services.name as realServiceName'
            ))
            ->join('delivery_message_SMSes', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_SMSes.session_id')
            ->join('message_statuses', 'delivery_message_SMSes.id_message_status', '=', 'message_statuses.id')
            ->join('user_flags', 'delivery_charge_smses_sbs.id_user_flag', '=', 'user_flags.id')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('click_ids', 'delivery_charge_smses_sbs.click_id_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_sbs.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_sbs.subscription_time', '<', $dateEnd)
            ->where('delivery_charge_smses_sbs.click_id_id', '!=', 1)
//            ->where('delivery_message_SMSes.id_message_status', '!=', 19)
//            ->where('delivery_message_SMSes.id_message_status', '!=', 21)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCsvOt($dateStart, $dateEnd): array
    {
        return DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            "psms" as flowType,
            "ot" as subscriptionType,
            2 as statusId,
            delivery_charge_smses_ot.msisdn,
            operators.code as operatorCode,
            delivery_charge_smses_ot.subscription_time as subscriptionDay,
            delivery_charge_smses_ot.id as uniqueId,
            delivery_charge_smses_ot.unsubscription_time as unsubscribeTime,
            click_ids_ot.pub_id as affFlow,
            click_ids_ot.partner_id as affiliateId,
            click_ids_ot.company_id as companyId,
            click_ids_ot.sub_1 as sub1,
            click_ids_ot.sub_2 as sub2,
            click_ids_ot.sub_3 as sub3,
            "true" as dataWithCkickId,
            "100" as billingPricePoint,
            0 as isRetry,
            delivery_charge_smses_ot.subscription_time as SMSSendTime,
            services.name as realServiceName,
            click_ids_ot.os'
            ))
            ->join('delivery_message_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->join('message_statuses', 'delivery_message_smses_ot.id_message_status', '=', 'message_statuses.id')
            ->join('user_flags', 'delivery_charge_smses_ot.id_user_flag', '=', 'user_flags.id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('click_ids_ot', 'delivery_charge_smses_ot.id_click_id', '=', 'click_ids_ot.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_ot.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_ot.subscription_time', '<', $dateEnd)
            ->where('delivery_charge_smses_ot.id_click_id', '!=', 1)
            ->where('delivery_message_smses_ot.id_message_status', '=', 4)
//            ->where('delivery_message_smses_ot.id_message_status', '!=', 19)
//            ->where('delivery_message_smses_ot.id_message_status', '!=', 21)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Мёртвый код (см. комментарий класса) — запрос к nth_cz.* / старой NTH-интеграции.
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCsvOtOld($dateStart, $dateEnd): array
    {
        return DB::table('nth_cz.deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
            "ot" as subscriptionType,
            nth_cz.messageStatus.status as statusId,
            nth_cz.deliveryChargeSMS_ro_ot.msisdn,
            nth_cz.operators.code as operatorCode,
            nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay as subscriptionDay,
            nth_cz.deliveryChargeSMS_ro_ot.id as uniqueId,
            nth_cz.deliveryChargeSMS_ro_ot.unsubscribeDay as unsubscribeTime,
            nth_cz.clickids.aff_pid as affFlow,
            nth_cz.clickids.affiliate_id as affiliateId,
            nth_cz.clickids.company_id as companyId,
            nth_cz.clickids.sub1 as sub1,
            nth_cz.clickids.sub2 as sub2,
            nth_cz.clickids.sub3 as sub3,
            "true" as dataWithCkickId,
            "100" as billingPricePoint,
            0 as isRetry,
            nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay as SMSSendTime,
            nth_cz.service.name as realServiceName'
            ))
            ->join('nth_cz.deliveryMessageSMS_ro_ot', 'nth_cz.deliveryChargeSMS_ro_ot.sessionId', '=', 'nth_cz.deliveryMessageSMS_ro_ot.sessionId')
            ->join('nth_cz.messageStatus', 'nth_cz.deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'nth_cz.messageStatus.id')
            ->join('nth_cz.userFlag', 'nth_cz.deliveryChargeSMS_ro_ot.userFlag_id', '=', 'nth_cz.userFlag.id')
            ->join('nth_cz.operators', 'nth_cz.deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'nth_cz.operators.id')
            ->join('nth_cz.clickids', 'nth_cz.deliveryChargeSMS_ro_ot.clickId_id', '=', 'nth_cz.clickids.id')
            ->join('nth_cz.service', 'nth_cz.deliveryChargeSMS_ro_ot.service_id', '=', 'nth_cz.service.id')
            ->where('nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay', '>', $dateStart)
            ->where('nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay', '<', $dateEnd)
            ->where('nth_cz.deliveryChargeSMS_ro_ot.clickId_id', '!=', 1)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function loadAllSmsSubscribeCsvNullOtOld($dateStart, $dateEnd): array
    {
        return DB::connection('old_db')->table('deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
                "ot" as subscriptionType,
                CASE
                WHEN messageStatus.id = 4 THEN 2
                ELSE 0 END as statusId,
                deliveryChargeSMS_ro_ot.msisdn,
                operators.code as operatorCode,
                deliveryChargeSMS_ro_ot.subscriptionDay as subscriptionDay,
                deliveryChargeSMS_ro_ot.id as uniqueId,
                deliveryChargeSMS_ro_ot.unsubscribeDay as unsubscribeTime,
                null as affFlow,
                null as affiliateId,
                null as companyId,
                null as sub1,
                null as sub2,
                null as sub3,
                "false" as dataWithCkickId,
                "100" as billingPricePoint,
                0 as isRetry,
                deliveryChargeSMS_ro_ot.subscriptionDay as SMSSendTime,
                service.name as realServiceName'
            ))
            ->join('deliveryMessageSMS_ro_ot', 'deliveryChargeSMS_ro_ot.sessionId', '=', 'deliveryMessageSMS_ro_ot.sessionId')
            ->join('messageStatus', 'deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'messageStatus.id')
            ->join('userFlag', 'deliveryChargeSMS_ro_ot.userFlag_id', '=', 'userFlag.id')
            ->join('operators', 'deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'operators.id')
            ->join('service', 'deliveryChargeSMS_ro_ot.service_id', '=', 'service.id')
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '>', $dateStart)
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '<', $dateEnd)
            ->whereNull('deliveryChargeSMS_ro_ot.clickId_id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSVClickIdNullOt($dateStart, $dateEnd) : array
    {
        return DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            "psms" as flowType,
            "ot" as subscriptionType,
            2 as statusId,
            services.name as realServiceName,
            delivery_charge_smses_ot.msisdn,
            operators.code as operatorCode,
            delivery_charge_smses_ot.subscription_time as subscriptionDay,
            delivery_charge_smses_ot.id as uniqueId,
            delivery_charge_smses_ot.unsubscription_time as unsubscribeTime,
            null as affFlow,
            null as affiliateId,
            null as companyId,
            null as sub1,
            null as sub2,
            null as sub3,
            "false" as dataWithCkickId,
            "100" as billingPricePoint,
            0 as isRetry,
            delivery_charge_smses_ot.subscription_time as SMSSendTime,
            "unknown" AS os'
            ))
            ->join('delivery_message_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->join('message_statuses', 'delivery_message_smses_ot.id_message_status', '=', 'message_statuses.id')
            ->join('user_flags', 'delivery_charge_smses_ot.id_user_flag', '=', 'user_flags.id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_ot.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_ot.subscription_time', '<', $dateEnd)
            ->where('delivery_charge_smses_ot.id_click_id', '=', 1)
            ->where('delivery_message_smses_ot.id_message_status', '=', 4)
//            ->where('delivery_message_smses_ot.id_message_status', '!=', 19)
//            ->where('delivery_message_smses_ot.id_message_status', '!=', 21)
//            ->whereNull('delivery_charge_smses_ot.click_id_id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSVClickIdNull($dateStart, $dateEnd) : array
    {
        return DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
            "sb" as subscriptionType,
            CASE
            WHEN delivery_message_SMSes.id_message_status = 4 THEN 1
            ELSE 0 END as statusId,
            services.name as realServiceName,
            delivery_charge_smses_sbs.msisdn,
            operators.code as operatorCode,
            delivery_charge_smses_sbs.subscription_time as subscriptionDay,
            delivery_charge_smses_sbs.id as uniqueId,
            delivery_charge_smses_sbs.unsubscription_time as unsubscribeTime,
            null as affFlow,
            null as affiliateId,
            null as companyId,
            null as sub1,
            null as sub2,
            null as sub3,
            "false" as dataWithCkickId,
            "50" as billingPricePoint,
            0 as isRetry,
            delivery_charge_smses_sbs.subscription_time as SMSSendTime'
            ))
            ->join('delivery_message_SMSes', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_SMSes.session_id')
            ->join('message_statuses', 'delivery_message_SMSes.id_message_status', '=', 'message_statuses.id')
            ->join('user_flags', 'delivery_charge_smses_sbs.id_user_flag', '=', 'user_flags.id')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_sbs.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_sbs.subscription_time', '<', $dateEnd)
            ->where('delivery_charge_smses_sbs.click_id_id', '=', 1)
            ->where('delivery_message_SMSes.id_message_status', '!=', 19)
            ->where('delivery_message_SMSes.id_message_status', '!=', 21)
//            ->whereNull('delivery_charge_smses_sbs.click_id_id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param string $msisdn
     * @return mixed
     */
    public function checkMsisdn(string $msisdn): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', '=', $msisdn)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    /**
     * @param $msisdn
     * @return mixed
     */
    public function getSubscribedByNumber($msisdn): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', '=', $msisdn)
            ->whereNull('unsubscription_time')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    public function checkMsisdnSub(string $msisdn): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', '=', $msisdn)
            ->latest('subscription_time')
            ->value('session_id');
    }

    public function checkMsisdnUnsub( $msisdn): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', $msisdn)
            ->where('subscription_time', '>=', Carbon::now()->subHours(3))
            ->latest('subscription_time')
            ->value('session_id');
    }

    public function checkMsisdnIsSub( $msisdn): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', $msisdn)
            ->latest('subscription_time')
            ->value('session_id');
    }

    /**
     * Looks up the sbs charge record (and its linked click, if any) by the message_id
     * returned from the MT send/callback, for resolving DN (delivery) notifications
     * that only carry a messageId.
     * @param $messageId
     * @return array|null
     */
    public function getSbsRecordByMessageId($messageId): ?array
    {
        return DB::table('delivery_charge_smses_sbs')
            ->leftJoin('click_ids', 'click_ids.id', '=', 'delivery_charge_smses_sbs.id_click_id')
            ->where('delivery_charge_smses_sbs.message_id', '=', $messageId)
            ->select(
                'delivery_charge_smses_sbs.id as lidId',
                'delivery_charge_smses_sbs.msisdn as msisdn',
                'delivery_charge_smses_sbs.session_id as sessionId',
                'click_ids.binom_click_id as binomClickId',
                'click_ids.is_pb_sent as isPbSent'
            )
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    public function checkMsisdnSubscribe(string $msisdn, string $service): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_sbs.msisdn', '=', $msisdn)
            ->where('services.lp_name', '=', $service)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    /**
     * @param $msisdn
     * @return mixed
     */
    public function getSubscribedByNumberSub($msisdn): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', '=', $msisdn)
            ->where('is_unsubscribed', '=',0)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    /**
     * @param $msisdn
     * @return mixed
     */
    public function getSessionId($msisdn)
    {
        return DB::table('delivery_charge_smses_sbs')
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.message_id', '=', 'delivery_message_smses_sbs.message_id')
            ->where('delivery_charge_smses_sbs.msisdn', '=', $msisdn)
            ->where('delivery_message_smses_sbs.id_message_status', '!=', 3) // нет списания
//            ->where('delivery_message_SMSes.id_message_status', '!=', 5) // 5 - session cancelled
//            ->where('delivery_message_SMSes.id_message_status', '!=', 6) // 6 - session closed
//            ->where('delivery_charge_smses_ot.unsubscription_time', '=', null)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    /**
     * @param $sessionId
     * @return int
     */
    public function updateIsUnsubscribed($sessionId): int
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('session_id', '=', $sessionId)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->update([
                'unsubscription_time' => date("Y-m-d H:i:s"),
                'is_unsubscribed' => 1
            ]);
    }

    public function updateIsUnsubscribedTest($sessionId, $event_date): int
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('session_id', '=', $sessionId)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->update([
                'unsubscription_time' => $event_date,
                'is_unsubscribed' => 1
            ]);
    }

    public function updateIsUnsubscribedMsisdn($msisdn): int
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', '=', $msisdn)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->update([
                'unsubscription_time' => date("Y-m-d H:i:s"),
                'is_unsubscribed' => 1
            ]);
    }

    /**
     * @param $msisdn
     * @param $serviceId
     * @return mixed
     */
    public function getSubscribedByNumberService($msisdn, $serviceId): mixed
    {
        return DB::table('delivery_charge_SMSes')
            ->where('msisdn', '=', $msisdn)
            ->where('id_service', '=',$serviceId)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    /**
     * @param $sessionId
     * @return mixed
     */
    public function getSUbBySession($sessionId): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('delivery_charge_smses_sbs.session_id', '=', $sessionId)
            ->where('delivery_charge_smses_sbs.is_unsubscribed', '!=', 1)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    public function getKeywordBySession($sessionId): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->join('keywords', 'services.id', '=', 'keywords.id')
            ->where('delivery_charge_smses_sbs.session_id', '=', $sessionId)
            ->value('keywords.name');
    }

    /**
     * @param $sessionId
     * @param $clickIdId
     * @return int
     */
    public function updateIdClickId($sessionId, $clickIdId): int
    {
       return DB::table('delivery_charge_smses_sbs')
            ->where('delivery_charge_smses_sbs.session_id', '=', $sessionId)
            ->update([
                'delivery_charge_smses_sbs.id_click_id' => $clickIdId,
            ]);
    }

    // Байт-в-байт дубликат updateIdClickId() выше — вызывается из другого места кода,
    // логика не отличается.
    public function updateIdClickIdSub($sessionId, $clickIdId): int
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('delivery_charge_smses_sbs.session_id', '=', $sessionId)
            ->update([
                'delivery_charge_smses_sbs.id_click_id' => $clickIdId,
            ]);
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadOTResDeliveryChargeSMS($dateStart, $dateEnd): array
    {
        return DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            business_numbers.number as businessNumber,
            keywords.name as keyword,
            delivery_charge_smses_ot.session_id,
            delivery_charge_smses_ot.msisdn,
            operators.code as operatorCode,
            delivery_charge_smses_ot.subscription_time,
            delivery_charge_smses_ot.last_send_sms_time,
            delivery_charge_smses_ot.unsubscription_time,
            0 as is_unsubscribed,
            delivery_charge_smses_ot.subscription_time as local_time'
            ))
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->where('delivery_charge_smses_ot.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_ot.subscription_time', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadOTResClickIds($dateStart, $dateEnd): array
    {
        return DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            delivery_charge_smses_ot.session_id,
            click_ids_ot.binom_click_id,
            click_ids_ot.partner_click_id,
            click_ids_ot.partner_id,
            click_ids_ot.pub_id,
            click_ids_ot.source_id,
            click_ids_ot.company_id,
            click_ids_ot.come_in_time,
            click_ids_ot.register_time,
            click_ids_ot.sub_1,
            click_ids_ot.sub_2,
            click_ids_ot.sub_3,
            click_ids_ot.is_api,
            click_ids_ot.rate,
            click_ids_ot.disable_postback,
            click_ids_ot.local_time,
            click_ids_ot.os'
            ))
            ->join('click_ids_ot', 'delivery_charge_smses_ot.id_click_id', '=', 'click_ids_ot.id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->where('delivery_charge_smses_ot.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_ot.subscription_time', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadOTResUniqueIds($dateStart, $dateEnd): array
    {
        return DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            delivery_charge_smses_ot.session_id as sessionId,
            user_flags.unique_id'
            ))
            ->join('user_flags', 'delivery_charge_smses_ot.id_user_flag', '=', 'user_flags.id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->where('delivery_charge_smses_ot.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_ot.subscription_time', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $number
     * @param $businessNumber
     * @param $keyword
     * @return mixed
     */
    public function checkSubscriptionNumber($number, $businessNumber, $keyword): mixed
    {
        return DB::table('delivery_charge_smses_ot')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->where('delivery_charge_smses_ot.msisdn', '=', $number)
            ->where('business_numbers.number', '=', $businessNumber)
            ->where('keywords.name', '=', $keyword)
            ->select(
                'delivery_charge_smses_ot.subscription_time as subscriptionTime',
            )
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    /**
     * @param $sessionId
     * @return mixed
     */
    public function getClickIdData($sessionId): mixed
    {
        return DB::table('delivery_charge_smses_ot')
            ->join('click_ids_ot', 'delivery_charge_smses_ot.id_click_id', '=', 'click_ids_ot.id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->where('delivery_charge_smses_ot.session_id', '=', $sessionId)
            ->select(
                'click_ids_ot.core_click_id as coreClickId',
                'click_ids_ot.partner_click_id as partnerClickId',
                'click_ids_ot.binom_click_id as binomClickId',
                'click_ids_ot.partner_id as partnerId',
                'click_ids_ot.core_click_id as coreClickId',
                'click_ids_ot.sub_1 as sub1',
                'click_ids_ot.sub_2 as sub2',
                'click_ids_ot.sub_3 as sub3',
                'click_ids_ot.sub_1 as sub4',
                'click_ids_ot.sub_2 as sub5',
                'click_ids_ot.sub_3 as sub6',
                'click_ids_ot.is_pb_sent as isPbSent',
                'operators.code as operatorCode',
                'operators.name as operatorName',
                'business_numbers.number as businessNumber',
                'delivery_charge_smses_ot.id as deliveryChargeId',
                'delivery_charge_smses_ot.id_click_id as idClickId',
                'click_ids_ot.is_api as isApi',
                'click_ids_ot.company_id as companyId',
                'services.name as serviceName',
                'services.id as serviceId',
                'click_ids_ot.pub_id as pubId',
                'click_ids_ot.rate as rate'
            )
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    // === loadAllSmsSubscribeAdmin*/loadAllClickId* — агрегаты по датам (leads/profit/clicks)
    // для /api/rawAdmin (см. скилл raw-admin-stats-export). Отдают билдер в extracted*(),
    // который навешивает фильтры partner/pub/company/operator + group by.
    public function loadAllSmsSubscribeAdmin($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            date(delivery_charge_smses_ot.subscription_time) AS dateName,
            TIME_FORMAT(delivery_charge_smses_ot.subscription_time, "%H:00") as timeName,
            operators.code as operatorCode,
            click_ids_ot.partner_id as affiliateId,
            click_ids_ot.pub_id as affFlow,
            click_ids_ot.company_id as companyId,
            services.name as realServiceName,
            click_ids_ot.is_api as isApi,
            click_ids_ot.os as os,
            COUNT(delivery_charge_smses_ot.id) AS leads,
            SUM(click_ids_ot.rate) AS profit'
            ))
            ->join('delivery_message_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->join('message_statuses', 'delivery_message_smses_ot.id_message_status', '=', 'message_statuses.id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('click_ids_ot', 'delivery_charge_smses_ot.id_click_id', '=', 'click_ids_ot.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->where('delivery_charge_smses_ot.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_ot.subscription_time', '<', $dateEnd)
            ->where('delivery_charge_smses_ot.id_click_id', '!=', 1)
            ->where('delivery_message_smses_ot.id_message_status', '=', 4);


        return $this->extracted($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllSmsSubscribeAdminBinom($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            date(click_ids_ot.register_time) AS dateName,
            TIME_FORMAT(click_ids_ot.register_time, "%H:00") as timeName,
            operators.code as operatorCode,
            click_ids_ot.partner_id as affiliateId,
            click_ids_ot.pub_id as affFlow,
            click_ids_ot.company_id as companyId,
            services.name as realServiceName,
            click_ids_ot.is_api as isApi,
            click_ids_ot.os as os,
            COUNT(distinct click_ids_ot.binom_click_id) AS leads,
            SUM(click_ids_ot.rate) AS profit'
            ))
            ->join('delivery_message_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('click_ids_ot', 'delivery_charge_smses_ot.id_click_id', '=', 'click_ids_ot.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->where('click_ids_ot.register_time', '>', $dateStart)
            ->where('click_ids_ot.register_time', '<', $dateEnd)
            ->where('delivery_charge_smses_ot.id_click_id', '!=', 1)
            ->where('click_ids_ot.disable_postback', '=', 0)
            ->where('delivery_message_smses_ot.id_message_status', '=', 4);


        return $this->extracted($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllSmsSubscribeAdminClickIdNull($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::table('delivery_charge_smses_ot')
            ->select(DB::raw('
            date(delivery_charge_smses_ot.subscription_time) AS dateName,
            TIME_FORMAT(delivery_charge_smses_ot.subscription_time, "%H:00") as timeName,
            operators.code as operatorCode,
            111 as affiliateId,
            111 as affFlow,
            20 as companyId,
            services.name as realServiceName,
            0 as isApi,
            0 as os,
            COUNT(delivery_charge_smses_ot.id) AS leads,
            0 AS profit'
            ))
            ->join('delivery_message_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->join('message_statuses', 'delivery_message_smses_ot.id_message_status', '=', 'message_statuses.id')
            ->join('operators', 'delivery_charge_smses_ot.id_operator_code', '=', 'operators.id')
            ->join('click_ids_ot', 'delivery_charge_smses_ot.id_click_id', '=', 'click_ids_ot.id')
            ->join('services', 'delivery_charge_smses_ot.id_service', '=', 'services.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->where('delivery_charge_smses_ot.subscription_time', '>', $dateStart)
            ->where('delivery_charge_smses_ot.subscription_time', '<', $dateEnd)
            ->where('delivery_charge_smses_ot.id_click_id', '=', 1)
            ->where('delivery_message_smses_ot.id_message_status', '=', 4);

        return $this->extracted($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllClickId($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::table('click_ids_log_temp')
            ->select(DB::raw('
           date(come_in_time) AS dateName,
          TIME_FORMAT(come_in_time, "%H:00") as timeName,
          partner_id as affiliateId,
          pub_id as pubId,
          company_id as companyId,
          is_api as isApi,
          os as os,
          COUNT(id) AS clicks'
            ))
            ->where('come_in_time', '>', $dateStart)
            ->where('come_in_time', '<', $dateEnd);


        if (!empty($partnerId)) {
            $query->whereIn('click_ids_log_temp.partner_id', $partnerId);
        }

        if (!empty($pubId)) {
            $query->whereIn('click_ids_log_temp.pub_id', $pubId);
        }

        if (!empty($companyId)) {
            $query->whereIn('click_ids_log_temp.company_id', $companyId);
        }

        if (!empty($group_by)) {
            $query->groupBy($group_by);
        }

        return $query->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function loadAllClickIdOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')->table('click_ids_log_temp')
            ->select(DB::raw('
           date(come_in) AS dateName,
          TIME_FORMAT(come_in, "%H:00") as timeName,
          affiliate_id as affiliateId,
          aff_pid as pubId,
          company_id as companyId,
          is_api as isApi,
          COUNT(id) AS clicks,
          sub2 as sub_2'
            ))
            ->where('come_in', '>', $dateStart)
            ->where('come_in', '<', $dateEnd);


        if (!empty($partnerId)) {
            $query->whereIn('click_ids_log_temp.affiliate_id', $partnerId);
        }

        if (!empty($pubId)) {
            $query->whereIn('click_ids_log_temp.aff_pid', $pubId);
        }

        if (!empty($companyId)) {
            $query->whereIn('click_ids_log_temp.company_id', $companyId);
        }

        if (!empty($group_by)) {
            $query->groupBy($group_by);
        }

        $query->groupBy(DB::raw('
            date(come_in),
            TIME_FORMAT(come_in, "%H:00"),
            affiliate_id,
            aff_pid,
            company_id,
            is_api,
            sub_2
        '));

        return $query->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }


    // extracted() — для запросов к click_ids (_ot-флоу). Почти дубль extractedSub() (click_ids
    // тот же алиас, разные таблицы-источники) и extractedOld() (clickids/old_db) — см. класс-doc.
    /**
     * @param $partnerId
     * @param $query
     * @param $pubId
     * @param $companyId
     * @return mixed
     */
    protected function extracted($partnerId,  $query, $pubId, $companyId, $group_by, $operatorCode)
    {
        if (!empty($partnerId)) {
            $query->whereIn('click_ids.partner_id', $partnerId);
        }

        if (!empty($pubId)) {
            $query->whereIn('click_ids.pub_id', $pubId);
        }

        if (!empty($companyId)) {
            $query->whereIn('click_ids.company_id', $companyId);
        }

        if (!empty($operatorCode)) {
            $query->whereIn('operators.code', $operatorCode);
        }

        if (!empty($group_by)) {
            $query->groupBy($group_by);
        }


        return $query->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $partnerId
     * @param $query
     * @param $pubId
     * @param $companyId
     * @return mixed
     */
    protected function extractedSub($partnerId,  $query, $pubId, $companyId, $group_by, $operatorCode)
    {
        if (!empty($partnerId)) {
            $query->whereIn('click_ids.partner_id', $partnerId);
        }

        if (!empty($pubId)) {
            $query->whereIn('click_ids.pub_id', $pubId);
        }

        if (!empty($companyId)) {
            $query->whereIn('click_ids.company_id', $companyId);
        }

        if (!empty($operatorCode)) {
            $query->whereIn('operators.code', $operatorCode);
        }

        if (!empty($group_by)) {
            $query->groupBy($group_by);
        }


        return $query->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    protected function extractedOld($partnerId,  $query, $pubId, $companyId, $group_by)
    {
        if (!empty($partnerId)) {
            $query->whereIn('clickids.affiliate_id', $partnerId);
        }

        if (!empty($pubId)) {
            $query->whereIn('clickids.aff_pid', $pubId);
        }

        if (!empty($companyId)) {
            $query->whereIn('clickids.company_id', $companyId);
        }

        if (!empty($group_by)) {
            $query->groupBy($group_by);
        }


        return $query->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function subscribedCount($msisdn): mixed
    {
        return DB::table('delivery_charge_smses_ot')
            ->where('msisdn', '=', $msisdn)
            ->count();
    }

    public function loadOTResDeliveryChargeSMSOld($dateStart, $dateEnd): array
    {
        return DB::table('nth_cz.deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
            nth_cz.businessNumber.number as businessNumber,
            nth_cz.keyword.name as keyword,
            nth_cz.deliveryChargeSMS_ro_ot.sessionId as session_id,
            nth_cz.deliveryChargeSMS_ro_ot.msisdn,
            nth_cz.operators.code as operatorCode,
            nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay as subscription_time,
            nth_cz.deliveryChargeSMS_ro_ot.lastSendSmsDay as last_send_sms_time,
            nth_cz.deliveryChargeSMS_ro_ot.unsubscribeDay as unsubscription_time,
            0 as is_unsubscribed,
            nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay as local_time'
            ))
            ->join('nth_cz.operators', 'nth_cz.deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'nth_cz.operators.id')
            ->join('nth_cz.service', 'nth_cz.deliveryChargeSMS_ro_ot.service_id', '=', 'nth_cz.service.id')
            ->join('nth_cz.businessNumber', 'nth_cz.service.businessNumber_id', '=', 'nth_cz.businessNumber.id')
            ->join('nth_cz.keyword', 'nth_cz.service.keyword_id', '=', 'nth_cz.keyword.id')
            ->where('nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay', '>', $dateStart)
            ->where('nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function loadOTResClickIdsOld($dateStart, $dateEnd): array
    {
        return DB::table('nth_cz.deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
            nth_cz.deliveryChargeSMS_ro_ot.sessionId as session_id,
            nth_cz.clickids.binom_click_id,
            nth_cz.clickids.aff_click_id as partner_click_id,
            nth_cz.clickids.affiliate_id as partner_id,
            nth_cz.clickids.aff_pid as pub_id,
            nth_cz.clickids.sub2 as source_id,
            nth_cz.clickids.company_id,
            nth_cz.clickids.come_in as come_in_time,
            nth_cz.clickids.register_time,
            nth_cz.clickids.sub1 as sub_1,
            nth_cz.clickids.sub2 as sub_2,
            nth_cz.clickids.sub3 as sub_3,
            COALESCE(nth_cz.clickids.is_api, 0) as is_api,
            COALESCE(nth_cz.clickids.rate, 0) as rate,
            COALESCE(nth_cz.clickids.disable_postback, 0) as disable_postback,
            nth_cz.clickids.come_in as local_time'
            ))
            ->leftJoin('nth_cz.clickids', 'nth_cz.deliveryChargeSMS_ro_ot.clickId_id', '=', 'nth_cz.clickids.id')
            ->join('nth_cz.operators', 'nth_cz.deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'nth_cz.operators.id')
            ->where('nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay', '>', $dateStart)
            ->where('nth_cz.deliveryChargeSMS_ro_ot.subscriptionDay', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function getForAdminClickIdOtOld($msIsDn): array
    {
        return DB::connection('old_db')->table('deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
            service.name,
            deliveryChargeSMS_ro_ot.subscriptionDay as subscriptionDay,
            deliveryChargeSMS_ro_ot.unsubscribeDay as unsubscribeDay,
            CASE WHEN deliveryMessageSMS_ro_ot.messageStatus_id = 4 THEN 1 ELSE 0 END as statusId,
            deliveryChargeSMS_ro_ot.sessionId,
            clickids.affiliate_id as affiliate_id,
            clickids.aff_pid as aff_pid,
            clickids.aff_click_id as aff_click_id,
            clickids.binom_click_id,
            operators.name as operator,
            "onetime" as type_sub'
            ))
            ->join('operators', 'deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'operators.id')
            ->join('clickids', 'deliveryChargeSMS_ro_ot.clickId_id', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS_ro_ot.service_id', '=', 'service.id')
            ->join('deliveryMessageSMS_ro_ot', 'deliveryChargeSMS_ro_ot.sessionId', '=', 'deliveryMessageSMS_ro_ot.sessionId')
            ->where('deliveryChargeSMS_ro_ot.msisdn', '=', $msIsDn)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function loadAllSmsSubscribeAdminOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')->table('deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
            date(deliveryChargeSMS_ro_ot.subscriptionDay) AS dateName,
            TIME_FORMAT(deliveryChargeSMS_ro_ot.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            clickids.affiliate_id as affiliateId,
            clickids.aff_pid as affFlow,
            clickids.company_id as companyId,
            service.name as realServiceName,
            clickids.is_api as isApi,
            COUNT(deliveryChargeSMS_ro_ot.id) AS leads,
            SUM(clickids.rate) AS profit,
            clickids.os as os,
            0 as sub_2'
            ))
            ->join('deliveryMessageSMS_ro_ot', 'deliveryChargeSMS_ro_ot.sessionId', '=', 'deliveryMessageSMS_ro_ot.sessionId')
            ->join('messageStatus', 'deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'messageStatus.id')
            ->join('operators', 'deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'operators.id')
            ->join('clickids', 'deliveryChargeSMS_ro_ot.clickId_id', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS_ro_ot.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '>', $dateStart)
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '<', $dateEnd)
            ->whereNotNull('deliveryChargeSMS_ro_ot.clickId_id')
            ->where('deliveryMessageSMS_ro_ot.messageStatus_id', '=', 4);


        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllSmsSubscribeAdminClickIdNullOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')->table('deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
            date(deliveryChargeSMS_ro_ot.subscriptionDay) AS dateName,
            TIME_FORMAT(deliveryChargeSMS_ro_ot.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            111 as affiliateId,
            111 as affFlow,
            20 as companyId,
            service.name as realServiceName,
            0 as isApi,
            COUNT(deliveryChargeSMS_ro_ot.id) AS leads,
            0 AS profit,
            0 as os,
            0 as sub_2'
            ))
            ->join('deliveryMessageSMS_ro_ot', 'deliveryChargeSMS_ro_ot.sessionId', '=', 'deliveryMessageSMS_ro_ot.sessionId')
            ->join('messageStatus', 'deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'messageStatus.id')
            ->join('operators', 'deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'operators.id')
            ->leftJoin('clickids', 'deliveryChargeSMS_ro_ot.clickId_id', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS_ro_ot.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '>', $dateStart)
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '<', $dateEnd)
            ->whereNull('deliveryChargeSMS_ro_ot.clickId_id')
            ->where('deliveryMessageSMS_ro_ot.messageStatus_id', '=', 4);

        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllSmsSubscribeAdminBinomOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')->table('deliveryChargeSMS_ro_ot')
            ->select(DB::raw('
            date(deliveryChargeSMS_ro_ot.subscriptionDay) AS dateName,
            TIME_FORMAT(deliveryChargeSMS_ro_ot.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            clickids.affiliate_id as affiliateId,
            clickids.aff_pid as affFlow,
            clickids.company_id as companyId,
            service.name as realServiceName,
            clickids.is_api as isApi,
            COUNT(distinct clickids.binom_click_id) AS leads,
            SUM(clickids.rate) AS profit,
            clickids.os as os,
            clickids.sub2 as sub_2'
            ))
            ->join('deliveryMessageSMS_ro_ot', 'deliveryChargeSMS_ro_ot.sessionId', '=', 'deliveryMessageSMS_ro_ot.sessionId')
            ->join('messageStatus', 'deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'messageStatus.id')
            ->join('operators', 'deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'operators.id')
            ->join('clickids', 'deliveryChargeSMS_ro_ot.clickId_id', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS_ro_ot.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '>', $dateStart)
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '<', $dateEnd)
            ->where('deliveryChargeSMS_ro_ot.clickId_id', '!=', 1)
            ->where('clickids.disable_postback', '=', 0)
            ->where('deliveryMessageSMS_ro_ot.messageStatus_id', '=', 4);


        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllOneTimeSmsSubscribeCSVOld($dateStart, $dateEnd): array
    {
        $date = [
            'start' => $dateStart,
            'end' => $dateEnd
        ];

        // Первый запрос (с clickId)

        $res1 = DB::connection('old_db')->table('deliveryMessageSMS_ro_ot')
            ->join('deliveryChargeSMS_ro_ot', 'deliveryMessageSMS_ro_ot.sessionId', '=', 'deliveryChargeSMS_ro_ot.sessionId')
            ->join('operators', 'deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'operators.id')
            ->join('service', 'deliveryChargeSMS_ro_ot.service_id', '=', 'service.id')
            ->join('userFlag', 'deliveryChargeSMS_ro_ot.userFlag_id', '=', 'userFlag.id')
            ->join('messageType', 'deliveryMessageSMS_ro_ot.messageType_id', '=', 'messageType.id')
            ->join('messageStatus', 'deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'messageStatus.id')
            ->join('clickids', 'deliveryChargeSMS_ro_ot.clickId_id', '=', 'clickids.id')
            ->select(
                DB::raw("'psms' as flowType"),
                DB::raw("'ot' as subscriptionType"),
                'messageStatus.status as statusId',
                'service.name as realServiceName',
                'deliveryChargeSMS_ro_ot.msisdn',
                'operators.code as operatorCode',
                'deliveryChargeSMS_ro_ot.subscriptionDay',
                'userFlag.uniqueId',
                'deliveryChargeSMS_ro_ot.unsubscribeDay as unsubscribeTime',
                'clickids.aff_pid as affFlow',
                'clickids.affiliate_id as affiliateId',
                'clickids.company_id as companyId',
                'clickids.sub1',
                'clickids.sub2',
                'clickids.sub3',
                DB::raw("'true' as dataWithCkickId"), // Опечатка в "CkickId" оставлена как в оригинале
                'service.name as realServiceName', // Повтор, можно убрать второй раз
                'clickids.os'
            )
            ->where('messageType.name', 'content')
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '>=', $date['start'])
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '<', $date['end'])
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();

        // Второй запрос (без clickId)
        $res2 = DB::connection('old_db')->table('deliveryMessageSMS_ro_ot')
            ->join('deliveryChargeSMS_ro_ot', 'deliveryMessageSMS_ro_ot.sessionId', '=', 'deliveryChargeSMS_ro_ot.sessionId')
            ->join('operators', 'deliveryChargeSMS_ro_ot.operatorCode_id', '=', 'operators.id')
            ->join('service', 'deliveryChargeSMS_ro_ot.service_id', '=', 'service.id')
            ->join('userFlag', 'deliveryChargeSMS_ro_ot.userFlag_id', '=', 'userFlag.id')
            ->join('messageType', 'deliveryMessageSMS_ro_ot.messageType_id', '=', 'messageType.id')
            ->join('messageStatus', 'deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'messageStatus.id')
            ->select(
                DB::raw("'psms' as flowType"),
                DB::raw("'ot' as subscriptionType"),
                'messageStatus.status as statusId',
                'service.name as realServiceName',
                'deliveryChargeSMS_ro_ot.msisdn',
                'operators.code as operatorCode',
                'deliveryChargeSMS_ro_ot.subscriptionDay',
                'userFlag.uniqueId',
                'deliveryChargeSMS_ro_ot.unsubscribeDay as unsubscribeTime',
                DB::raw("'false' as dataWithCkickId"),
                'service.name as realServiceName', // Повтор, можно убрать
                DB::raw("'unknown' as os")
            )
            ->where('messageType.name', 'content')
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '>=', $date['start'])
            ->where('deliveryChargeSMS_ro_ot.subscriptionDay', '<', $date['end'])
            ->whereNull('deliveryChargeSMS_ro_ot.clickId_id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();

        // Объединение результатов
        return array_merge($res1, $res2);
    }

    public function checkLastSmsSend()
    {

        return DB::table('delivery_charge_smses_sbs')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('user_flags', 'delivery_charge_smses_sbs.id_user_flag', '=', 'user_flags.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->join('registration_links', 'services.id_registration_link', '=', 'registration_links.id')
            ->where('delivery_charge_smses_sbs.is_unsubscribed', '=', 0)
            // Calendar-day comparison, not "exact 24h ago": the cron fires at ~the same
            // wall-clock second every day, and updateDay() stamps last_send_sms_time at
            // that same moment — comparing against exactly "-1 day" put the two timestamps
            // within a second of each other, so a few ms of request-processing jitter would
            // flip the inequality and skip a subscriber every other run (confirmed live:
            // rebills only fired every 2 days instead of daily). Comparing dates instead of
            // exact timestamps is immune to that jitter and matches the actual intent
            // ("once per calendar day"), since the cron only ever runs once a day anyway.
            ->whereRaw('DATE(delivery_charge_smses_sbs.last_send_sms_time) < CURDATE()')
            // Rebill window: 14 days, but it reopens every month on the subscription's own
            // anniversary day — not a one-time 14-day cutoff from subscription_time, and not
            // the 1st-of-calendar-month like the EETT monthly € cap. E.g. subscribed 20 Aug:
            // billable 20 Aug-3 Sep, paused 4-19 Sep, billable again 20 Sep-4 Oct, and so on
            // for the life of the subscription (until STOP). Truncate subscription_time to a
            // DATE first — TIMESTAMPDIFF(MONTH, ...)/DATE_ADD(...) on the raw timestamp would
            // make the "anniversary" depend on subscription_time's time-of-day vs. whatever
            // time the cron happens to run (same jitter class as the daily-rebill bug above:
            // confirmed live that using the raw timestamp shifted the anniversary by a day
            // whenever subscription_time's time-of-day fell after the cron's daily run time).
            // DATE_ADD(..., INTERVAL TIMESTAMPDIFF(MONTH, subscription_date, CURDATE()) MONTH)
            // finds the most recent such anniversary on/before today; DATEDIFF from that
            // anniversary to today is the "day of the current cycle" — cap that at 14, not
            // the raw days-since-signup.
            ->whereRaw('DATEDIFF(CURDATE(), DATE_ADD(DATE(delivery_charge_smses_sbs.subscription_time), INTERVAL TIMESTAMPDIFF(MONTH, DATE(delivery_charge_smses_sbs.subscription_time), CURDATE()) MONTH)) <= 14')
            ->select(
                'delivery_charge_smses_sbs.session_id as sessionId',
                'delivery_charge_smses_sbs.msisdn as msisdn',
                'operators.code as operatorCode',
                'user_flags.unique_id as uniqueId',
                'registration_links.name as serviceLink',
                'services.lp_name as service'
            )
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            });
    }

    public function updateDay($sessionId, $lastSendDaySms): int
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('session_id', '=', $sessionId)
            ->update(['last_send_sms_time' => $lastSendDaySms]);
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSubscribeSmsSubscribeCSV($dateStart, $dateEnd): array
    {
        ini_set('memory_limit', '256M');
        $res = DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
                click_ids.id as id,
                "psms" as flowType,
                "sb" as subscriptionType,
                CASE WHEN delivery_message_smses_sbs.id_message_status = 2 AND delivery_message_smses_sbs.amount > 0 THEN 2 ELSE 0 END as statusId,
                message_statuses.status_text as statusText,
                delivery_charge_smses_sbs.msisdn,
                operators.code as operatorCode,
                delivery_charge_smses_sbs.subscription_time as subscriptionDay,
                user_flags.unique_id as uniqueId,
                delivery_charge_smses_sbs.unsubscription_time as unsubscribeTime,
                click_ids.pub_id as affFlow,
                click_ids.partner_id as affiliateId,
                click_ids.company_id as companyId,
                click_ids.sub_1 as sub1,
                click_ids.sub_2 as sub2,
                click_ids.sub_3 as sub3,
                click_ids.sub_4 as sub4,
                click_ids.sub_5 as sub5,
                click_ids.sub_5 as sub6,
                "true" as dataWithCkickId,
                services.name as realServiceName,
                click_ids.os,
                COALESCE(REPLACE(delivery_message_smses_sbs.amount, ".", ","), 0) AS amount,
                click_ids.disable_postback as disablePostback
                '))
            ->leftJoin('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('user_flags', 'delivery_charge_smses_sbs.id_user_flag', '=', 'user_flags.id')
            ->leftJoin('message_types', 'delivery_message_smses_sbs.id_message_type', '=', 'message_types.id')
            ->leftJoin('message_statuses', 'delivery_message_smses_sbs.id_message_status', '=', 'message_statuses.id')
            ->leftJoin('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_sbs.subscription_time', '>=', $dateStart)
            ->where('delivery_charge_smses_sbs.subscription_time', '<', $dateEnd)
            ->where(function ($q) {
                $q->where('message_types.id', 2)
                    ->orWhereNull('delivery_message_smses_sbs.id');
            })
            ->groupBy('delivery_charge_smses_sbs.session_id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
        // Об'єднуємо результати обох запитів
        return $res;
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSubscribeSmsSubscribeCSVOld($dateStart, $dateEnd): array
    {
        $res1 = DB::connection('old_db')
            ->table('deliveryChargeSMS')
            ->select(DB::raw("
                'psms' as flowType,
                'sb' AS subscriptionType,
                messageStatus.status as statusId,
                service.name AS serviceName,
                deliveryChargeSMS.msisdn,
                operators.code AS operatorCode,
                deliveryChargeSMS.subscriptionDay,
                clickids.aff_click_id AS uniqueId,
                '' AS unsubscribeTime,
                clickids.aff_pid AS affFlow,
                clickids.affiliate_id AS affiliateId,
                clickids.company_id AS companyId,
                clickids.sub1,
                clickids.sub2,
                clickids.sub3,
                'true' AS dataWithCkickId,
                service.name AS realServiceName,
                clickids.os
            "))
            ->join('operators', 'deliveryChargeSMS.operatorCode', '=', 'operators.id')
            ->join('userFlag', 'deliveryChargeSMS.userFlag_id', '=', 'userFlag.id')
            ->join('messageStatus', 'deliveryChargeSMS.contentMessageStatus', '=', 'messageStatus.id')
            ->join('clickids', 'deliveryChargeSMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS.service_id', '=', 'service.id')
            ->where('deliveryChargeSMS.subscriptionDay', '>=', $dateStart)
            ->where('deliveryChargeSMS.subscriptionDay', '<', $dateEnd)
            ->whereNotNull('deliveryChargeSMS.id_ClickId')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();


        // Другий запит
        $res2 = DB::connection('old_db')
            ->table('deliveryChargeSMS')
            ->select(DB::raw("
                'psms' as flowType,
                'sb' AS subscriptionType,
                messageStatus.status AS statusId,
                service.name AS serviceName,
                deliveryChargeSMS.msisdn,
                operators.code AS operatorCode,
                deliveryChargeSMS.subscriptionDay,
                'NULL' AS uniqueId,
                '' AS unsubscribeTime,
                'false' AS dataWithCkickId,
                service.name AS realServiceName,
                'unknown' AS os
                "))
            ->join('operators', 'deliveryChargeSMS.operatorCode', '=', 'operators.id')
            ->join('userFlag', 'deliveryChargeSMS.userFlag_id', '=', 'userFlag.id')
            ->join('messageStatus', 'deliveryChargeSMS.contentMessageStatus', '=', 'messageStatus.id')
            ->join('service', 'deliveryChargeSMS.service_id', '=', 'service.id')
            ->where('deliveryChargeSMS.subscriptionDay', '>=', $dateStart)
            ->where('deliveryChargeSMS.subscriptionDay', '<', $dateEnd)
            ->whereNull('deliveryChargeSMS.id_ClickId')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();


        $res3 = DB::connection('old_db')
            ->table('unsibscribeDeliverySMS')
            ->select(DB::raw("
                'psms' AS flowType,
                'sb' AS subscriptionType,
                service.name AS realServiceName,
                messageStatus.status AS statusId,
                unsibscribeDeliverySMS.msisdn,
                operators.code AS operatorCode,
                unsibscribeDeliverySMS.subscriptionDay,
                userFlag.uniqueId,
                unsibscribeDeliverySMS.unsubscribeTime AS unsubscribeTime,
                clickids.aff_pid AS affFlow,
                clickids.affiliate_id AS affiliateId,
                clickids.company_id AS companyId,
                clickids.sub1,
                clickids.sub2,
                clickids.sub3,
                'true' AS dataWithCkickId,
                service.name AS realServiceName,
                clickids.os
            "))
            ->join('operators', 'unsibscribeDeliverySMS.operatorCode', '=', 'operators.id')
            ->join('userFlag', 'unsibscribeDeliverySMS.userFlag_Id', '=', 'userFlag.id')
            ->join('messageStatus', 'unsibscribeDeliverySMS.contentMessageStatus', '=', 'messageStatus.id')
            ->join('clickids', 'unsibscribeDeliverySMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'unsibscribeDeliverySMS.service_id', '=', 'service.id')
            ->where('unsibscribeDeliverySMS.subscriptionDay', '>=', $dateStart)
            ->where('unsibscribeDeliverySMS.subscriptionDay', '<', $dateEnd)
            ->whereNotNull('unsibscribeDeliverySMS.id_ClickId')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();

        $res4 = DB::connection('old_db')
            ->table('unsibscribeDeliverySMS')
            ->select(DB::raw("
                'psms' AS flowType,
                'sb' AS subscriptionType,
                messageStatus.status AS statusId,
                service.name AS serviceName,
                unsibscribeDeliverySMS.msisdn,
                operators.code AS operatorCode,
                unsibscribeDeliverySMS.subscriptionDay,
                'NULL' AS uniqueId,
                '' AS unsubscribeTime,
                'false' AS dataWithCkickId,
                service.name AS realServiceName,
                'unknown' AS os
            "))
            ->join('operators', 'unsibscribeDeliverySMS.operatorCode', '=', 'operators.id')
            ->join('userFlag', 'unsibscribeDeliverySMS.userFlag_Id', '=', 'userFlag.id')
            ->join('messageStatus', 'unsibscribeDeliverySMS.contentMessageStatus', '=', 'messageStatus.id')
            ->join('service', 'unsibscribeDeliverySMS.service_id', '=', 'service.id')
            ->where('unsibscribeDeliverySMS.subscriptionDay', '>=', $dateStart)
            ->where('unsibscribeDeliverySMS.subscriptionDay', '<', $dateEnd)
            ->whereNull('unsibscribeDeliverySMS.id_ClickId')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();

        // Об'єднання результатів обох запитів
        return array_merge($res1, $res2, $res3, $res4);

    }


    /**
     * @param $dateStart
     * @param $dateEnd
     * @param $partnerId
     * @param $pubId
     * @param $companyId
     * @param $group_by
     * @return array
     */
    public function loadAllSmsSubscribeAdminSbsOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')
            ->table('deliveryChargeSMS')
            ->select(DB::raw('
            date(deliveryChargeSMS.subscriptionDay) AS dateName,
            TIME_FORMAT(deliveryChargeSMS.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            clickids.affiliate_id as affiliateId,
            clickids.aff_pid as affFlow,
            clickids.company_id as companyId,
            service.name as realServiceName,
            clickids.is_api as isApi,
            COUNT(deliveryChargeSMS.id) AS leads,
            SUM(clickids.rate) AS profit'
            ))
            ->join('operators', 'deliveryChargeSMS.operatorCode', '=', 'operators.id')
            ->join('clickids', 'deliveryChargeSMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('deliveryChargeSMS.subscriptionDay', '>', $dateStart)
            ->where('deliveryChargeSMS.subscriptionDay', '<', $dateEnd)
            ->whereNotNull('deliveryChargeSMS.id_ClickId');

        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllSmsSubscribeAdminSbsOldUnsub($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array {
        $query = DB::connection('old_db')
            ->table('unsibscribeDeliverySMS')
            ->select(DB::raw('
            date(unsibscribeDeliverySMS.subscriptionDay) AS dateName,
            TIME_FORMAT(unsibscribeDeliverySMS.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            clickids.affiliate_id as affiliateId,
            clickids.aff_pid as affFlow,
            clickids.company_id as companyId,
            service.name as realServiceName,
            clickids.is_api as isApi,
            COUNT(unsibscribeDeliverySMS.id) AS leads,
            SUM(clickids.rate) AS profit'
            ))
            ->join('operators', 'unsibscribeDeliverySMS.operatorCode', '=', 'operators.id')
            ->join('clickids', 'unsibscribeDeliverySMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'unsibscribeDeliverySMS.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('unsibscribeDeliverySMS.subscriptionDay', '>', $dateStart)
            ->where('unsibscribeDeliverySMS.subscriptionDay', '<', $dateEnd)
            ->whereNotNull('unsibscribeDeliverySMS.id_ClickId');

        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @param $partnerId
     * @param $pubId
     * @param $companyId
     * @param $group_by
     * @return array
     */
    /**
     * Covers every sbs subscription regardless of click attribution — both real clicks
     * and the id_click_id=1 sentinel ("no real click") row, merged via leftJoin instead
     * of running as two separate INNER-JOIN queries (loadAllSmsSubscribeAdminSbs +
     * loadAllSmsSubscribeAdminClickIdNullSub, since removed) and array_merge()-ing them.
     */
    public function loadAllSmsSubscribeAdminSbs($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by, $operatorCode): array
    {
        $query = DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
            date(click_ids.register_time) AS dateName,
            TIME_FORMAT(click_ids.register_time, "%H:00") as timeName,
            operators.code as operatorCode,
            click_ids.partner_id as affiliateId,
            click_ids.pub_id as affFlow,
            click_ids.company_id as companyId,
            services.name as realServiceName,
            click_ids.is_api as isApi,
            COUNT(distinct click_ids.binom_click_id) AS leads,
            SUM(click_ids.rate) AS profit,
            services.short_name as short_service_name'
            ))
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->leftJoin('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('click_ids.register_time', '>', $dateStart)
            ->where('click_ids.register_time', '<', $dateEnd);


        return $this->extracted($partnerId, $query, $pubId, $companyId, $group_by, $operatorCode);
    }

    public function loadAllSmsSubscribeAdminClickIdNullSubOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')
            ->table('deliveryChargeSMS')
            ->select(DB::raw('
            date(deliveryChargeSMS.subscriptionDay) AS dateName,
            TIME_FORMAT(deliveryChargeSMS.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            111 as affiliateId,
            111 as affFlow,
            20 as companyId,
            service.name as realServiceName,
            0 as isApi,
            COUNT(deliveryChargeSMS.id) AS leads,
            0 AS profit'
            ))
            ->join('operators', 'deliveryChargeSMS.operatorCode', '=', 'operators.id')
            ->join('clickids', 'deliveryChargeSMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('deliveryChargeSMS.subscriptionDay', '>', $dateStart)
            ->where('deliveryChargeSMS.subscriptionDay', '<', $dateEnd)
            ->whereNull('deliveryChargeSMS.id_ClickId');

        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllSmsSubscribeAdminClickIdNullSubOldUnsub($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')
            ->table('unsibscribeDeliverySMS')
            ->select(DB::raw('
            date(unsibscribeDeliverySMS.subscriptionDay) AS dateName,
            TIME_FORMAT(unsibscribeDeliverySMS.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            111 as affiliateId,
            111 as affFlow,
            20 as companyId,
            service.name as realServiceName,
            0 as isApi,
            COUNT(unsibscribeDeliverySMS.id) AS leads,
            0 AS profit'
            ))
            ->join('operators', 'unsibscribeDeliverySMS.operatorCode', '=', 'operators.id')
            ->join('clickids', 'unsibscribeDeliverySMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'unsibscribeDeliverySMS.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('unsibscribeDeliverySMS.subscriptionDay', '>', $dateStart)
            ->where('unsibscribeDeliverySMS.subscriptionDay', '<', $dateEnd)
            ->whereNull('unsibscribeDeliverySMS.id_ClickId');

        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @param $partnerId
     * @param $pubId
     * @param $companyId
     * @param $group_by
     * @return array
     */
    public function loadAllSmsSubscribeAdminBinomSbs($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by, $operatorCode): array
    {
        $query = DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
            date(click_ids.register_time) AS dateName,
            TIME_FORMAT(click_ids.register_time, "%H:00") as timeName,
            operators.code as operatorCode,
            click_ids.partner_id as affiliateId,
            click_ids.pub_id as affFlow,
            click_ids.company_id as companyId,
            services.name as realServiceName,
            click_ids.is_api as isApi,
            COUNT(distinct click_ids.binom_click_id) AS leads,
            SUM(click_ids.rate) AS profit,
            services.short_name as short_service_name'
            ))
//            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('click_ids.register_time', '>', $dateStart)
            ->where('click_ids.register_time', '<', $dateEnd)
            ->where('delivery_charge_smses_sbs.id_click_id', '!=', 1)
            ->where('click_ids.disable_postback', '=', 0);
//            ->where('delivery_message_smses_sbs.id_message_type', '=', 2);
//            ->where('delivery_message_smses_sbs.amount', '!=', 0);


        return $this->extractedSub($partnerId, $query, $pubId, $companyId, $group_by, $operatorCode);
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @param $partnerId
     * @param $pubId
     * @param $companyId
     * @param $group_by
     * @return array
     */
    public function loadAllSmsSubscribeAdminBinomSbsOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')->table('deliveryChargeSMS')
            ->select(DB::raw('
            date(deliveryChargeSMS.subscriptionDay) AS dateName,
            TIME_FORMAT(deliveryChargeSMS.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            clickids.affiliate_id as affiliateId,
            clickids.aff_pid as affFlow,
            clickids.company_id as companyId,
            service.name as realServiceName,
            clickids.is_api as isApi,
            COUNT(distinct clickids.binom_click_id) AS leads,
            SUM(clickids.rate) AS profit,
            clickids.os as os'
            ))
            ->join('operators', 'deliveryChargeSMS.operatorCode', '=', 'operators.id')
            ->join('clickids', 'deliveryChargeSMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('deliveryChargeSMS.subscriptionDay', '>', $dateStart)
            ->where('deliveryChargeSMS.subscriptionDay', '<', $dateEnd)
            ->whereNotNull('deliveryChargeSMS.id_ClickId')
            ->where('clickids.disable_postback', '=', 0);



        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllSmsSubscribeAdminBinomSbsOldUnsub($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')->table('unsibscribeDeliverySMS')
            ->select(DB::raw('
            date(unsibscribeDeliverySMS.subscriptionDay) AS dateName,
            TIME_FORMAT(unsibscribeDeliverySMS.subscriptionDay, "%H:00") as timeName,
            operators.code as operatorCode,
            clickids.affiliate_id as affiliateId,
            clickids.aff_pid as affFlow,
            clickids.company_id as companyId,
            service.name as realServiceName,
            clickids.is_api as isApi,
            COUNT(distinct clickids.binom_click_id) AS leads,
            SUM(clickids.rate) AS profit,
            clickids.os as os'
            ))
            ->join('operators', 'unsibscribeDeliverySMS.operatorCode', '=', 'operators.id')
            ->join('clickids', 'unsibscribeDeliverySMS.id_ClickId', '=', 'clickids.id')
            ->join('service', 'unsibscribeDeliverySMS.service_id', '=', 'service.id')
            ->join('businessNumber', 'service.businessNumber_id', '=', 'businessNumber.id')
            ->where('unsibscribeDeliverySMS.subscriptionDay', '>', $dateStart)
            ->where('unsibscribeDeliverySMS.subscriptionDay', '<', $dateEnd)
            ->whereNotNull('unsibscribeDeliverySMS.id_ClickId')
            ->where('clickids.disable_postback', '=', 0);



        return $this->extractedOld($partnerId, $query, $pubId, $companyId, $group_by);
    }

    public function loadAllClickIdSbs($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::table('click_ids_log_temp')
            ->select(DB::raw('
           date(come_in_time) AS dateName,
          TIME_FORMAT(come_in_time, "%H:00") as timeName,
          partner_id as affiliateId,
          pub_id as pubId,
          company_id as companyId,
          is_api as isApi,
          os as os,
          COUNT(id) AS clicks'
            ))
            ->where('come_in_time', '>', $dateStart)
            ->where('come_in_time', '<', $dateEnd);


        if (!empty($partnerId)) {
            $query->whereIn('click_ids_log_temp.partner_id', $partnerId);
        }

        if (!empty($pubId)) {
            $query->whereIn('click_ids_log_temp.pub_id', $pubId);
        }

        if (!empty($companyId)) {
            $query->whereIn('click_ids_log_temp.company_id', $companyId);
        }

        if (!empty($group_by)) {
            $query->groupBy($group_by);
        }

        return $query->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function loadAllClickIdSbsOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array
    {
        $query = DB::connection('old_db')
            ->table('click_ids_log_temp')
            ->select(DB::raw('
           date(come_in) AS dateName,
          TIME_FORMAT(come_in, "%H:00") as timeName,
          affiliate_id as affiliateId,
          aff_pid as pubId,
          company_id as companyId,
          is_api as isApi,
          os as os,
          COUNT(id) AS clicks'
            ))
            ->where('come_in', '>', $dateStart)
            ->where('come_in', '<', $dateEnd);


        if (!empty($partnerId)) {
            $query->whereIn('click_ids_log_temp.affiliate_id', $partnerId);
        }

        if (!empty($pubId)) {
            $query->whereIn('click_ids_log_temp.aff_pid', $pubId);
        }

        if (!empty($companyId)) {
            $query->whereIn('click_ids_log_temp.company_id', $companyId);
        }

        if (!empty($group_by)) {
            $query->groupBy($group_by);
        }

        $query->groupBy(DB::raw('
            date(come_in),
            TIME_FORMAT(come_in, "%H:00"),
            affiliate_id,
            aff_pid,
            company_id,
            is_api,
            os
        '));

        return $query->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $sessionId
     * @return mixed
     */
    public function getSUbBySessionService($sessionId): mixed
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('delivery_charge_smses_sbs.session_id', '=', $sessionId)
//            ->where('delivery_charge_smses_sbs.id_service', '!=', $serviceId)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    // === getRawSubscriptionDataNew + extractedRawData/fetchAsArray/findRevShareForDate ===
    // Построчный raw-экспорт для /api/admin-raw-csv (см. скилл raw-data-csv-export).
    // fetchAsArray() дополнительно "нормализует" тариф/revshare под дату подписки —
    // см. комментарий там же.
    public function getRawSubscriptionDataNew($data): array
    {

        $query = DB::table('delivery_charge_smses_sbs')
            ->select(DB::raw('
                "Techlab" as aggregator,
                delivery_charge_smses_sbs.session_id,
                delivery_charge_smses_sbs.msisdn,
                CONCAT("GR - ", operators.name) as operator_name,
                DATE_FORMAT(delivery_charge_smses_sbs.subscription_time, "%d.%m.%Y %H:%i:%s") as subscription_time,
                "" as rebill_time,
                DATE_FORMAT(delivery_charge_smses_sbs.unsubscription_time, "%d.%m.%Y %H:%i:%s") as unsubscription_time,
                services.name as short_service_name,
                "sbs" as subscription_type,
                CONCAT(CASE WHEN message_statuses.status = 4 THEN 1 ELSE 0 END, "") as status,
                message_statuses.status_text,
                click_ids.partner_id,
                click_ids.pub_id,
                click_ids.company_id,
                click_ids.sub_1,
                click_ids.sub_2,
                click_ids.sub_3,
                click_ids.rate,
                click_ids.is_api,
                click_ids.disable_postback,
                click_ids.os,
                1 as is_subscription,
                COALESCE(REPLACE(delivery_message_smses_sbs.amount, ".", ","), 0) AS tariff,
                operators.revshare as revshare,
                operators.code as operator_code,
                delivery_charge_smses_sbs.subscription_time as subscription_time_raw
            '))
            ->leftJoin('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->leftJoin('message_statuses', 'delivery_message_smses_sbs.id_message_status', '=', 'message_statuses.id')
            ->leftJoin('message_types', 'delivery_message_smses_sbs.id_message_type', '=', 'message_types.id')
            ->leftJoin('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->leftJoin('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_sbs.subscription_time', '>=', $data['start'])
            ->where('delivery_charge_smses_sbs.subscription_time', '<', $data['end'])
            ->where('message_statuses.status', '!=', 1)
            ->where(function ($q) {
                $q->where('message_types.id', 2)
                    ->orWhereNull('delivery_message_smses_sbs.id');
            })
            ->groupBy('delivery_charge_smses_sbs.session_id');


        // This query joins click_ids (not click_ids_ot, extractedRawData()'s default) —
        // without explicit aliases, a non-empty partner_ids/affiliate_ids filter would
        // reference a table that's never joined here and fail with a SQL error.
        $query = $this->extractedRawData($query, $data, [
            'partner_id' => 'click_ids.partner_id',
            'affiliate_id' => 'click_ids.pub_id',
        ]);

        return $this->fetchAsArray($query, $data, $data['rev_share_data'] ?? []);

    }

    private function extractedRawData($query, array $data, array $aliases = [])
    {
        // Мапимо псевдоніми (aliases), якщо потрібно
        $partnerColumn = $aliases['partner_id'] ?? 'click_ids_ot.partner_id';
        $affiliateColumn = $aliases['affiliate_id'] ?? 'click_ids_ot.pub_id';
        $serviceColumn = $aliases['service_name'] ?? 'services.name';
        $operatorColumn = $aliases['operator_code'] ?? 'operators.code';

        if (!empty($data['partner_ids'])) {
            $query->whereIn($partnerColumn, $data['partner_ids']);
        }

        if (!empty($data['affiliate_ids'])) {
            $query->whereIn($affiliateColumn, $data['affiliate_ids']);
        }

        if (!empty($data['service_names'])) {
            $query->whereIn($serviceColumn, $data['service_names']);
        }

        if (!empty($data['operator_codes'])) {
            $query->whereIn($operatorColumn, $data['operator_codes']);
        }

        return $query;
    }

    /**
     * Постобработка построчного экспорта: подменяет числовые ID на человекочитаемые
     * имена (partner_id/company_id — по словарям из $data), а для успешных (status=1)
     * платных строк пересчитывает tariff/revshare под тот тариф, что реально действовал
     * на дату подписки (см. findRevShareForDate) — текущий тариф в конфиге мог с тех пор
     * измениться. Для неуспешных строк tariff/revshare обнуляются.
     */
    private function fetchAsArray($query, $data, array $revShareNormalized = []): array
    {
        $results = $query->get()
            ->map(fn($item) => (array) $item)
            ->toArray();

        foreach ($results as &$result) {
            if (isset($result['partner_id'], $data['partner_names'][$result['partner_id']])) {
                $result['partner_id'] = $data['partner_names'][$result['partner_id']];
            }
            if (isset($result['company_id'], $data['offer_names_api'][$result['company_id']])) {
                if ($result['is_api'] == 1) {
                    $result['company_id'] = $data['offer_names_api'][$result['company_id']];
                }
            }
            if (isset($result['company_id'], $data['offer_names_direct'][$result['company_id']])) {
                if ($result['is_api'] != 1) {
                    $result['company_id'] = $data['offer_names_direct'][$result['company_id']];
                }
            }

            if ((float) $result['tariff'] != 0) {
                if ($result['status'] != 1) {
                    $result['tariff']   = 0;
                    $result['revshare'] = 0;
                } elseif (!empty($revShareNormalized) && !empty($result['short_service_name']) && !empty($result['operator_code'])) {
                    $entry = $this->findRevShareForDate(
                        $revShareNormalized,
                        $result['short_service_name'],
                        (int) $result['operator_code'],
                        $result['subscription_time_raw'] ?? ''
                    );
                    if ($entry !== null) {
                        $result['tariff']   = $entry['tariff'] ?? $result['tariff'];
                        $vat                = (float) ($entry['vat'] ?? 0);
                        $percent            = (float) ($entry['percent'] ?? 0);
                        $result['revshare'] = $percent > 0
                            ? ((float) $result['tariff'] * $percent) / (100 + $vat)
                            : $result['revshare'];
                    }
                }
            }

            // Remove helper fields that should not appear in output
            unset($result['operator_code'], $result['subscription_time_raw']);

            $result['rate']     = str_replace('.', ',', $result['rate']);
            $result['tariff']   = str_replace('.', ',', $result['tariff']);
            $result['revshare'] = str_replace('.', ',', $result['revshare']);
        }

        return $results;
    }

    /**
     * Ищет период revshare (сервис+оператор), в который попадает дата подписки —
     * $revShareData[service][operatorCode] это список периодов с 'from'/'to' (любой
     * из них может быть пустым = открытый край). Нужно, т.к. тариф/процент revshare
     * менялся со временем, а исторические строки экспорта должны отражать тот тариф,
     * что действовал именно тогда, а не текущий.
     */
    private function findRevShareForDate(array $revShareData, string $service, int $operatorCode, string $date): ?array
    {
        $dateOnly = substr($date, 0, 10); // '2025-03-15 12:00:00' -> '2025-03-15'

        foreach ($revShareData[$service][$operatorCode] ?? [] as $period) {
            $fromOk = empty($period['from']) || $dateOnly >= $period['from'];
            $toOk   = empty($period['to']) || $dateOnly < $period['to'];

            if ($fromOk && $toOk) {
                return $period;
            }
        }

        return null;
    }

    public function getReportDataSubscription($start, $end, $filters = [])
    {
        // =============================
        // 1. revenue_entry
        // =============================
        $revenueEntry = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) AS dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(DISTINCT CASE
            WHEN delivery_message_smses_sbs.id_message_status = 1
            AND delivery_message_smses_sbs.id_message_type = 2
            THEN delivery_charge_smses_sbs.session_id END) as revenue_entry")
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 2. traffic_cost
        // =============================
        $trafficCost = DB::table('click_ids')
            ->selectRaw('DATE(delivery_charge_smses_sbs.subscription_time) AS dateName')
            ->selectRaw('delivery_charge_smses_sbs.id_operator_code')
            ->selectRaw('delivery_charge_smses_sbs.id_service')
            ->selectRaw("SUM(CASE WHEN click_ids.binom_click_id IS NOT NULL THEN click_ids.rate ELSE 0 END) as traffic_cost")
            ->join('delivery_charge_smses_sbs', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->whereBetween('delivery_charge_smses_sbs.subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 3. revenue_action
        // =============================
        $revenueAction1 = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) AS dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(CASE
            WHEN delivery_message_smses_sbs.id_message_status = 1
            AND delivery_message_smses_sbs.id_message_type = 2
            THEN delivery_charge_smses_sbs.session_id END) as revenue_action")
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

//        dd($revenueAction1->get());

        $revenueAction2 = DB::table('rebills')
            ->selectRaw('DATE(delivery_charge_smses_sbs.subscription_time) AS dateName')
            ->selectRaw('delivery_charge_smses_sbs.id_operator_code')
            ->selectRaw('delivery_charge_smses_sbs.id_service')
            ->selectRaw("COUNT(CASE
            WHEN rebills.id_message_status IN (5)
            THEN CONCAT(rebills.session_id, '-', DATE(rebills.rebill_time)) END) as revenue_action")
            ->leftJoin('delivery_charge_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'rebills.session_id')
            ->whereBetween('delivery_charge_smses_sbs.subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

//            dd($revenueAction2->get());

        $revenueAction = DB::table(function ($query) use ($revenueAction1, $revenueAction2) {
            $query->fromSub($revenueAction1->unionAll($revenueAction2), 'unioned')
                ->select('dateName', 'id_operator_code', 'id_service')
                ->selectRaw('SUM(revenue_action) as revenue_action')
                ->groupBy('dateName', 'id_operator_code', 'id_service');
        }, 'revenue_action');

        // =============================
        // 4. ongoing_eup
        // =============================
        $ongoingEUP1 = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) AS dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("SUM(CASE
            WHEN delivery_message_smses_sbs.id_message_status = 1
            AND delivery_message_smses_sbs.id_message_type = 2
            THEN 1 ELSE 0 END) as ongoing_eup")
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');


        $ongoingEUP2 = DB::table('rebills')
            ->selectRaw('DATE(rebills.rebill_time) AS dateName')
            ->selectRaw('delivery_charge_smses_sbs.id_operator_code')
            ->selectRaw('delivery_charge_smses_sbs.id_service')
            ->selectRaw("SUM(CASE WHEN rebills.id_message_status IN (5) THEN 1 ELSE 0 END) as ongoing_eup")
            ->join('delivery_charge_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'rebills.session_id')
            ->whereBetween('rebills.rebill_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');



        $ongoingEUP = DB::table(function ($query) use (
            $ongoingEUP1,
            $ongoingEUP2,
        ) {
            $query->fromSub(
                $ongoingEUP1
                    ->unionAll($ongoingEUP2),
                'unioned'
            )
                ->select('dateName', 'id_operator_code', 'id_service')
                ->selectRaw('SUM(ongoing_eup) as ongoing_eup')
                ->groupBy('dateName', 'id_operator_code', 'id_service');
        }, 'ongoing_eup');



//        dd($ongoingEUP->get());

        // =============================
        // 5. charged_entry
        // =============================
        $chargedEntry = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) as dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(DISTINCT CASE
            WHEN delivery_message_smses_sbs.id_message_status = 1
            AND delivery_message_smses_sbs.id_message_type = 2
            THEN delivery_charge_smses_sbs.session_id END) as charged_entry")
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 6. charged_sms_entry
        // =============================
        $chargedSmsEntry = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) as dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(CASE
            WHEN delivery_message_smses_sbs.id_message_status = 1
            AND delivery_message_smses_sbs.id_message_type = 2
            THEN delivery_charge_smses_sbs.session_id END) as charged_sms_entry")
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 7. billed_charge_entry
        // =============================
        $billedChargeEntry = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) as dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(DISTINCT CASE
            WHEN delivery_message_smses_sbs.id_message_status = 1
            AND delivery_message_smses_sbs.id_message_type = 2
            THEN delivery_charge_smses_sbs.session_id END) as billed_charge_entry")
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 8. lead_raw
        // =============================
        $leadRaw = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) as dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(DISTINCT CASE
            WHEN delivery_charge_smses_sbs.session_id IS NOT NULL
            THEN delivery_charge_smses_sbs.session_id END) as lead_raw")
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 9. lead_partners
        // =============================
        $leadPartners = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) as dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(DISTINCT CASE
            WHEN delivery_charge_smses_sbs.session_id IS NOT NULL
             AND click_ids.rate != 0
             AND click_ids.disable_postback = 0
            THEN click_ids.binom_click_id END) as lead_partners")
            ->join('click_ids', 'click_ids.id', '=', 'delivery_charge_smses_sbs.id_click_id')
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 10. unsubscribed_entry
        // =============================
        $unsubscribedEntry = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) as dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(DISTINCT CASE
            WHEN delivery_charge_smses_sbs.session_id IS NOT NULL
             AND DATE(delivery_charge_smses_sbs.unsubscription_time) = DATE(delivery_charge_smses_sbs.subscription_time)
             AND delivery_charge_smses_sbs.is_unsubscribed = 1
            THEN delivery_charge_smses_sbs.session_id END) as unsubscribed_entry")
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 11. unsubscribed_action
        // =============================
        $unsubscribedAction = DB::table('delivery_charge_smses_sbs')
            ->selectRaw('DATE(subscription_time) as dateName')
            ->selectRaw('id_operator_code')
            ->selectRaw('id_service')
            ->selectRaw("COUNT(DISTINCT CASE
            WHEN delivery_charge_smses_sbs.session_id IS NOT NULL
             AND delivery_charge_smses_sbs.is_unsubscribed = 1
            THEN delivery_charge_smses_sbs.session_id END) as unsubscribed_action")
            ->whereBetween('subscription_time', [$start, $end])
            ->groupBy('dateName', 'id_operator_code', 'id_service');

        // =============================
        // 12. baseDates
        // =============================
        $baseDates = DB::table(function ($q) use ($start, $end) {
            $deliveryDates = DB::table('delivery_charge_smses_sbs')
                ->selectRaw('DATE(subscription_time) AS dateName, id_operator_code, id_service')
                ->whereBetween('subscription_time', [$start, $end]);

            $rebillDates = DB::table('rebills')
                ->selectRaw('DATE(rebills.rebill_time) AS dateName, delivery_charge_smses_sbs.id_operator_code, delivery_charge_smses_sbs.id_service')
                ->join('delivery_charge_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'rebills.session_id')
                ->whereBetween('rebills.rebill_time', [$start, $end]);

            $q->fromSub($deliveryDates->union($rebillDates), 'dates');
        }, 'dates_base');

        $query = $baseDates
            ->leftJoinSub($revenueEntry, 'revenue_entry', fn($j) =>
            $j->on('dates_base.dateName', '=', 'revenue_entry.dateName')
                ->on('dates_base.id_operator_code', '=', 'revenue_entry.id_operator_code')
                ->on('dates_base.id_service', '=', 'revenue_entry.id_service'))
            ->leftJoinSub($trafficCost, 'traffic_cost', fn($j) =>
            $j->on('dates_base.dateName', '=', 'traffic_cost.dateName')
                ->on('dates_base.id_operator_code', '=', 'traffic_cost.id_operator_code')
                ->on('dates_base.id_service', '=', 'traffic_cost.id_service'))
            ->leftJoinSub($revenueAction, 'revenue_action', fn($j) =>
            $j->on('dates_base.dateName', '=', 'revenue_action.dateName')
                ->on('dates_base.id_operator_code', '=', 'revenue_action.id_operator_code')
                ->on('dates_base.id_service', '=', 'revenue_action.id_service'))
            ->leftJoinSub($ongoingEUP, 'ongoing_eup', fn($j) =>
            $j->on('dates_base.dateName', '=', 'ongoing_eup.dateName')
                ->on('dates_base.id_operator_code', '=', 'ongoing_eup.id_operator_code')
                ->on('dates_base.id_service', '=', 'ongoing_eup.id_service'))
            ->leftJoinSub($chargedEntry, 'charged_entry', fn($j) =>
            $j->on('dates_base.dateName', '=', 'charged_entry.dateName')
                ->on('dates_base.id_operator_code', '=', 'charged_entry.id_operator_code')
                ->on('dates_base.id_service', '=', 'charged_entry.id_service'))
            ->leftJoinSub($chargedSmsEntry, 'charged_sms_entry', fn($j) =>
            $j->on('dates_base.dateName', '=', 'charged_sms_entry.dateName')
                ->on('dates_base.id_operator_code', '=', 'charged_sms_entry.id_operator_code')
                ->on('dates_base.id_service', '=', 'charged_sms_entry.id_service'))
            ->leftJoinSub($billedChargeEntry, 'billed_charge_entry', fn($j) =>
            $j->on('dates_base.dateName', '=', 'billed_charge_entry.dateName')
                ->on('dates_base.id_operator_code', '=', 'billed_charge_entry.id_operator_code')
                ->on('dates_base.id_service', '=', 'billed_charge_entry.id_service'))
            ->leftJoinSub($leadRaw, 'lead_raw', fn($j) =>
            $j->on('dates_base.dateName', '=', 'lead_raw.dateName')
                ->on('dates_base.id_operator_code', '=', 'lead_raw.id_operator_code')
                ->on('dates_base.id_service', '=', 'lead_raw.id_service'))
            ->leftJoinSub($leadPartners, 'lead_partners', fn($j) =>
            $j->on('dates_base.dateName', '=', 'lead_partners.dateName')
                ->on('dates_base.id_operator_code', '=', 'lead_partners.id_operator_code')
                ->on('dates_base.id_service', '=', 'lead_partners.id_service'))
            ->leftJoinSub($unsubscribedEntry, 'unsubscribed_entry', fn($j) =>
            $j->on('dates_base.dateName', '=', 'unsubscribed_entry.dateName')
                ->on('dates_base.id_operator_code', '=', 'unsubscribed_entry.id_operator_code')
                ->on('dates_base.id_service', '=', 'unsubscribed_entry.id_service'))
            ->leftJoinSub($unsubscribedAction, 'unsubscribed_action', fn($j) =>
            $j->on('dates_base.dateName', '=', 'unsubscribed_action.dateName')
                ->on('dates_base.id_operator_code', '=', 'unsubscribed_action.id_operator_code')
                ->on('dates_base.id_service', '=', 'unsubscribed_action.id_service'))
            ->leftJoin('operators', 'dates_base.id_operator_code', '=', 'operators.id')
            ->leftJoin('services', 'dates_base.id_service', '=', 'services.id')
            ->selectRaw('dates_base.dateName')
            ->selectRaw('IFNULL(operators.code, 0) as operator_code')
            ->selectRaw('IFNULL(services.short_name, 0) as service_short_name')
            ->selectRaw('IFNULL(revenue_entry.revenue_entry, 0) as revenue_entry')
            ->selectRaw('IFNULL(traffic_cost.traffic_cost, 0) as traffic_cost')
            ->selectRaw('IFNULL(revenue_action.revenue_action, 0) as revenue_action')
            ->selectRaw('IFNULL(ongoing_eup.ongoing_eup, 0) as ongoing_eup')
            ->selectRaw('IFNULL(charged_entry.charged_entry, 0) as charged_entry')
            ->selectRaw('IFNULL(charged_sms_entry.charged_sms_entry, 0) as charged_sms_entry')
            ->selectRaw('IFNULL(billed_charge_entry.billed_charge_entry, 0) as billed_charge_entry')
            ->selectRaw('IFNULL(lead_raw.lead_raw, 0) as lead_raw')
            ->selectRaw('IFNULL(lead_partners.lead_partners, 0) as lead_partners')
            ->selectRaw('IFNULL(unsubscribed_entry.unsubscribed_entry, 0) as unsubscribed_entry')
            ->selectRaw('IFNULL(unsubscribed_action.unsubscribed_action, 0) as unsubscribed_action');

        // =============================
        // 14. фильтрация и возврат
        // =============================
        // Filters must be applied to the query builder before get(); the previous code
        // applied them to the already-materialized Collection, so they had no effect.
        // Only operator_codes/service_names are handled here — partner_ids/affiliate_ids/
        // offer_ids need click_ids, which isn't joined at this (date, operator, service)
        // aggregate grain (see skill report-daily-funnel).
        $query = $this->filtering($query, array_intersect_key($filters, array_flip(['operator_codes', 'service_names'])));

        $results = $query->get();

        return $results->map(fn($item) => (array) $item)->toArray();
    }
    private function filtering($builder, array $filters)
    {
        if (!empty($filters)) {
            foreach ($filters as $key => $value) {
                //skipping empty filter data
                if (!empty($value) && is_array($value)) {
                    switch ($key) {
                        case 'partner_ids':
                            $builder->whereIn('click_ids.partner_id', $value);
                            break;
                        case 'affiliate_ids':
                            $builder->whereIn('click_ids.pub_id', $value);
                            break;
                        case 'offer_ids':
                            $builder->whereIn('click_ids.company_id', $value);
                            break;
                        case 'service_names':
                            $builder->whereIn('services.short_name', $value);
                            break;
                        case 'operator_codes':
                            $builder->whereIn('operators.code', $value);
                            break;
                    }
                }
            }
        }
        return $builder;
    }

    public function getReportDataSubscriptionWithRebills(mixed $start, mixed $end, array $filters): array
    {
        // 1. Основные данные по подпискам
        $mainData = DB::table('delivery_charge_smses_sbs')
            ->select([
                DB::raw('DATE(delivery_charge_smses_sbs.subscription_time) AS dateName'),
                'operators.code AS operator_code',
                'services.short_name AS service_name',
                'click_ids.partner_id AS partner',
                'click_ids.pub_id AS aff',
                'click_ids.os AS os',
                'delivery_charge_smses_sbs.session_id',
                'click_ids.rate AS traffic_cost',
                'delivery_charge_smses_sbs.is_unsubscribed AS unsubscribed',
                DB::raw('DATE(delivery_charge_smses_sbs.unsubscription_time) AS unsubscription_date'),
            ])
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->leftJoin('click_ids', 'click_ids.id', '=', 'delivery_charge_smses_sbs.id_click_id')
            ->whereBetween('delivery_charge_smses_sbs.subscription_time', [$start, $end])
            ->groupBy('delivery_charge_smses_sbs.session_id');

        // применяем фильтры
        $mainData = $this->filtering($mainData, $filters)->get();

        $sessionIds = $mainData->pluck('session_id')->all();

        if (empty($sessionIds)) {
            return []; // если нет данных — сразу пустой массив
        }

        // 2. Ребиллы чарджи
        $rebills = DB::table('rebills')
            ->selectRaw('DATE(rebills.rebill_time) as dateName, session_id, 1 as charged_sms, 1 as billed_payout')
            ->whereIn('session_id', $sessionIds)
            ->whereIn('id_message_status', [5])
            ->get()
            ->groupBy('session_id');

        // 3. Чарджи по подпискам
        $successfulCharges = DB::table('delivery_charge_smses_sbs')
            ->select([
                'delivery_charge_smses_sbs.session_id'
            ])
            ->selectRaw("SUM(CASE
                WHEN delivery_message_smses_sbs.id_message_status = 1
                 AND delivery_message_smses_sbs.id_message_type = 2
                THEN 1 ELSE 0 END) as billed_payout")
            ->join('delivery_message_smses_sbs', 'delivery_charge_smses_sbs.session_id', '=', 'delivery_message_smses_sbs.session_id')
            ->whereIn('delivery_charge_smses_sbs.session_id', $sessionIds)
            ->groupBy('delivery_charge_smses_sbs.session_id')
            ->get()
            ->keyBy('session_id');

//        dd($rebillData->count());
        // 4. Формирование отчёта
        return $mainData->map(function ($item) use ($rebills, $successfulCharges) {
            $rebillData = $rebills[$item->session_id] ?? collect();
            $chargePayout = $successfulCharges[$item->session_id]->billed_payout ?? 0;

            $rebillsGrouped = $rebillData
                ->groupBy('dateName')
                ->map(function ($group, $date) {
                    return [
                        'dateName' => $date,
                        'charged_sms' => $group->count(),
                        'billed_payout' => $group->sum('billed_payout'),
                    ];
                })
                ->values()
                ->toArray();

            return [
                'dateName' => $item->dateName,
                'operator_code' => $item->operator_code,
                'service_name' => $item->service_name,
                'partner' => $item->partner,
                'aff' => $item->aff,
                'os' => $item->os,
                'leads' => 1,
                'traffic_cost' => $item->traffic_cost,
//                'charged_sms' => $rebillData->count(),
                'charged_sms' => $chargePayout,
                'billed_payout' => $chargePayout,
                'billed_charge' => 0, // зарезервировано под доп. метрику
                'session_id' => $item->session_id,
                'unsubscribed' => $item->unsubscribed,
                'unsubscription_date' => $item->unsubscription_date,
                'rebills' => $rebillsGrouped,
            ];
        })->values()->toArray();
    }


}
