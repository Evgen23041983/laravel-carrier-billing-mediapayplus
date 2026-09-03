<?php

namespace App\Services\sub;

use App\Enums\MobisoftStatusEnum;
use App\Enums\ResponseStatus;
use App\Enums\StatusEnum;
use App\Library\TMTAPI;
use App\Repositories\BlackListRepository;
use App\Repositories\Interfaces\BlackListRepositoryInterface;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use App\Services\Interfaces\sub_interfaces\PinSubscribeServiceInterface;
use App\Services\MainService;
use App\Traits\TelegramTrait;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use GuzzleHttp\Client;
use Illuminate\Support\Str;

/**
 * Первый шаг флоу подписки: приём MSISDN с лендинга, определение оператора,
 * запись сессии. Сама подписка (opt-in) приходит позже отдельным MO-коллбэком
 * и обрабатывается в ReportService — здесь подписка ещё не создаётся.
 */
class PinSubscribeService extends MainService implements PinSubscribeServiceInterface
{

    private ServiceRepositoryInterface $serviceRepository;
    private DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository;
    private SessionClickIdRepositoryInterface $sessionClickIdRepository;
    private ClickIdRepositoryInterface $clickIdRepository;
    private TestNumbersRepositoryInterface $testNumbersRepository;
    private DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository;
    private BlackListRepositoryInterface $blackListRepository;
    protected $baseUrl = 'https://mobiforu.com';

    public function __construct(
        ServiceRepositoryInterface            $serviceRepository,
        DeliveryChargeSMSRepositoryInterface  $deliveryChargeSMSRepository,
        SessionClickIdRepositoryInterface     $sessionClickIdRepository,
        ClickIdRepositoryInterface            $clickIdRepository,
        TestNumbersRepositoryInterface        $testNumbersRepository,
        DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository,
        BlackListRepositoryInterface          $blackListRepository
    )
    {
        parent::__construct();
        $this->serviceRepository = $serviceRepository;
        $this->deliveryChargeSMSRepository = $deliveryChargeSMSRepository;
        $this->sessionClickIdRepository = $sessionClickIdRepository;
        $this->clickIdRepository = $clickIdRepository;
        $this->testNumbersRepository = $testNumbersRepository;
        $this->deliveryMessageSMSRepository = $deliveryMessageSMSRepository;
        $this->blackListRepository = $blackListRepository;
    }
    /**
     * Принимает номер с лендинга, определяет оператора через TMT и пишет сессию
     * в session_click_ids. Никакого PIN не отправляется — сама подписка приходит
     * позже как MO от агрегатора и обрабатывается в ReportService::idexCallback.
     */
    public function addNumber($request, $TMTAPI): JsonResponse
    {
        $startTime = microtime(true);
        $timings   = [];

        $userip = $request->input('userip');
        $url = $request->input('url');
        $clickid = $request->input('clickid');
        $msisdn = $request->input('msisdn');
        $service = $request->input('service');

        // Дефолтные значения ответа
        $code = StatusEnum::ERROR->value;
        $operatorResult = [
            'status' => StatusEnum::ERROR->value,
            'statusText' => StatusEnum::ERROR->text(),
            'nwc' => 'Invalid nwc',
            'operatorName' => 'Invalid operator'
        ];
        $serviceConfiguration = [
            'status' => StatusEnum::SERVICE_NOT_FOUND->value,
            'statusText' => StatusEnum::SERVICE_NOT_FOUND->text()
        ];
        $sendDataResult = [
            'status' => StatusEnum::ERROR->value,
            'statusText' => StatusEnum::ERROR->text()
        ];

        // ЛП формирует SMS-кнопку из этих двух полей — заполняются ниже, если сервис
        // резолвится успешно; при ошибке остаются null.
        $businessNumber = null;
        $keyword = null;

        // Описание исхода — пишется в session_click_ids.description
        $sessionDescription = null;

        // Проверка блокировки номера
        $blockedNumber = $this->blackListRepository->getBlockNumber($msisdn, 'subscription');
        if ($blockedNumber === 0) {
            $this->saveLog('SUBSCRIBE', 'blocked', [$msisdn, $blockedNumber]);
            $serviceConfiguration = [
                'status' => StatusEnum::BLOCK->value,
                'statusText' => StatusEnum::BLOCK->text()
            ];
            $sessionDescription = $serviceConfiguration['statusText'];
        } else {
            // Определяем оператора через TMT API (mcc+mnc → nwc) — serviceData зависит от nwc,
            // поэтому сначала оператор, а не наоборот.
            $operatorCode = $TMTAPI->getOperatorTMT($msisdn, $clickid);
            $timings['getOperatorTMT'] = round(microtime(true) - $startTime, 3);

            $this->saveLog('checkNumberTMT', 'smsAuthorize', json_encode($operatorCode));

            // Важно: у TMT status=0 означает УСПЕХ (в отличие от DN-статусов MediaPayPlus,
            // где 0 = ERROR) — это статус самого TMT-запроса, не связан с DN-кодами.
            if ($operatorCode['status'] == 0) {
                $operatorData['nwc'] = trim($operatorCode['current_carrier']['mcc'] . $operatorCode['current_carrier']['mnc']);

                $operatorResult = [
                    'status' => StatusEnum::SUCCESS->value,
                    'statusText' => $operatorCode['status_message'],
                    'nwc' => $operatorData['nwc'],
                    'operatorName' => trim($operatorCode['current_carrier']['name'])
                ];

                // Сервис (тариф/шорткод/ключевое слово) резолвится по имени лендинга + nwc.
                $serviceData = $this->serviceRepository->getServiceDataByNameLP($service);

                if ($serviceData) {
                    $serviceConfiguration = [
                        'status' => StatusEnum::SUCCESS->value,
                        'statusText' => 'service name ' . $service
                    ];
                    $businessNumber = $serviceData['businessNumber'] ?? null;
                    $keyword = $serviceData['keywordName'] ?? null;

                    // Проверяем, не подписан ли номер уже (по таблице charge_smses за последние N дней)
                    $subscriptionNumber = $this->checkNumberSubscription($msisdn, $service);
                    $timings['checkNumberSubscription'] = round(microtime(true) - $startTime, 3);

                    // $code — это HTTP-подобный статус верхнего уровня ответа ЛП; не путать
                    // с operatorResult/serviceConfiguration/sendDataResult ниже — у каждого
                    // свой независимый статус (успех в одном не значит успех в другом).
                    $code = StatusEnum::SUCCESS->value;
                    if ($subscriptionNumber) {
                        // Уже подписан за последние N дней — не считаем это ошибкой,
                        // просто отдельный статус для ЛП (чтобы показать другой текст).
                        $sendDataResult = [
                            'status' => StatusEnum::ALREADY_EXIST->value,
                            'statusText' => StatusEnum::ALREADY_EXIST->text()
                        ];
                        $sessionDescription = StatusEnum::ALREADY_EXIST->text();
                    } else {
                        // Новый номер — путь свободен, дальше ждём MO с ключевым словом.
                        $sendDataResult = [
                            'status' => StatusEnum::SUCCESS->value,
                            'statusText' => 'operator detected'
                        ];
                        $sessionDescription = $sendDataResult['statusText'];
                    }
                } else {
                    // Сервис с таким именем лендинга не сконфигурирован в БД.
                    $sessionDescription = StatusEnum::SERVICE_NOT_FOUND->text();
                }
            } else {
                // TMT не смог определить оператора (не мобильный номер, портированный
                // без данных и т.п.) — подписка дальше не идёт.
                $operatorResult['statusText'] = $operatorCode['status_message'];
                $sessionDescription = $operatorCode['status_message'];
            }
        }
        // Внутренний click-лог по binom click id — если найден, его id пойдёт в сессию
        // как FK для последующей привязки партнёрского постбэка.
        $clickIdData = $this->clickIdRepository->getClickIdLog($clickid);
        // Записываем сессию в любом случае — успех или отказ, session_click_ids хранит
        // и негативные исходы (для статистики/саппорта). /sub/notification позже
        // поднимет по ней оператора/сервис по msisdn, когда придёт MO.
        $this->sessionClickIdRepository->createSessionClickId(
            'GR' . Str::random(10) . date('ymd') . $clickid,
            $sessionDescription ?? $serviceConfiguration['statusText'],
            $clickid,
                $clickIdData['id'] ?? null,
            $msisdn,
            $userip,
            $operatorData['nwc'] ?? null,
            $code,
            $service
        );

        $timings['total'] = round(microtime(true) - $startTime, 3);
        $this->saveLog('timings', 'smsAuthorize', json_encode($timings));
        $this->saveLog('response', 'smsAuthorize', json_encode(['status' => $code, 'operatorResult' => $operatorResult, 'sendDataResult' => $sendDataResult, 'serviceConfiguration' => $serviceConfiguration, 'businessNumber' => $businessNumber, 'keyword' => $keyword]));
        return response()->json([
                'status' => $code,
                'operatorResult' => $operatorResult,
                'sendDataResult' => $sendDataResult,
                'serviceConfiguration' => $serviceConfiguration,
                'businessNumber' => $businessNumber,
                'keyword' => $keyword
            ]
        );
    }

