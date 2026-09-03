<?php

namespace App\Repositories;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Три уровня click-данных: click_ids_log/click_ids_log_temp — сырой входящий клик
// (что реально пришло от партнёра), click_ids — обогащённая запись, создаваемая уже
// ПОСЛЕ подтверждённой подписки (см. ReportService::handleOptIn), с полями rate/
// disable_postback/is_pb_sent для партнёрского постбэка. hlr_table — отдельная
// сущность для /getLookupData (HLR/carrier-check лог, не связан с click-флоу напрямую).
class ClickIdRepository implements ClickIdRepositoryInterface
{
    /**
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
     * @return int
     */
    public function createClickIdLog($core_click_id, $binom_click_id, $aff_click_id, $affiliate_id, $pid, $source_id, $company_id, $sub1, $sub2, $sub3, $sub4, $sub5, $os = null, $idUserAgent=null): int
    {
        return DB::table('click_ids_log')->insertGetId([
            'core_click_id' => $core_click_id,
            'binom_click_id' => $binom_click_id,
            'partner_click_id' => $aff_click_id,
            'partner_id' => $affiliate_id,
            'pub_id' => $pid,
            'source_id' => $source_id ?? 'empty',
            'company_id' => $company_id,
//            'service' => $service,
            'come_in_time' => date("Y-m-d H:i:s"),
            'sub_1' => $sub1,
            'sub_2' => $sub2,
            'sub_3' => $sub3,
            'sub_4' => $sub4,
            'sub_5' => $sub5,
            'os'    => $os,
            'id_user_agent'    => $idUserAgent,
        ]);
    }

    public function createClickIdLogTemp($core_click_id, $binom_click_id, $aff_click_id, $affiliate_id, $pid, $source_id, $company_id, $sub1, $sub2, $sub3, $sub4, $sub5, $os = null, $idUserAgent=null): int
    {
        return DB::table('click_ids_log_temp')->insertGetId([
            'core_click_id' => $core_click_id,
            'binom_click_id' => $binom_click_id,
            'partner_click_id' => $aff_click_id,
            'partner_id' => $affiliate_id,
            'pub_id' => $pid,
            'source_id' => $source_id ?? 'empty',
            'company_id' => $company_id,
//            'service' => $service,
            'come_in_time' => date("Y-m-d H:i:s"),
            'sub_1' => $sub1,
            'sub_2' => $sub2,
            'sub_3' => $sub3,
            'sub_4' => $sub4,
            'sub_5' => $sub5,
            'os'    => $os,
            'id_user_agent'    => $idUserAgent,
        ]);
    }

    /**
     * @param $data
     * @return int
     */
    public function createClickIdAPI($data): int
    {
        return DB::table('click_ids_log')->insertGetId([
            'core_click_id' => $data['coreClickId'],
            'binom_click_id' => $data['binomClickId'],
            'partner_click_id' => $data['affiliateClickId'],
            'partner_id' => $data['partnerId'],
            'pub_id' => $data['affiliateId'],
            'company_id' => $data['platformLpId'],
//            'service' => $data['serviceName'],
            'come_in_time' => date("Y-m-d H:i:s"),
            'register_time' => date("Y-m-d H:i:s"),
            'sub_1' => $data['sub2'],
            'sub_2' => $data['sub3'],
            'sub_3' => $data['affiseLpId'],
            'sub_4' => 'Unknown',
            'sub_5' => 'Unknown',
            'is_api' => 1,
            'id_user_agent' => $data['id_user_agent']??null,
            'os' => $data['os'] ?? null,
            'click_type' => $data['clickType'] ?? 0
        ]);
    }

    public function createClickIdAPITemp($data): int
    {
        return DB::table('click_ids_log_temp')->insertGetId([
            'core_click_id' => $data['coreClickId'],
            'binom_click_id' => $data['binomClickId'],
            'partner_click_id' => $data['affiliateClickId'],
            'partner_id' => $data['partnerId'],
            'pub_id' => $data['affiliateId'],
            'company_id' => $data['platformLpId'],
//            'service' => $data['serviceName'],
            'come_in_time' => date("Y-m-d H:i:s"),
            'register_time' => date("Y-m-d H:i:s"),
            'sub_1' => $data['sub2'],
            'sub_2' => $data['sub3'],
            'sub_3' => $data['affiseLpId'],
            'sub_4' => 'Unknown',
            'sub_5' => 'Unknown',
            'is_api' => 1,
            'id_user_agent' => $data['id_user_agent']??null,
            'os' => $data['os'] ?? null,
            'click_type' => $data['clickType'] ?? 0
        ]);
    }

