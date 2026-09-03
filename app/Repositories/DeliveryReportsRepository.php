<?php

namespace App\Repositories;

use App\Repositories\Interfaces\DeliveryReportsRepositoryInterface;
use Illuminate\Support\Facades\DB;

class DeliveryReportsRepository implements DeliveryReportsRepositoryInterface
{
    // Пишет каждый DN-коллбэк MediaPayPlus как есть в delivery_reports — это аудит-лог,
    // он не участвует в дедупликации/каскаде фолбэков (см. SubscribeService).
    public function logDeliveryReport(
        ?string $messageId,
        ?string $msisdn,
        ?string $sessionId,
        ?int $status,
        ?string $statusText,
        ?string $errorCode,
        ?string $errorMessage
    ): void {
        DB::table('delivery_reports')->insert([
            'message_id' => $messageId,
            'msisdn' => $msisdn,
            'session_id' => $sessionId,
            'status' => $status,
            'status_text' => $statusText,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
        ]);
    }
}
