<?php
namespace App\Traits;

trait TelegramTrait
{
    // Алерты в Telegram (используется в ReportService и smsSendToAggregator Job) —
    // $chatId здесь жёстко захардкожены ID конкретных чатов/каналов на стороне вызова.
    public function sendTelegramMessage($mess, $chatId): void
    {
        $token = $_ENV['TELEGRAM_TOKEN'];
        $query = [
            'chat_id' => $chatId,
            'parse_mode' => 'HTML',
            'text' => $mess
        ];

        $ch = curl_init('https://api.telegram.org/bot'.$token.'/sendMessage?'.http_build_query($query));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_exec($ch);
    }
}
