<?php

namespace App\Repositories;

use App\Repositories\Interfaces\RebillRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Таблица rebills — одна строка на каждую попытку ежедневного ребилла (и на каждую
// DN-попытку в её рамках, включая фолбэк-цепочку 2.29→0.57, см. SubscribeService).
class RebillRepository implements RebillRepositoryInterface
{

    // Пишется дважды за цикл: синхронно в момент отправки MT (RebillService/
    // SubscribeService::sendFallbackAttempt) и при получении DN — обе строки нужны
    // для дедупликации по messageId в SubscribeService::smsDeliveryAction().
    public function createRebill($msisdn, $messageId, $sessionId, $messageStatusId, $amount, $time): int
    {
        return DB::table('rebills')->insertGetId([
            'msisdn' => $msisdn,
            'message_id' => $messageId,
            'session_id' => $sessionId,
            'id_message_status' => $messageStatusId,
            'amount' => $amount,
            'rebill_time' => $time,
        ]);
    }
    /**
     * @param $data
     * @return array
     */
    public function getRebilAdmin($data): array
    {
        return DB::table('rebills')
            ->select(DB::raw('
            message_id as messageId,
            msisdn as msisdn,
            session_id as sessionId,
            2 as messageStatus_Id,
            rebill_time as rebillTime,
            null as operatorCode_Id,
            null as userFlag_Id,
            null as clickId_Id'))
            ->where('session_id', '=', $data)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Похоже, нигде не вызывается (не найдено активных вызовов в кодовой базе) —
    // возможно, легаси-отчёт. Не удаляю, только отмечаю.
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function getRebillDate($dateStart, $dateEnd): array
    {
        return DB::table('rebills')
            ->select(DB::raw('
            rebills.msisdn as msisdn,
            operators.code as operatorCode,
            delivery_charge_SMSes.subscription_time as subscriptionDay,
            rebills.rebill_time as rebillTime,
            delivery_charge_SMSes.id as uniqueId,
            click_ids.aff_pid as affFlow,
            click_ids.affiliate_id as affiliateId,
            click_ids.company_id as companyId,
            click_ids.sub_1 as sub1,
            click_ids.sub_2 as sub2,
            click_ids.sub_3 as sub3,
            "true" as dataWithCkickId,
            CASE WHEN rebills.id_message_status = 4 THEN 1 ELSE 0 END as statusId,
            "sb" as subscriptionType,
            "50" as billingPricePoint,
            0 as isRetry,
            rebills.rebill_time as SMSSendTime,
            services.name as realServiceName
            '))
            ->join('delivery_charge_SMSes', 'rebills.session_id', '=', 'delivery_charge_SMSes.session_id')
            ->join('click_ids', 'delivery_charge_SMSes.click_id_id', '=', 'click_ids.id')
            ->join('operators', 'delivery_charge_SMSes.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_SMSes.id_service', '=', 'services.id')
            ->where('rebills.rebill_time', '>', $dateStart)
            ->where('rebills.rebill_time', '<', $dateEnd)
            ->distinct()
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Вариант getRebillDate() для подписок БЕЗ клика (whereNull click_id_id) — тоже
    // не найдено активных вызовов.
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function getRebillDateService($dateStart, $dateEnd): array
    {
        return DB::table('rebills')
            ->select(DB::raw('
            rebills.msisdn as msisdn,
            operators.code as operatorCode,
            delivery_charge_SMSes.subscription_time as subscriptionDay,
            rebills.rebill_time as rebillTime,
            delivery_charge_SMSes.id as uniqueId,
            click_ids.aff_pid as affFlow,
            click_ids.affiliate_id as affiliateId,
            click_ids.company_id as companyId,
            click_ids.sub_1 as sub1,
            click_ids.sub_2 as sub2,
            click_ids.sub_3 as sub3,
            "false" as dataWithCkickId,
            CASE WHEN rebills.id_message_status = 4 THEN 1 ELSE 0 END as statusId,
            "sb" as subscriptionType,
            "50" as billingPricePoint,
            0 as isRetry,
            rebills.rebill_time as SMSSendTime,
            services.name as realServiceName
            '))
            ->join('delivery_charge_SMSes', 'rebills.session_id', '=', 'delivery_charge_SMSes.session_id')
            ->join('click_ids', 'delivery_charge_SMSes.click_id_id', '=', 'click_ids.id')
            ->join('operators', 'delivery_charge_SMSes.id_operator_code', '=', 'operators.id')
            ->join('services', 'delivery_charge_SMSes.id_service', '=', 'services.id')
            ->where('rebill_time', '>', $dateStart)
            ->where('rebill_time', '<', $dateEnd)
            ->whereNull('delivery_charge_SMSes.click_id_id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Не найдено активных вызовов. Магический маппинг статуса 3→4/иначе→15 не
    // соответствует реальным DN-кодам MediaPayPlus (0-5) — похоже на легаси NTH-логику.
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function getRebillDateForAdmin($dateStart, $dateEnd): array
    {
        return DB::table('rebills')
            ->select(DB::raw('
            session_id as sessionId,
            CASE WHEN rebills.id_message_status = 3 THEN 4 ELSE 15 END as messageStatus_Id,
            rebill_time as rebillTime,
            1 as user_price
            '))
            ->where('rebill_time', '>', $dateStart)
            ->where('rebill_time', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Читает из отдельного 'old_db' коннекшена (nth_cz.* — старая NTH-схема).
    // Вызывается из StatisticService (getReportDailyData) — активный, не мёртвый код.
    public function getRebillDateForAdminOld($dateStart, $dateEnd): array
    {
        return DB::connection('old_db')
            ->table('nth_cz.rebill_ro')
            ->select(DB::raw('
            sessionId as session_id,
            messageId as message_id,
            messageStatus.status,
            rebillTime as rebill_time,
            rebillTime as local_time
            '))
            ->join('nth_cz.messageStatus', 'nth_cz.rebill_ro.messageStatus_Id', '=', 'nth_cz.messageStatus.id')
            ->where('rebillTime', '>', $dateStart)
            ->where('rebillTime', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Есть ли вообще строка rebills для этой сессии — используется в
    // SubscribeService::smsDeliveryAction() чтобы понять, ребилл это или первая
    // подписка (иначе пишем в delivery_message_smses_sbs).
    public function getRebillId(string $sessionId): int|null
    {
        return DB::table('rebills')
            ->where('session_id', '=', $sessionId)
            ->value('id');
    }

    // Не найдено активных вызовов — похоже на мёртвый код (закомментированное
    // обновление rebill_time намекает на незавершённую доработку).
    public function updateStatusRebill($rebillId, $messageStatusesId): bool
    {
        return DB::table('rebills')
            ->where('rebills.id', '=', $rebillId)
            ->update([
                'id_message_status' => $messageStatusesId,
//                'rebill_time' => date("Y-m-d H:i:s")
            ]);
    }

    // Построчный CSV-экспорт ребиллов для /api/admin-raw-csv (StatisticService).
    // Фильтр id_message_status=2 — под этот код статуса стоит перепроверить смысл
    // перед использованием: не совпадает с обычными DN-кодами 0-5 из docs/mediapayplus-api.md.
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllRebillCSV($dateStart, $dateEnd): array
    {
        $res = DB::table('rebills')
            ->join('delivery_charge_smses_sbs', 'rebills.session_id', '=', 'delivery_charge_smses_sbs.session_id')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->join('user_flags', 'delivery_charge_smses_sbs.id_user_flag', '=', 'user_flags.id')
            ->join('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
//            ->join('message_statuses', 'rebills.id_message_status', '=', 'message_statuses.id')
            ->select(
                'services.name as realServiceName',
                'delivery_charge_smses_sbs.msisdn',
                'operators.code as operatorCode',
                'delivery_charge_smses_sbs.subscription_time as subscriptionDay',
                'rebills.rebill_time as rebillTime',
                'user_flags.unique_id as uniqueId',
                'click_ids.pub_id as affFlow',
                'click_ids.partner_id as affiliateId',
                'click_ids.company_id as companyId',
                'click_ids.sub_1 as sub1',
                'click_ids.sub_2 as sub2',
                'click_ids.sub_3 as sub3',
                'click_ids.os',
                'click_ids.id',
                DB::raw("
                'true' as dataWithCkickId,
                'psms' as flowType,
                '' as statusText,
                CASE WHEN rebills.id_message_status = 2 THEN 2 ELSE 0 END as statusId,
                COALESCE(REPLACE(rebills.amount, '.', ','), 0) AS amount,
                click_ids.disable_postback as disablePostback
                "))
            ->where('rebills.rebill_time', '>=', $dateStart)
            ->where('rebills.rebill_time', '<', $dateEnd)
            ->where('rebills.id_message_status', '=', 2)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();


        return $res;
    }

    // Вызов закомментирован в StatisticService — фактически мёртвый код (легаси
    // old_db-версия loadAllRebillCSV()).
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllRebillCSVOld($dateStart, $dateEnd): array
    {
        $res1 = DB::connection('old_db')->table('rebill')
            ->select('service.name as realServiceName',
                'rebill.msisdn',
                'operators.code as operatorCode',
                'deliveryChargeSMS_rs.subscriptionDay as subscriptionDay',
                'rebill.rebillTime as rebillTime',
                'userFlag.uniqueId as uniqueId',
                'clickids.aff_pid as affFlow',
                'clickids.affiliate_id as affiliateId',
                'clickids.company_id as companyId',
                'clickids.sub1 as sub1',
                'clickids.sub2 as sub2',
                'clickids.sub3 as sub3',
                DB::raw("'true' as dataWithCkickId"))
            ->join('operators', 'rebill.operatorCode_Id', '=', 'operators.id')
            ->join('deliveryChargeSMS_rs', 'rebill.sessionId', '=', 'deliveryChargeSMS_rs.sessionId')
            ->join('userFlag', 'rebill.userFlag_Id', '=', 'userFlag.id')
            ->join('clickids', 'deliveryChargeSMS_rs.clickId_id', '=', 'clickids.id')
            ->join('service', 'deliveryChargeSMS_rs.service_id', '=', 'service.id')
            ->whereIn('rebill.messageStatus_Id', [4, 25, 26])
            ->where('rebill.rebillTime', '>=', $dateStart)
            ->where('rebill.rebillTime', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();

        $res2 = DB::connection('old_db')->table('rebill')
            ->select(
                'service.name as realServiceName',
                'rebill.msisdn',
                'operators.code as operatorCode',
                'deliveryChargeSMS_rs.subscriptionDay as subscriptionDay',
                'rebill.rebillTime as rebillTime',
                'userFlag.uniqueId as uniqueId',
                DB::raw("'false' as dataWithCkickId"))
            ->join('operators', 'rebill.operatorCode_Id', '=', 'operators.id')
            ->join('deliveryChargeSMS_rs', 'rebill.sessionId', '=', 'deliveryChargeSMS_rs.sessionId')
            ->join('userFlag', 'rebill.userFlag_Id', '=', 'userFlag.id')
            ->join('service', 'deliveryChargeSMS_rs.service_id', '=', 'service.id')
            ->whereIn('rebill.messageStatus_Id', [4, 25, 26])
            ->where('rebill.rebillTime', '>=', $dateStart)
            ->where('rebill.rebillTime', '<', $dateEnd)
            ->whereNull('deliveryChargeSMS_rs.clickId_id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();

        return array_merge($res1, $res2);
    }

    public function getRawRebillDataNew($data): array
    {
        $query = DB::table('rebills')
            ->join('delivery_charge_smses_sbs', 'rebills.session_id', '=', 'delivery_charge_smses_sbs.session_id')
            ->join('operators', 'delivery_charge_smses_sbs.id_operator_code', '=', 'operators.id')
            ->leftJoin('click_ids', 'delivery_charge_smses_sbs.id_click_id', '=', 'click_ids.id')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->join('message_statuses', 'rebills.id_message_status', '=', 'message_statuses.id')
            ->select(DB::raw('
                "Techlab" as aggregator,
                delivery_charge_smses_sbs.session_id,
                delivery_charge_smses_sbs.msisdn,
                CONCAT("GR - ", operators.name) as operator_name,
                DATE_FORMAT(delivery_charge_smses_sbs.subscription_time, "%d.%m.%Y %H:%i:%s") as subscription_time,
                DATE_FORMAT(rebills.rebill_time, "%d.%m.%Y %H:%i:%s") as rebill_time,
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
                0 as rate,
                click_ids.is_api,
                click_ids.disable_postback,
                click_ids.os,
                0 as is_subscription,
                COALESCE(REPLACE(rebills.amount, ".", ","), 0) AS tariff,
                operators.revshare as revshare,
                operators.code as operator_code,
                delivery_charge_smses_sbs.subscription_time as subscription_time_raw
            '))
            ->where('rebills.id_message_status', '=', 4)
            ->where('rebills.rebill_time', '>=', $data['start'])
            ->where('rebills.rebill_time', '<', $data['end']);


        // This query joins click_ids (not click_ids_ot, extractedRawData()'s default) —
        // without explicit aliases, a non-empty partner_ids/affiliate_ids filter would
        // reference a table that's never joined here and fail with a SQL error.
        $query = $this->extractedRawData($query, $data, [
            'partner_id' => 'click_ids.partner_id',
            'affiliate_id' => 'click_ids.pub_id',
        ]);

        return $this->fetchAsArray($query, $data, $data['rev_share_data'] ?? []);

    }

    // Общий хелпер фильтрации для raw-экспортов (partner/affiliate/service/operator) —
    // колонки задаются через $aliases, т.к. разные запросы джойнят click_ids под
    // разными именами/алиасами (click_ids vs click_ids_ot).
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
    // История попыток за СЕГОДНЯШНИЙ день ребилла (DATE(rebill_time) = сегодня) —
    // именно этот scope нужен SubscribeService для дедупликации и подсчёта каскада
    // фолбэков; попытки прошлых дней не учитываются (завтра каскад начинается заново).
    public function getMessageId($sessionId): mixed
    {
        return DB::table('rebills')
            ->where('session_id', $sessionId)
            ->whereRaw(
                'DATE(rebill_time) = (SELECT DATE(MAX(rebill_time)) FROM rebills WHERE session_id = ?)',
                [$sessionId]
            )
            ->orderByDesc('rebill_time')
            ->get()
            ->map(fn ($item) => json_decode(json_encode($item), true));
    }

    // Сумма подтверждённых (id_message_status=4, DELIVERED) списаний за календарный
    // месяц — используется MonthlyBillingCapTrait для проверки EETT-кап (27.48€).
    public function getMonthlyChargedTotal(string $sessionId, string $monthStart, string $monthEnd): float
    {
        return (float) DB::table('rebills')
            ->where('session_id', $sessionId)
            ->where('id_message_status', 4)
            ->whereBetween('rebill_time', [$monthStart, $monthEnd])
            ->sum('amount');
    }
}
