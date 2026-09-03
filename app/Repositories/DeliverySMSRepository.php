<?php

namespace App\Repositories;

use App\Repositories\Interfaces\DeliverySMSRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Пишет в delivery_SMSes_ot — таблица параллельной "_ot" схемы (старый one-time флоу,
// не текущая MediaPayPlus-интеграция). Ни один активный вызов не найден в кодовой базе.
class DeliverySMSRepository implements DeliverySMSRepositoryInterface
{
    /**
     * @param $command
     * @param $messageId
     * @param $msisdn
     * @param $businessNumber
     * @param $keyword
     * @param $content
     * @param $operatorCode
     * @param $sessionId
     * @param $time
     */
    public function addDeliverySMSOt($command, $messageId, $msisdn, $businessNumber, $keyword, $content, $operatorCode, $sessionId, $time): void
    {
        DB::table('delivery_SMSes_ot')->insert([
            'command' => $command,
            'message_id' => $messageId,
            'msisdn' => $msisdn,
            'business_number' => $businessNumber,
            'keyword' => $keyword,
            'content' => $content,
            'operator_code' => $operatorCode,
            'session_id' => $sessionId,
            'time' => $time
        ]);
    }
}
