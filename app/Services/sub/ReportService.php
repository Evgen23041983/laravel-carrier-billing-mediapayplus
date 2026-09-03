<?php

namespace App\Services\sub;

use App\Library\MediaPayPlusApi;
use App\Repositories\Interfaces\{
    ClickIdRepositoryInterface,
    DeliveryChargeSMSRepositoryInterface,
    DeliveryMessageSMSRepositoryInterface,
    OperatorRepositoryInterface,
    ServiceRepositoryInterface,
    SessionClickIdRepositoryInterface,
    UserFlagRepositoryInterface
};
use App\Services\Interfaces\sub_interfaces\ReportServiceInterface;
use App\Services\MainService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Второй шаг флоу: обработка MO-коллбэка MediaPayPlus (подписчик написал на
 * шорткод) — opt-in/opt-out по ключевым словам, первый платный MT, постбэк
 * партнёру. Реального DN о доставке здесь ещё нет — он придёт позже в SubscribeService.
 */
class ReportService extends MainService implements ReportServiceInterface
{
    public function __construct(
        private ServiceRepositoryInterface $serviceRepository,
        private DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private SessionClickIdRepositoryInterface $sessionClickIdRepository,
        private OperatorRepositoryInterface $operatorRepository,
        private DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository,
        private ClickIdRepositoryInterface $clickIdRepository,
        private UserFlagRepositoryInterface $userFlagRepository,
        private MediaPayPlusApi $mediaPayPlusApi,
    ) {
        parent::__construct();
    }

    /**
     * MediaPayPlus MO (mobile-originated) callback: a subscriber texted the shortcode.
     * The operator/service context is not derived from this payload — it was already
     * resolved and stored in session_click_ids by PinSubscribeService::addNumber when
     * the number came in from the landing page.
     * @see https://developer.mediapayplus.com/<vendor-doc-id>
     */
    public function notification($request): string
    {
        $this->saveLog('input', 'notification', $request->all());

        $msisdn = $request->input('msisdn');
        $mnc = $request->input('mnc');
        $message = $request->input('message');

        $session = $this->sessionClickIdRepository->getSessionIdByMsisdn($msisdn);
        if (!$session) {
            $this->saveLog('no session_click_ids row for msisdn', 'notification', $msisdn);
            return 'OK';
        }

        $serviceData = $this->serviceRepository->getServiceDataByNameLP($session['service']);
        if (!$serviceData) {
            $this->saveLog('service not found for session', 'notification', $session);
            return 'OK';
        }

        // Already normalized (urldecode + trim + uppercase) by the NormalizesMoNotification
        // middleware — no need to redo it here.
        if ($message === strtoupper($serviceData['stopName'])) {
            $this->handleOptOut($msisdn, $serviceData, $mnc);
        } elseif ($message === strtoupper($serviceData['keywordName'])) {
            $this->handleOptIn($msisdn, $session, $serviceData, $mnc);
        } else {
            $this->handleInvalidKeyword($msisdn, $serviceData, $mnc);
        }

        return 'OK';
    }

    // Ключевое слово STOP — отписка + бесплатное прощальное SMS.
    private function handleOptOut(string $msisdn, array $serviceData, $mnc): void
    {
        $this->deliveryChargeSMSRepository->updateIsUnsubscribedMsisdn($msisdn);
        $this->saveLog('optout done', 'notification', $msisdn);

        $this->sendFreeServiceMessage($msisdn, $serviceData, $mnc, 'goodbye');
    }

    /**
     * MO text matched neither the opt-in keyword nor STOP — send the free error/format
     * notice instead of silently treating arbitrary text as a valid opt-in.
     */
    private function handleInvalidKeyword(string $msisdn, array $serviceData, $mnc): void
    {
        $this->saveLog('invalid keyword', 'notification', $msisdn);

        $this->sendFreeServiceMessage($msisdn, $serviceData, $mnc, 'info');
    }

