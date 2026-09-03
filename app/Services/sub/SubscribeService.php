<?php

namespace App\Services\sub;

use App\Library\MediaPayPlusApi;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryReportsRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Services\Interfaces\sub_interfaces\SubscribeServiceInterface;
use App\Services\MainService;
use App\Traits\MonthlyBillingCapTrait;
use Illuminate\Support\Str;

/**
 * Обработка DN (delivery notification) коллбэка MediaPayPlus — третий шаг флоу
 * после MSISDN-входа (PinSubscribeService) и MO opt-in (ReportService). Здесь же
 * живёт каскадный фолбэк на пониженный тариф при неудаче основного списания.
 */
class SubscribeService extends MainService implements SubscribeServiceInterface
{
    use MonthlyBillingCapTrait;

    // DN status codes, per docs/mediapayplus-api.md — used only to populate
    // delivery_reports.status_text for readability, not for any business logic.
    private const STATUS_TEXT = [
        0 => 'ERROR',
        1 => 'ACCEPTED',
        2 => 'PROCESSED',
        3 => 'REJECTED',
        4 => 'DELIVERED',
        5 => 'UNDELIVERED',
    ];

    public function __construct(
        private DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository,
        private MessageStatusRepositoryInterface $messageStatusRepository,
        private ClickIdRepositoryInterface $clickIdRepository,
        private MediaPayPlusApi $mediaPayPlusApi,
        private SessionClickIdRepositoryInterface $sessionClickIdRepository,
        private ServiceRepositoryInterface $serviceRepository,
        private OperatorRepositoryInterface $operatorRepository,
        private RebillRepositoryInterface $rebillRepository,
        private DeliveryReportsRepositoryInterface $deliveryReportsRepository,
    ) {
        parent::__construct();
    }