    /**
     * Проверяет, является ли номер уже активным подписчиком.
     * Тестовые номера всегда пропускаются. Числа из чёрного списка блокируются.
     * Возвращает 1 если номер уже подписан за последние N дней, иначе 0.
     */
    private function checkNumberSubscription($number, $service): int
    {
        $already = 0;
        $testNumbers = [
            '96894382096',
            '0048781079504',
            '48781079504',
        ];


        $black = $this->blackListRepository->getBlackList($number);
        if (!empty($black)) {
            return 1;
        }

        if (!in_array($number, $testNumbers)) {
            $resCheckMsisdn = $this->deliveryChargeSMSRepository->checkMsisdnSubscribe($number, $service);
            if ($resCheckMsisdn) {
                $daysAccess = 3;
                $timeBefore = date('Y-m-d H:i:s', strtotime("-{$daysAccess} days"));

                if (strtotime($resCheckMsisdn['last_send_sms_time']) > strtotime($timeBefore)) {
                    $already = 1;
                }
            }
        }
        return $already;
    }

    /**
     * Запрашивает процент шейвинга (scrubbing) из pbcore для данного клика.
     * Если процент задан и случайное число попадает в него — постбэк отключается
     * (disable_postback = 1), подписка не засчитывается партнёру.
     */
    private function shavingPercent($coreClickId, $operatorData, $businessNumber, $serviceName)
    {
        $dataRow = $this->clickIdRepository->getClickIdLog($coreClickId);
        if (!$dataRow) {
            return null;
        }

        $payload = implode('|', [
            'Beecell',
            'JO',
            $operatorData,
            $businessNumber,
            $serviceName,
            $dataRow['company_id'],
            $dataRow['partner_id'],
            $dataRow['pub_id'],
        ]);

        $output = Http::post('https://capa.novacore.example/api/pb/rate_before_mt', [
            'key' => config('capa.key'),
            'payload' => $payload,
        ])->json();

        return $output;
    }
}