    /**
     * Free (tariff 0, shortcode 54999) administrative MT — unsubscribe confirmation or
     * error/keyword-mismatch notice. Not run through the monthly cap check: it's not a
     * premium charge, so it can never contribute to hitting the 27.48 cap.
     */
    private function sendFreeServiceMessage(string $msisdn, array $serviceData, $mnc, string $type): void
    {
        $message = $this->serviceRepository->getMessageByType($serviceData['serviceId'], $type);
        if (empty($message)) {
            $this->saveLog("no {$type} message template for service", 'notification', $serviceData);
            return;
        }
        $message = $this->substitutePlaceholders($message, [
            'service name' => $serviceData['serviceName'],
            'keyword' => $serviceData['keywordName'] ?? '',
            'portal url' => $serviceData['serviceLink'] ?? '',
        ]);

        $operatorData = $this->operatorRepository->getOperatorIdById($mnc);
        if (!$operatorData) {
            $this->saveLog("operator not found for {$type} message", 'notification', ['msisdn' => $msisdn, 'mnc' => $mnc]);
            return;
        }

        $freeShortcode = config('mediapayplus.free_shortcode');
        $sendContent = $this->mediaPayPlusApi->sendMessage(
            $operatorData['connection_id'],
            $serviceData['channel_id'],
            $freeShortcode,
            $serviceData['serviceName'],
            $msisdn,
            $message,
            $serviceData['serviceName'],
            0,
            $type . '-' . Str::random(12)
        );

        $this->saveLog("{$type} message sent", 'notification', $sendContent);
    }

    // Подтверждённая подписка: создаёт запись charge_sms, шлёт первый платный MT
    // (реальный статус доставки придёт позже отдельным DN в SubscribeService),
    // привязывает клик и шлёт постбэк партнёру, если клик резолвится.
    private function handleOptIn( $msisdn, $session, $serviceData,  $operator): void
    {
        // Idempotent: MediaPayPlus may redeliver the same MO, don't double-charge.
        if ($this->deliveryChargeSMSRepository->checkMsisdnSubscribe($msisdn, $session['service'])) {
            $this->saveLog('optin - already subscribed', 'notification', $msisdn);
            return;
        }

        $userFlagId = $this->userFlagRepository->addAndGetUserFlag(Str::random(12));
        $eventDate = date('Y-m-d H:i:s');
        $messageId = 'WELCOME' . date('ymdHis') . mt_rand(1000, 9999);
        $sessionId = $session['session_id'] ?? 'unknown' . Str::random(12);

        $lidId = $this->deliveryChargeSMSRepository->createDeliveryChargeSms(
            $serviceData['serviceId'],
            1,
            $messageId,
            $sessionId ,
            $msisdn,
            $serviceData['keywordName'],
            $serviceData['stopName'],
            $operator,
            $userFlagId,
            $eventDate
        );

        $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub($messageId, $sessionId,2, 1, $eventDate, 0, false);

        $shortcode = config('mediapayplus.default_shortcode');
        $tariff = config('mediapayplus.shortcodes.' . $shortcode, 0);
        $operatorData = $this->operatorRepository->getOperatorIdById($operator);
        $content = $this->substitutePlaceholders($serviceData['message'], [
            'service name' => $serviceData['serviceName'],
            'keyword' => $serviceData['keywordName'] ?? '',
            'portal url' => $serviceData['serviceLink'] ?? '',
        ]);
        $sendContent = $this->mediaPayPlusApi->sendMessage(
            $operatorData['connection_id'],
            $serviceData['channel_id'],
            $shortcode,
            $serviceData['serviceName'],
            $msisdn,
            $content,
            $serviceData['serviceName'],
            $tariff,
            $sessionId
        );

        if ($sendContent['raw']['status']) {
            $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub(
                $sendContent['raw']['messageId'],
                $sessionId,
                $sendContent['raw']['status'],
                2,
                $eventDate,
                $tariff,
                false
            );
        }

        $clickIdLog = $this->clickIdRepository->getClickIdLog($session['click_id']);
        if ($clickIdLog) {
            $this->linkClickId( $clickIdLog, $sessionId, $eventDate);
            $this->sendPostBack($clickIdLog, $serviceData, $operatorData['code'], $lidId, $session['disable_postback'] ?? 0);
        }

        $this->saveLog('optin done', 'notification', ['msisdn' => $msisdn, 'session_id' => $sessionId, 'lid_id' => $lidId]);
    }

    // Копирует данные клика из временного лога в постоянную запись click_ids
    // и привязывает её к подписке — нужно для последующей атрибуции/постбэка.
    private function linkClickId(?array $clickIdLog, string $sessionId, string $eventDate): void
    {
        if($clickIdLog) {
            $clickIdId = $this->clickIdRepository->createClickId(
                $clickIdLog['core_click_id'],
                $clickIdLog['binom_click_id'],
                $clickIdLog['partner_click_id'],
                $clickIdLog['partner_id'],
                $clickIdLog['pub_id'],
                $clickIdLog['source_id'],
                $clickIdLog['company_id'],
                $clickIdLog['come_in_time'],
                $eventDate,
                $clickIdLog['sub_1'],
                $clickIdLog['sub_2'],
                $clickIdLog['sub_3'],
                $clickIdLog['sub_4'],
                $clickIdLog['sub_5'],
                null,
                $clickIdLog['is_api'] ?? 0,
                $clickIdLog['os'] ?? '',
                $clickIdLog['id_user_agent'] ?? null
            );

            $this->deliveryChargeSMSRepository->updateIdClickId($sessionId, $clickIdId);
        }
    }

