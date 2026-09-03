<?php

namespace App\Library;

use App\Traits\LogsTrait;
use Illuminate\Support\Facades\Http;

class MediaPayPlusApi
{
    use LogsTrait;

    /**
     * Низкоуровневый клиент отправки платного MT через MediaPayPlus Direct Connection
     * API. Вызывается из ReportService (первая подписка), RebillService (ежедневный
     * ребилл) и SubscribeService (фолбэк на пониженный тариф) — все три места сами
     * подставляют {токены} в $message через substitutePlaceholders() ДО вызова этого
     * метода, здесь текст уже готовый.
     *
     * $referenceId — наш собственный session_id; MediaPayPlus просто эхо'ит его обратно
     * в DN-коллбэке (referenceId), по нему сопоставляем DN с сессией.
     *
     * @see https://developer.mediapayplus.com/<vendor-doc-id>
     */
    public function sendMessage($connectionId, $serviceId, $shortcode, $serviceName, $msisdn, $message, $sender, $tariff, $referenceId): array
    {
        $payload = [
            'apiKey'      => config('mediapayplus.api_key'),
            'connectionId' => $connectionId,
            'serviceId'   => $serviceId,
            'shortcode'   => $shortcode,
            'serviceName' => $serviceName,
            'msisdn'      => $msisdn,
            'message'     => $message,
            'sender'      => $sender,
            'tariff'      => $tariff,
            'referenceId'  => $referenceId,
        ];

        $this->saveLog('send sendMessage', 'mediapayplus', $payload);

        try {
            $response = Http::post(rtrim(config('mediapayplus.base_url'), '/') . '/sendMessage', $payload);
            $body = trim($response->body());
            $this->saveLog('output sendMessage', 'mediapayplus', $body);

            // Защитный парсинг: вендорская документация обещает текстовый ответ "OK"/
            // "ERROR", а реальный трафик приходит JSON'ом ({"status":...,"messageId":...})
            // — расхождение задокументировано в docs/mediapayplus-api.md. Пытаемся
            // распарсить как JSON; если не вышло — заворачиваем сырой текст в массив,
            // чтобы вызывающий код ($raw['status'] и т.п.) никогда не упал на обращении
            // к несуществующему ключу.
            $decoded = json_decode($body, true);
            $raw = is_array($decoded) ? $decoded : ['text' => $body];

            return [
                'success' => $response->successful() && str_contains(strtoupper($body), 'OK'),
                'raw'     => $raw,
            ];
        } catch (\Exception $e) {
            $this->saveLog('error sendMessage', 'mediapayplus', $e->getMessage());
            return ['success' => false, 'raw' => []];
        }
    }
}