    /**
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
    public function createClickId($core_click_id, $binom_click_id, $partner_click_id, $partner_id, $pub_id, $source_id, $company_id, $come_in_time, $registerTime, $sub1, $sub2, $sub3, $sub4, $sub5, $sub6, $isApi, string $os, $idUserAgent=null): int
    {
        return DB::table('click_ids')->insertGetId([
            'core_click_id' => $core_click_id,
            'binom_click_id' => $binom_click_id,
            'partner_click_id' => $partner_click_id,
            'partner_id' => $partner_id,
            'pub_id' => $pub_id,
            'source_id' => $source_id,
            'company_id' => $company_id,
//            'service' => $service,
            'come_in_time' => $come_in_time,
            'register_time' => $registerTime,
            'sub_1' => $sub1,
            'sub_2' => $sub2,
            'sub_3' => $sub3,
            'sub_4' => $sub4,
            'sub_5' => $sub5,
            'sub_6' => $sub6,
            'is_api' => $isApi,
            'is_pb_sent' => 0,
            'rate' => 0,
            'disable_postback' => 0,
            'os'    => $os,
            'id_user_agent'    => $idUserAgent,
        ]);
    }

    // Почти дубликат createClickId() выше (те же поля/дефолты) — единственная разница
    // в типе параметра $os (без строгого typehint string).
    public function createClickIdSub($core_click_id, $binom_click_id, $partner_click_id, $partner_id, $pub_id, $source_id, $company_id, $come_in_time, $registerTime, $sub1, $sub2, $sub3, $sub4, $sub5, $sub6, $isApi,  $os, $idUserAgent=null): int
    {
        return DB::table('click_ids')->insertGetId([
            'core_click_id' => $core_click_id,
            'binom_click_id' => $binom_click_id,
            'partner_click_id' => $partner_click_id,
            'partner_id' => $partner_id,
            'pub_id' => $pub_id,
            'source_id' => $source_id,
            'company_id' => $company_id,
            'come_in_time' => $come_in_time,
            'register_time' => $registerTime,
            'sub_1' => $sub1,
            'sub_2' => $sub2,
            'sub_3' => $sub3,
            'sub_4' => $sub4,
            'sub_5' => $sub5,
            'sub_6' => $sub6,
            'is_api' => $isApi,
            'is_pb_sent' => 0,
            'rate' => 0,
            'disable_postback' => 0,
            'os'    => $os,
            'id_user_agent'    => $idUserAgent,
        ]);
    }

    /**
     * @param $coreClickId
     * @return array|null
     */
    public function getClickIdLog($coreClickId): ?array
    {
        return
            DB::table('click_ids_log')
                ->where('click_ids_log.core_click_id', '=', $coreClickId)
                ->get()
                ->map(function ($item) {
                    return json_decode(json_encode($item), true);
                })
                ->last();
    }

    /**
     * @param $rate
     * @param $lidId
     * @param $disablePostback
     * @return int
     */
    public function updateClickIdsRate($rate, $lidId, $disablePostback): int
    {
        return
            DB::table('click_ids')
                ->join('delivery_charge_smses_sbs', 'click_ids.id', '=', 'delivery_charge_smses_sbs.id_click_id')
                ->where('delivery_charge_smses_sbs.id', '=', $lidId)
                ->update([
                    'rate' => $rate,
                    'disable_postback' => $disablePostback,
                    'is_pb_sent' => 1
                ]);
    }

    // Байт-в-байт дубликат updateClickIdsRate() выше.
    public function updateClickIdsRateSub($rate, $lidId, $disablePostback): int
    {
        return
            DB::table('click_ids')
                ->join('delivery_charge_smses_sbs', 'click_ids.id', '=', 'delivery_charge_smses_sbs.id_click_id')
                ->where('delivery_charge_smses_sbs.id', '=', $lidId)
                ->update([
                    'rate' => $rate,
                    'disable_postback' => $disablePostback,
                    'is_pb_sent' => 1
                ]);
    }