    /**
     * DN (delivery notification) callback от MediaPayPlus — прилетает асинхронно после
     * каждой попытки отправки платного MT (что через ReportService::handleOptIn при
     * первой подписке, что через RebillService при ежедневном ребилле, что из
     * фолбэк-отправки ниже в этом же методе).
     *
     * Коды status (см. доку): 0=ERROR, 1=ACCEPTED, 2=PROCESSED, 3=REJECTED,
     * 4=DELIVERED, 5=UNDELIVERED.
     *
     * Бизнес-правило (каскадный фолбэк): если основную попытку списания по тарифу 2.29
     * (default_shortcode, 19999) не удалось провести (status 0/3/5), пробуем списать по
     * пониженному тарифу 0.57 (shortcode 19000). Если 0.57 прошёл (DELIVERED) — шлём
     * ещё один 0.57, и так далее, пока суммарно за сегодня не наберём эквивалент 2.29.
     * Если очередная попытка 0.57 не прошла — на сегодня останавливаемся, следующая
     * попытка (уже завтрашний ребилл) снова начинается с 2.29.
     *
     * Защита от петли: раньше "уже был ли фолбэк" определялось эвристикой (есть ли ГДЕ-
     * ЛИБО в истории строка с amount=0.57), и повторный/задублированный DN от агрегатора
     * дважды приводил к бесконечной отправке SMS на проде. Теперь дедупликация идёт по
     * точному vendor-messageId конкретной попытки: если для этого messageId уже записан
     * терминальный статус (0/3/4/5), это гарантированно повторная доставка того же DN —
     * никакого нового действия, независимо от того, сколько попыток уже было в цепочке.
     *
     * @see https://developer.mediapayplus.com/<vendor-doc-id>
     */
    public function smsDeliveryAction($request): void
    {
        $this->saveLog('input', 'subscribeDelivery', $request->all());

        $messageId = $request->input('messageId');
        $msisdn = $request->input('msisdn');
        // referenceId — это то же самое значение, что мы сами передали в sendMessage()
        // как sessionId (см. ReportService/RebillService) — MediaPayPlus просто echo'ит
        // его обратно, поэтому именно по нему сопоставляем DN с нашей сессией/подпиской.
        $sessionId = $request->input('referenceId');
        // Middleware NormalizesMoDelivery уже привёл status к (int) — здесь это всегда
        // число 0..5, а не строка, важно для строгого сравнения ниже (in_array(..., true)).
        $status = $request->input('status');
        $eventDate = date('Y-m-d H:i:s');

        // Аудит-лог самого факта получения DN — пишем как есть, независимо от того, что
        // дальше решит дедупликация/каскад фолбэков (не участвует в бизнес-логике).
        // status уже приведён миддлварью к int (или null, если в запросе его не было).
        $this->deliveryReportsRepository->logDeliveryReport(
            $messageId,
            $msisdn,
            $sessionId,
            $status !== null ? (int) $status : null,
            self::STATUS_TEXT[(int) $status] ?? null,
            $request->input('errorCode'),
            $request->input('errorMessage'),
        );

        // Malformed/empty DN (no referenceId to correlate — e.g. a vendor health-check
        // ping rather than a real delivery report, seen in prod with status=-1/empty
        // messageId/empty referenceId): nothing to look up or update, and getRebillId()
        // below requires a non-null string — bail out before it throws a TypeError.
        if (empty($sessionId)) {
            $this->saveLog('empty referenceId, ignoring DN', 'subscribeDelivery', $request->all());
            return;
        }

        // Без messageId нельзя надёжно сопоставить DN с конкретной попыткой отправки —
        // не пытаемся угадывать, просто логируем и не предпринимаем никаких действий.
        if (empty($messageId)) {
            $this->saveLog('empty messageId, cannot correlate DN, ignoring', 'subscribeDelivery', $request->all());
            return;
        }

        // Определяем, к какой сущности относится эта сессия: к обычной первой подписке
        // (delivery_message_smses_sbs) или к одному из ежедневных ребиллов (rebills).
        // От этого зависит, в какую таблицу писать статус и куда смотреть за историей.
        // Для ребиллов getMessageId() уже ограничен сегодняшним днём (см. репозиторий) —
        // это ровно тот scope, в котором должна работать цепочка фолбэков.
        $rebillId = $this->rebillRepository->getRebillId($sessionId);

        if ($rebillId) {
            $priorAttempts = $this->rebillRepository->getMessageId($sessionId);
        } else {
            $priorAttempts = $this->deliveryMessageSMSRepository->getMessageId($sessionId);
        }

        // Дедупликация по messageId: если для этого конкретного messageId уже есть
        // строка с терминальным статусом — этот DN уже был обработан, это повтор.
        $alreadyResolved = $priorAttempts->contains(
            fn ($row) => (string) ($row['message_id'] ?? '') === (string) $messageId
                && in_array((int) $row['id_message_status'], [0, 3, 4, 5], true)
        );
        if ($alreadyResolved) {
            $this->saveLog('duplicate DN for already-resolved messageId, ignoring', 'subscribeDelivery', ['session_id' => $sessionId, 'message_id' => $messageId]);
            return;
        }

        // Строка, записанная синхронно в момент ОТПРАВКИ именно этого messageId, хранит
        // его реальный тариф (2.29 для основной попытки, 0.57 для фолбэка) — берём его
        // оттуда, а не угадываем по порядку/количеству прошлых попыток.
        $thisAttempt = $priorAttempts->firstWhere('message_id', $messageId);
        $thisAttemptAmount = $thisAttempt['amount'] ?? null;

        // Пишем сам факт получения DN — статус доставки конкретной попытки. Для ребилла
        // это отдельная строка в rebills, для обычной подписки — в delivery_message_smses_sbs.
        if ($rebillId) {
            $this->rebillRepository->createRebill($msisdn, $messageId, $sessionId, $status, $thisAttemptAmount ?? 0, $eventDate);
        } else {
            $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub($messageId, $sessionId, $status, 2, $eventDate, $thisAttemptAmount ?? 0, false);
        }

        if ($thisAttemptAmount === null) {
            // Нет записи об отправке этого messageId — не знаем, основная это попытка
            // или фолбэк, безопасный вариант — только залогировать и ничего не слать.
            $this->saveLog('DN for unknown messageId, recorded but not acting', 'subscribeDelivery', ['session_id' => $sessionId, 'message_id' => $messageId]);
            return;
        }

        $primaryShortcode = config('mediapayplus.default_shortcode');
        $primaryTariffCents = (int) round(((float) config('mediapayplus.shortcodes.' . $primaryShortcode, 0)) * 100);
        $thisAttemptCents = (int) round((float) $thisAttemptAmount * 100);
        $isPrimaryAttempt = $thisAttemptCents === $primaryTariffCents;

        if (in_array((int) $status, [0, 3, 5], true)) {
            if (!$isPrimaryAttempt) {
                // Фолбэк (0.57) сам не прошёл — на сегодня останавливаемся, следующая
                // попытка (завтрашний ребилл) снова начнётся с основного тарифа.
                $this->saveLog('fallback attempt failed, stopping for today', 'subscribeDelivery', ['session_id' => $sessionId, 'message_id' => $messageId]);
                return;
            }
            // Основной тариф не прошёл — запускаем (или продолжаем) цепочку фолбэков.
            $this->sendFallbackAttempt($rebillId, $sessionId, $msisdn, $eventDate);
            return;
        }

        if ((int) $status === 4) {
            if ($isPrimaryAttempt) {
                // Основная попытка прошла успешно — фолбэк не нужен.
                return;
            }

            // Фолбэк прошёл — считаем, сколько уже реально начислено (DELIVERED) за
            // сегодняшний цикл этой сессии, включая только что записанную попытку, и
            // продолжаем цепочку, только если ещё не набрали эквивалент основного тарифа.
            $deliveredSoFarCents = (int) round(
                $priorAttempts
                    ->filter(fn ($row) => (int) $row['id_message_status'] === 4)
                    ->sum('amount') * 100
            ) + $thisAttemptCents;

            if ($deliveredSoFarCents >= $primaryTariffCents) {
                $this->saveLog('fallback chain reached primary-tariff equivalent, stopping for today', 'subscribeDelivery', ['session_id' => $sessionId, 'delivered_so_far_cents' => $deliveredSoFarCents]);
                return;
            }

            $this->sendFallbackAttempt($rebillId, $sessionId, $msisdn, $eventDate);
            return;
        }

        // status 1/2 (ACCEPTED/PROCESSED) — промежуточный, не терминальный статус:
        // просто ждём реального DN, никаких действий.
    }

