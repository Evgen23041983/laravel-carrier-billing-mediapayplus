<?php

namespace App\Repositories;

use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Методы с суффиксом *Sub/*Sbs — активный MediaPayPlus-флоу (delivery_message_smses_sbs);
// без суффикса/с _ot — легаси-схема (delivery_message_smses_ot), нигде в текущем
// подписочном флоу не используется.
class DeliveryMessageSMSRepository implements DeliveryMessageSMSRepositoryInterface
{
    /**
     * @param $messageId
     * @param $sessionId
     * @param $messageStatusId
     * @param $messageTypesId
     * @param $time
     * @return bool
     */
    public function createDeliveryMessageSMS($messageId, $sessionId, $messageStatusId, $messageTypesId, $time): bool
    {
        return DB::table('delivery_message_smses_ot')->insert([
            'message_id' => $messageId,
            'session_id' => $sessionId,
            'id_message_status' => $messageStatusId,
            'id_message_type' => $messageTypesId,
            'addition_time' => $time,
        ]);
    }

    // Пишется и на факт отправки, и на факт получения DN (см. SubscribeService::
    // smsDeliveryAction/sendFallbackAttempt) — каждая строка соответствует одной
    // попытке платного MT (первичной или фолбэк).
    public function createDeliveryMessageSMSSub($messageId, $sessionId, $messageStatusId, $messageTypesId, $time, $amount, $welcome_charge): bool
    {
        return DB::table('delivery_message_smses_sbs')->insert([
            'message_id' => $messageId,
            'session_id' => $sessionId,
            'id_message_status' => $messageStatusId,
            'id_message_type' => $messageTypesId,
            'addition_time' => $time,
            'amount' => $amount,
            'welcome_charge' => $welcome_charge
        ]);
    }


    /**
     * @param $sessionId
     * @param $idMessageStatus
     * @return mixed
     */
    public function getSessionCancelled($sessionId, $idMessageStatus): mixed
    {
        return DB::table('delivery_message_SMSes')
            ->where('session_id', '=', $sessionId)
            ->where('id_message_status', '=', 6)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadOTResMessageChargeSMS($dateStart, $dateEnd): array
    {
        return DB::table('delivery_message_smses_ot')
            ->select(DB::raw('
            delivery_message_smses_ot.session_id,
            delivery_message_smses_ot.message_id,
            message_statuses.status,
            delivery_message_smses_ot.id_message_type,
            delivery_message_smses_ot.addition_time,
            delivery_message_smses_ot.local_time'
            ))
            ->join('message_statuses', 'delivery_message_smses_ot.id_message_status', '=', 'message_statuses.id')
            ->where('local_time', '>', $dateStart)
            ->where('local_time', '<', $dateEnd)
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
    public function loadOTResMessageChargeSMSOld($dateStart, $dateEnd): array
    {
        return DB::table('nth_cz.deliveryMessageSMS_ro_ot')
            ->select(DB::raw('
            nth_cz.deliveryMessageSMS_ro_ot.sessionId as sessionId,
            nth_cz.messageStatus.id as messageStatus_id,
            nth_cz.deliveryMessageSMS_ro_ot.messageType_id as messageType_id,
            nth_cz.deliveryMessageSMS_ro_ot.addDay as addDay,
            "6" as user_price'
            ))
            ->join('nth_cz.messageStatus', 'nth_cz.deliveryMessageSMS_ro_ot.messageStatus_id', '=', 'messageStatus.id')
            ->where('addDay', '>', $dateStart)
            ->where('addDay', '<', $dateEnd)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $sessionId
     * @param $messageId
     * @return mixed
     */
    public function getDeliveryMessageSMS($sessionId, $messageId): mixed
    {

        return DB::table('delivery_message_smses_ot')
            ->where('delivery_message_smses_ot.session_id', '=', $sessionId)
            ->where('delivery_message_smses_ot.message_id', '=', $messageId)
            ->select('delivery_message_smses_ot.id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    /**
     * @param $messageStatus
     * @return mixed|null
     */
    public function getMessageStatusId($messageStatus): mixed
    {
        return DB::table('message_statuses')
            ->where('message_statuses.status', '=', $messageStatus)
            ->value('id');
    }

    /**
     * @param $deliveryMessageSMSId
     * @param $messageStatusesId
     * @return int
     */
    public function updateDeliveryMessageSMS($deliveryMessageSMSId, $messageStatusesId) : int
    {
        return DB::table('delivery_message_smses_ot')
            ->where('delivery_message_smses_ot.id', '=', $deliveryMessageSMSId)
            ->update([
                'id_message_status' => $messageStatusesId,
            ]);
    }

    public function getOperatorTypeId(mixed $sessionId)
    {
        return DB::table('delivery_message_smses_ot')
            ->join('delivery_charge_smses_ot', 'delivery_charge_smses_ot.session_id', '=', 'delivery_message_smses_ot.session_id')
            ->where('delivery_message_smses_ot.session_id', '=', $sessionId)
            ->value('id_operator_type');
    }

    /**
     * @param $sessionId
     * @param $messageId
     * @return mixed
     */
    public function getDeliveryMessageSmsSbs($sessionId, $messageId): mixed
    {
        return DB::table('delivery_message_smses_sbs')
            ->where('delivery_message_smses_sbs.session_id', '=', $sessionId)
            ->where('delivery_message_smses_sbs.message_id', '=', $messageId)
            ->value('id');
    }

    public function updateDeliveryMessageSmsSbs($deliveryMessageSMSId, $messageStatusesId) : int
    {
        return DB::table('delivery_message_smses_sbs')
            ->where('delivery_message_smses_sbs.id', '=', $deliveryMessageSMSId)
            ->update([
                'id_message_status' => $messageStatusesId,
            ]);
    }

    // Вся история попыток по сессии (не ограничена сегодняшним днём, в отличие от
    // RebillRepository::getMessageId()) — используется SubscribeService для дедупликации
    // по messageId и для определения тарифа конкретной попытки (2.29 vs 0.57).
    public function getMessageId($sessionId): mixed
    {
        return DB::table('delivery_message_smses_sbs')
            ->where('delivery_message_smses_sbs.session_id', '=', $sessionId)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            });
    }

    // Сумма подтверждённых (id_message_status=4) списаний за месяц для ПЕРВИЧНОЙ
    // подписки (не ребиллов) — вторая половина EETT-кап-проверки, см.
    // RebillRepository::getMonthlyChargedTotal() для ребилльной половины.
    public function getMonthlyChargedTotal(string $sessionId, string $monthStart, string $monthEnd): float
    {
        return (float) DB::table('delivery_message_smses_sbs')
            ->where('session_id', $sessionId)
            ->where('id_message_status', 4)
            ->whereBetween('addition_time', [$monthStart, $monthEnd])
            ->sum('amount');
    }

}