    /**
     * @param $coreClickId
     * @return mixed
     */
    // Байт-в-байт дубликат getClickIdLog() выше.
    public function getClickIdFromLog($coreClickId): mixed
    {
        return DB::table('click_ids_log')
            ->where('click_ids_log.core_click_id', '=', $coreClickId)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    // Тоже байт-в-байт дубликат getClickIdLog()/getClickIdFromLog() — третья копия
    // одного и того же запроса под третьим именем.
    /**
     * @param $coreClickId
     * @return mixed
     */
    public function getClickData($coreClickId): mixed
    {
        return DB::table('click_ids_log')
            ->where('click_ids_log.core_click_id', '=', $coreClickId)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    public function getFakeClickId($pubId, $serviceName): ?array
    {
        return DB::table('click_ids_log')
            ->where('id', function ($query) use ($pubId, $serviceName) {
                $query->select(DB::raw('max(id)'))
                    ->from('click_ids_log')
                    ->where('pub_id', $pubId)
                    ->where('service', $serviceName);
            })
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    public function getFakeClickIdPartner($pubId): ?array
    {
        return
            DB::table('click_ids_log')
                ->where('id', function ($query) use ($pubId) {
                    $query->select(DB::raw('max(id)'))
                        ->from('click_ids_log')
                        ->where('partner_id', $pubId);
                })
                ->get()
                ->map(function ($item) {
                    return json_decode(json_encode($item), true);
                })
                ->last();
    }

    /**
     * @param $countDays
     * @return void
     */
    public function insertClickLogTemp($countDays): void
    {
        DB::table('click_ids_log_temp')
            ->insertUsing(
                   [
                    'id',
                    'core_click_id',
                    'binom_click_id',
                    'partner_click_id',
                    'partner_id',
                    'pub_id',
                    'source_id',
                    'company_id',
                    'service',
                    'come_in_time',
                    'register_time',
                    'local_time',
                    'sub_1',
                    'sub_2',
                    'sub_3',
                    'sub_4',
                    'sub_5',
                    'sub_6',
                    'is_api',
                    'is_button_click',
                    'created_at',
                    'updated_at'
                   ], function ($query) use ($countDays) {
                $query->from('click_ids_log')
                    ->whereRaw('click_ids_log.come_in_time > NOW() - INTERVAL ? DAY', [$countDays]);
            });
    }

    /**
     * @param $countDays
     * @return void
     */
    public function deleteClickLog($countDays): void
    {
        DB::table('click_ids_log')
            ->whereRaw('click_ids_log.come_in_time < NOW() - INTERVAL ? DAY', [$countDays])
            ->delete();
    }

    public function updateClickButton($clickid):void
    {
        DB::table('click_ids_log')
            ->where('core_click_id', '=', $clickid)
            ->update([
                'is_button_click' => 1,
            ]);
    }

    public function updateClickButtonApi($clickid):void
    {
        DB::table('click_ids_log')
            ->where('partner_click_id', '=', $clickid)
            ->update([
                'is_button_click' => 1,
            ]);
    }

    // click_ids_ot — легаси "_ot" схема (не текущий click_ids), как и следующие два метода.
    public function checkPostBackByClickId($coreClickId):string
    {
        return DB::table('click_ids_ot')
            ->where('core_click_id', '=', $coreClickId)
            ->value('is_pb_sent');
    }

    public function loadResClickIdLog($dateStart, $dateEnd)
    {
        return DB::table('click_ids_log_temp')
            ->select(DB::raw('
            click_ids_log_temp.binom_click_id,
            click_ids_log_temp.partner_id,
            click_ids_log_temp.pub_id,
            click_ids_log_temp.company_id,
            click_ids_log_temp.is_api,
            click_ids_log_temp.come_in_time,
            click_ids_log_temp.os,
            click_ids_log_temp.sub_1,
            click_ids_log_temp.sub_2,
            click_ids_log_temp.sub_3,
            click_ids_log_temp.sub_4,
            click_ids_log_temp.sub_5,
            click_ids_log_temp.sub_6,
            click_ids_log_temp.local_time,
            "FI" as country'
            ))
            ->where('click_ids_log_temp.local_time', '>', $dateStart)
            ->where('click_ids_log_temp.local_time', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function updateOsClickId($clickIdId, $os): int
    {
        return DB::table('click_ids_ot')
            ->where('click_ids_ot.id', '=', $clickIdId)
            ->update([
                'click_ids_ot.os' => $os,
            ]);
    }

    /**
     * @param string $coreClickId
     * @param string $binomClickId
     * @param string $partnerClickId
     * @return bool
     */
    public function getDoubleConversion(string $coreClickId, string $binomClickId, string $partnerClickId): bool
    {
        return DB::table('click_ids_ot')
                ->where('core_click_id', $coreClickId)
                ->where('binom_click_id', $binomClickId)
                ->where('partner_click_id', $partnerClickId)
                ->count() >= 2;
    }

    public function loadResClickIdLogNew($dateStart, $dateEnd)
    {
        return DB::table('click_ids_log_temp')
            ->select(DB::raw('
            click_ids_log_temp.binom_click_id,
            click_ids_log_temp.partner_id,
            click_ids_log_temp.pub_id,
            click_ids_log_temp.company_id,
            click_ids_log_temp.is_api,
            click_ids_log_temp.come_in_time,
            click_ids_log_temp.os,
            click_ids_log_temp.sub_1,
            click_ids_log_temp.sub_2,
            click_ids_log_temp.sub_3,
            click_ids_log_temp.sub_4,
            click_ids_log_temp.sub_5,
            click_ids_log_temp.sub_6,
            click_ids_log_temp.local_time,
            "RO" as country'
            ))
            ->where('click_ids_log_temp.local_time', '>', $dateStart)
            ->where('click_ids_log_temp.local_time', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    public function loadResClickIdLogOld($dateStart, $dateEnd)
    {
        return DB::table('nth_cz.clickId_log')
            ->select(DB::raw('
            clickId_log.binom_click_id,
            clickId_log.aff_click_id as partner_id,
            clickId_log.aff_pid as pub_id,
            clickId_log.company_id,
            clickId_log.is_api,
            clickId_log.come_in as come_in_time,
            "" as os,
            clickId_log.sub1 as sub_1,
            clickId_log.sub2 as sub_2,
            clickId_log.sub3 as sub_3,
            clickId_log.sub4 as sub_4,
            clickId_log.sub5 as sub_5,
            clickId_log.site_id as sub_6,
            clickId_log.come_in as local_time,
            "RO" as country'
            ))
            ->where('nth_cz.clickId_log.come_in', '>', $dateStart)
            ->where('nth_cz.clickId_log.come_in', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    // Анти-фрод-проверка: сколько раз этот msisdn попадал в hlr_table начиная с
    // $hoursAgo — используется, чтобы отсечь номера с аномально частыми HLR-запросами
    // (порог >5 захардкожен внутри havingRaw).
    public function getCountInputMsisdn($hoursAgo, $msisdn)
    {
        return  DB::table('hlr_table')
//            ->select(DB::raw('
//           count(*)'
//            ))
            ->where('day_time', '>=', $hoursAgo)
            ->where('msisdn', '=', $msisdn)
//            ->where('service', '=', $service)
            ->groupBy('msisdn')
            ->havingRaw('count(msisdn) > ?', [5])
            ->count();
//            ->get()
//            ->map(function ($item) {
//                return json_decode(json_encode($item), true);
//            })
//            ->toArray();
    }

    public function createHlrTable($data): int
    {
        return DB::table('hlr_table')->insert($data);
    }

    // Агрегат для /getLookupData: status=1 → invalid, status=0 → success (как записано
    // в hlr_table — см. TMTAPI::saveCarrierToDB, где status приходит от TMT-ответа,
    // не путать с DN-кодами MediaPayPlus).
    public function loadHLRData($data)
    {

        $query = DB::table('hlr_table')
            ->select(
                DB::raw('DATE(day_time) as date'),
                'partner_id',
                'pub_id',
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS invalid'),
                DB::raw('SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS success')
            )
            ->whereBetween('day_time', [$data['start'], $data['end']]);

        if (!empty($data['partner_ids'])) {
            $query->whereIn('partner_id', $data['partner_ids']);
        }

        if (!empty($data['affiliate_ids'])) {
            $query->whereIn('pub_id', $data['affiliate_ids']);
        }


        $groupBy = ['date', 'partner_id', 'pub_id'];

        if (!empty($data['group_by'])) {
            $groupBy = array_merge($groupBy, $data['group_by']);
        }

        return $query
            ->groupBy($groupBy)
            ->orderBy('date', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'date' => $row->date,
                    'partner_id' => $row->partner_id,
                    'pub_id' => $row->pub_id,
                    'invalid' => (int) $row->invalid,
                    'success' => (int) $row->success,
                    'count' => (int) $row->count,
                ];
            })
            ->toArray();
    }

}