    /**
     * Отправляет один фолбэк-MT по пониженному тарифу (19000/0.57) и синхронно
     * записывает факт попытки — независимо от исхода отправки, чтобы дедупликация
     * по messageId в smsDeliveryAction() всегда имела актуальную историю попыток.
     */
    private function sendFallbackAttempt(int|null $rebillId, string $sessionId, $msisdn, string $eventDate): void
    {
        $session = $this->sessionClickIdRepository->getSessionIdByMsisdn($msisdn);
        if (!$session) {
            $this->saveLog('no session_click_ids row for msisdn', 'subscribeDelivery', $msisdn);
            return;
        }

        $serviceData = $this->serviceRepository->getServiceDataByNameLP($session['service']);
        if (!$serviceData) {
            $this->saveLog('service not found for session', 'subscribeDelivery', $session);
            return;
        }

        // Welcome-текст (serviceData['message']) отправляется только один раз, при самой
        // подписке (ReportService::handleOptIn) — здесь, при любом повторном чардже
        // (что рескролл 2.29, что этот фолбэк 0.57), должен уходить "broadcast"-контент,
        // тот же пул шаблонов, что использует RebillService для основной попытки.
        $content = $this->serviceRepository->getMessageRebill($sessionId);
        if (!$content) {
            $this->saveLog('no content message template for session', 'subscribeDelivery', ['session_id' => $sessionId]);
            return;
        }

        // NOT session_click_ids.operator (TMT's nwc, e.g. "20210" for Wind Hellas) —
        // that doesn't reliably match operators.code (DB has WIND as "20209") and was
        // sending fallback MTs with an empty connectionId (vendor: "Invalid service id").
        // The operator id actually used for the original successful charge is already
        // stored on delivery_charge_smses_sbs.id_operator_code — reuse that instead,
        // the same source RebillService's operator resolution is built on.
        $charge = $this->deliveryChargeSMSRepository->getSUbBySession($sessionId);
        $operatorData = $charge ? $this->operatorRepository->getOperatorIdById($charge['id_operator_code']) : null;
        // Пониженный ("спасательный") shortcode/тариф — фиксированные 19000/0.57,
        // в отличие от основного default_shortcode (19999/2.29) из конфига.
        $fallbackShortcode = 19000;
        $fallbackTariff = (float) config('mediapayplus.shortcodes.' . $fallbackShortcode, 0);

        // EETT-кап (config('mediapayplus.monthly_cap')): ни один фолбэк в цепочке не
        // должен пробивать месячный потолок начисленных (DELIVERED) сумм.
        if ($this->wouldExceedMonthlyCap($sessionId, $fallbackTariff)) {
            $this->saveLog('monthly cap reached, skipping fallback', 'subscribeDelivery', ['session_id' => $sessionId]);
            return;
        }

        // Сама повторная отправка. sendMessage() синхронно отвечает только текстом
        // "OK"/"ERROR" (см. доку) — реальный статус доставки этой попытки придёт позже
        // отдельным DN и обработается этим же методом при следующем вызове.
        $content = $this->substitutePlaceholders($content, [
            'service name' => $serviceData['serviceName'],
            'keyword' => $serviceData['keywordName'] ?? '',
            'portal url' => $serviceData['serviceLink'] ?? '',
        ]);
        $sendContent = $this->mediaPayPlusApi->sendMessage(
            $operatorData['connection_id'] ?? null,
            $serviceData['channel_id'],
            $fallbackShortcode,
            $serviceData['serviceName'],
            $msisdn,
            $content,
            $serviceData['serviceName'],
            $fallbackTariff,
            $sessionId
        );

        if (!$sendContent['success']) {
            $this->saveLog('fallback sendMessage failed', 'subscribeDelivery', ['session_id' => $sessionId, 'raw' => $sendContent['raw']]);
        }

        // Записываем факт ПОПЫТКИ сразу же, независимо от исхода синхронной отправки —
        // это и есть строка, по messageId которой дальнейший DN распознает "это фолбэк
        // на 0.57", и по которой дедупликация в начале метода отловит повторный DN.
        if ($rebillId) {
            $this->rebillRepository->createRebill(
                $msisdn,
                $sendContent['raw']['messageId'],
                $sessionId,
                $sendContent['raw']['status'],
                $fallbackTariff,
                $eventDate
            );
        } else {
            $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub(
                $sendContent['raw']['messageId'],
                $sessionId,
                $sendContent['raw']['status'],
                2,
                $eventDate,
                $fallbackTariff,
                false
            );
        }
    }
}
