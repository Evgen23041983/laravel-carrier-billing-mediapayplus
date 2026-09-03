<?php

namespace App\Repositories;

use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use Illuminate\Support\Facades\DB;

// session_click_ids — сессия, создаваемая на входе (PinSubscribeService::addNumber),
// ДО того как придёт реальный MO/DN. operator здесь — TMT-код (nwc), НЕ operators.code
// (см. предупреждение в OperatorRepository про несовпадение этих значений).
class SessionClickIdRepository implements SessionClickIdRepositoryInterface
{

    public function createSessionClickId($sessionId, $description, $click_id, $click_ids_log_id, $msisdn, $user_ip, $operator, $status, $service): int
    {
        return DB::table('session_click_ids')->insert([
            'session_id'  => $sessionId,
            'description' => $description,
            'click_id'    => $click_id,
            'click_ids_log_id' => $click_ids_log_id,
            'msisdn'     => $msisdn,
            'user_ip'    => $user_ip,
            'operator'   => $operator,
            'status'     => $status,
            'service'    => $service,
            'time'       => date("Y-m-d H:i:s"),
        ]);
    }

    /**
     * @param $sessionId
     * @return string|null
     */
    public function getCorClickId($sessionId): ?string
    {
        return DB::table('session_click_ids')
            ->where('session_id', '=', $sessionId)
            ->latest('time')
            ->value('click_id');
    }

    public function getCorClickIdData($msisdn)
    {
        return DB::table('session_click_ids')
            ->where('msisdn', '=', $msisdn)
            ->latest('id')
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
    // Последняя сессия по msisdn (без фильтра по session_id) — используется
    // SubscribeService::sendFallbackAttempt() чтобы найти service/operator для
    // фолбэк-отправки, когда под рукой только msisdn.
    public function getSessionIdByMsisdn($msisdn): mixed
    {
        return DB::table('session_click_ids')
            ->where('msisdn', '=', $msisdn)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }


    public function getMsisdnBySessionId($sessionId)
    {
        return DB::table('session_click_ids')
            ->select('msisdn')
            ->where('session_id', '=', $sessionId )
            ->value('msisdn');
    }

    public function updatePin($pin, $msisdn, $description,  $disable_postback ): int
    {
        return DB::table('session_click_ids')
            ->where('session_click_ids.msisdn', '=', $msisdn)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->update([
                'session_click_ids.pin' => $pin,
                'session_click_ids.description_pin' => $description,
                'session_click_ids.disable_postback' => $disable_postback
            ]);
    }
}