    /**
     * Постбэк партнёру о подписке: запрашивает rate у pbcore, применяет soft/hard cap
     * (мягкий — просто алерт в Telegram, жёсткий — обнуляет rate и отключает постбэк),
     * затем шлёт сам постбэк — по одному из двух форматов в зависимости от того,
     * пришёл ли клик через API партнёра ($clickIdLog['is_api']) или напрямую.
     * $hidden (шейвинг/скрытие) отключает постбэк и запрос rate вообще.
     */
    private function sendPostBack(?array $clickIdLog, array $serviceData, string $operatorName, int|string $lidId, int|bool $hidden): void
    {
        $this->saveLog('postBackApi' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', [
            'clickIdLog'   => $clickIdLog,
            'serviceData'  => $serviceData,
            'operatorName' => $operatorName,
            'lidId'        => $lidId,
        ]);

        $payload = implode('|', [
            env('AGGREGATOR_NAME', 'Techlab'),
            env('COUNTRY_NAME', 'GR'),
            $operatorName,
            $serviceData['businessNumber'],
            $serviceData['serviceName'],
            $clickIdLog['company_id'],
            $clickIdLog['partner_id'],
            $clickIdLog['pub_id'],
        ]);

        $this->saveLog('payload' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $payload);

        $disable_postback = 0;
        $event30          = 0;
        $result           = [];

        if ($hidden) {
            $disable_postback = 1;
            $event30          = 1;
        } else {
            $result = Http::asForm()->post('https://capa.novacore.example/api/pb/rate', [
                'key'     => config('capa.key'),
                'payload' => $payload,
            ])->json() ?? [];
        }

        $rate = $result['rate'] ?? 0;

        // Мягкий кап: только предупреждение в Telegram, постбэк идёт как обычно.
        if (!empty($result['soft_cap']) && $result['leads'] == $result['soft_cap']) {
            $mess = "\nCountry: GR Techlab" .
                "\nAffiliate: " . $clickIdLog['partner_id'] .
                "\naff_pid: " . $clickIdLog['pub_id'] .
                "\nMessage: softcap is reached  = " . $result['soft_cap'] .
                "\nhardcap  = " . $result['hard_cap'];
            $this->sendTelegramMessage($mess, '-778842455');
        }

        // Жёсткий кап превышен — партнёру ничего не платим за этот лид дальше.
        if (!empty($result['hard_cap']) && ($result['leads'] > $result['hard_cap'])) {
            $disable_postback = 1;
            $event30          = 1;
            $rate             = 0;
        }

        $this->clickIdRepository->updateClickIdsRate($rate, $lidId, $disable_postback, 1);

        if ($clickIdLog['is_api']) {
            $postBackLink = str_replace(
                ['{cnv_id}', '{payout}', '{disable_postback}', '{event30}'],
                [$clickIdLog['binom_click_id'], $rate, $disable_postback, $event30],
                'https://svc-b.example/c2bpl8k.php?cnv_id={cnv_id}&payout={payout}&disable_postback={disable_postback}&event30={event30}',
            );

            Http::get($postBackLink);
            $this->saveLog('postBackApi' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $postBackLink);

            if(!$disable_postback) {
                $dataPostback = [
                    'country'       => 'GR',
                    'services'      => $serviceData['serviceName'],
                    'partner'       => $clickIdLog['partner_id'],
                    'pub'           => $clickIdLog['pub_id'],
                    'clickId'       => $clickIdLog['partner_click_id'],
                    'rate'          => $rate,
                    'operatorName'  => $operatorName,
                    'service_id'    => $serviceData['serviceName'],
                ];

                $json = Http::post('https://rates-admin.example/api/get_rate', $dataPostback)->json();
                $this->saveLog('postBackApi' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $json);
            }

        } else {
            $postBackLink = str_replace(
                ['{network_token}', '{payout}', '{disable_postback}', '{event30}'],
                [$clickIdLog['binom_click_id'], $rate, $disable_postback, $event30],
                'https://svc-w.example/click?cnv_id={network_token}&payout={payout}&disable_postback={disable_postback}&event30={event30}',
            );

            $this->saveLog('input', 'post_back', $postBackLink);
            $output = Http::get($postBackLink)->body();
            $this->saveLog('output' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', json_encode($output));
        }
    }

}
