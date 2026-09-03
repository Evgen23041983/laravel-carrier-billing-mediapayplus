<?php

namespace App\Services\sub;

use App\Library\AddLinkFromApiNew;
use App\Library\MediaPayPlusApi;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Services\Interfaces\sub_interfaces\RebillServiceInterface;
use App\Services\MainService;
use App\Traits\MonthlyBillingCapTrait;
use Illuminate\Http\JsonResponse;

/**
 * Ежедневный ребилл — четвёртый/повторяющийся шаг флоу после первичной подписки.
 * Использует тот же путь платного MT и ту же DN-обработку (SubscribeService), что
 * и первичный opt-in, — с капом в 14 дней и EETT-месячным потолком.
 */
class RebillService extends MainService implements RebillServiceInterface
{
    use MonthlyBillingCapTrait;

    public function __construct(
        private DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository,
        private ServiceRepositoryInterface $serviceRepository,
        private OperatorRepositoryInterface $operatorRepository,
        private RebillRepositoryInterface $rebillRepository,
        private MessageStatusRepositoryInterface $messageStatusRepository,
        private MediaPayPlusApi $mediaPayPlusApi,
    ) {
        parent::__construct();
    }

    /**
     * Daily rebill: re-charges subscribers whose last SMS wasn't sent yet today
     * (calendar-day comparison — see DeliveryChargeSMSRepository::checkLastSmsSend),
     * via the same MediaPayPlus billed-MT path ReportService uses for the initial optin.
     * Billing window is 14 days, but it reopens every month on the subscription's own
     * anniversary day (see checkLastSmsSend) — not a one-time cutoff, and not tied to the
     * 1st-of-calendar-month EETT monthly € cap. Expected to run once daily via external
     * cron, within the operator-approved billing window (17:00 local).
     */
    public function smsRebill(): JsonResponse
    {
        $this->saveLog('model: ' . __CLASS__ . ', method: ' . __FUNCTION__, 'rebill', 'START');

        $dueSubscribers = $this->deliveryChargeSMSRepository->checkLastSmsSend();

        foreach ($dueSubscribers as $subscriber) {
            $this->rebillOne($subscriber);
        }

        return response()->json(['code' => 'SUCCESS'], 200);
    }

    // Ребилл одного подписчика: собирает контент, шлёт платный MT, синхронно
    // записывает попытку — реальный статус доставки придёт позже отдельным DN.
    private function rebillOne(array $subscriber): void
    {
        $eventDate = date('Y-m-d H:i:s');
        $this->deliveryChargeSMSRepository->updateDay($subscriber['sessionId'], $eventDate);

        $message = $this->serviceRepository->getMessageRebill($subscriber['sessionId']);
        if (empty($message)) {
            $this->saveLog('no rebill message template for session', 'rebill', $subscriber);
            return;
        }

        $serviceData = $this->serviceRepository->getServiceDataByNameLP($subscriber['service']);
        if (!$serviceData) {
            $this->saveLog('service not found for rebill', 'rebill', $subscriber);
            return;
        }

        $operatorData = $this->operatorRepository->getOperatorIdByCode($subscriber['operatorCode']);
        if (!$operatorData) {
            $this->saveLog('operator not found for rebill', 'rebill', $subscriber);
            return;
        }

        $shortcode = config('mediapayplus.default_shortcode');
        $tariff = config('mediapayplus.shortcodes.' . $shortcode, 0);

        if ($this->wouldExceedMonthlyCap($subscriber['sessionId'], (float) $tariff)) {
            $this->saveLog('monthly cap reached, skipping rebill', 'rebill', $subscriber);
            return;
        }

        // {portal url}/{link} are the shortened, per-subscriber tracked link (base URL
        // is registration_links.name, i.e. $subscriber['serviceLink'], wrapped with the
        // subscriber's uniqueId before shortening) — not the raw registration_links.name.
        $link = AddLinkFromApiNew::addLink($subscriber['serviceLink'] . '?code=' . $subscriber['uniqueId']);
        $content = $this->substitutePlaceholders($message, [
            'link' => $link['url'] ?? '',
            'portal url' => $link['url'] ?? '',
            'price' => $tariff,
            'service name' => $serviceData['serviceName'],
            'keyword' => $serviceData['keywordName'] ?? '',
        ]);

        $this->saveLog('REBILL', 'rebill', ['msisdn' => $subscriber['msisdn'], 'session_id' => $subscriber['sessionId']]);

        $sendContent = $this->mediaPayPlusApi->sendMessage(
            $operatorData['connection_id'],
            $serviceData['channel_id'],
            $shortcode,
            $serviceData['serviceName'],
            $subscriber['msisdn'],
            $content,
            $serviceData['serviceName'],
            $tariff,
            $subscriber['sessionId']
        );

        $this->saveLog('REBILL OUT', 'rebill', $sendContent);


        if ($sendContent['raw']['status']) {
            // Amount here must be the real tariff (not 0) — SubscribeService::smsDeliveryAction
            // looks this row up by message_id to learn what tariff the DN it later receives
            // was actually for (primary vs. fallback), which drives the fallback-chain logic.
            $this->rebillRepository->createRebill(
                $subscriber['msisdn'],
                $sendContent['raw']['messageId'],
                $subscriber['sessionId'],
                $sendContent['raw']['status'],
                $tariff,
                $eventDate
            );
        } else {
            $this->saveLog('rebill send failed', 'rebill', ['session_id' => $subscriber['sessionId'], 'raw' => $sendContent['raw']]);
        }
    }
}