<?php

namespace App\Services;



use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\CommandRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Services\Interfaces\StatisticServiceInterface;

/**
 * Отчётность и админские выгрузки (StatasticController) — не часть live-флоу
 * подписки/биллинга, читает уже накопленные данные. Разные методы соответствуют
 * разным эндпоинтам (/rawAdmin, /admin-raw-csv, /getLookupData, /report-data,
 * /report-rebills, /checkNumber) — см. соответствующие skill-доки в .claude/skills/.
 */
class StatisticService extends MainService implements StatisticServiceInterface
{
    public array $arr = [];
    private ServiceRepositoryInterface $serviceRepository;
    private DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository;
    private SessionClickIdRepositoryInterface $sessionClickIdRepository;
    private MessageStatusRepositoryInterface $messageStatusRepository;
    private CommandRepositoryInterface $commandRepository;
    private OperatorRepositoryInterface $operatorRepository;
    private DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository;
    private RebillRepositoryInterface $rebillRepository;
    private ClickIdRepositoryInterface $clickIdRepository;

    public function __construct(
        ServiceRepositoryInterface  $serviceRepository,
        DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        SessionClickIdRepositoryInterface $sessionClickIdRepository,
        MessageStatusRepositoryInterface $messageStatusRepository,
        CommandRepositoryInterface $commandRepository,
        OperatorRepositoryInterface $operatorRepository,
        DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository,
        RebillRepositoryInterface $rebillRepository,
        ClickIdRepositoryInterface $clickIdRepository
    )
    {
        parent::__construct();
        $this->serviceRepository = $serviceRepository;
        $this->deliveryChargeSMSRepository = $deliveryChargeSMSRepository;
        $this->sessionClickIdRepository = $sessionClickIdRepository;
        $this->messageStatusRepository = $messageStatusRepository;
        $this->commandRepository = $commandRepository;
        $this->operatorRepository = $operatorRepository;
        $this->deliveryMessageSMSRepository = $deliveryMessageSMSRepository;
        $this->rebillRepository = $rebillRepository;
        $this->clickIdRepository = $clickIdRepository;
    }

    /**
     * Мёртвый код: роут /raw, который вызывал этот метод, удалён из routes/api.php —
     * метод больше не достижим ни с одного эндпоинта. Оставлен как есть, не удалялся.
     */
    public function getRawDataAPI($request) : false|string
    {
        $this->saveLog('input', 'test', json_encode($request->all()));
        foreach ($request->all() as $key => $value) {
            $this->arr[$key] = htmlspecialchars(trim($value));
        }
        $resSub = [];
        $resRebill = [];

        if($this->arr['types_of_subscriptions'] == 'psms'){
            if($this->arr['types_of_messages'] == 'sbs'){
                $resSub = $this->deliveryChargeSMSRepository->loadAllSubscribeSmsSubscribeCSV($this->arr['date_start'], $this->arr['date_end']);


                $resRebill = $this->rebillRepository->loadAllRebillCSV($this->arr['date_start'], $this->arr['date_end']);
//                $resRebillOld = $this->rebillRepository->loadAllRebillCSVOld($this->arr['date_start'], $this->arr['date_end']);
//                $resRebill = array_merge($resRebillNew, $resRebillOld);
                return json_encode(['subscriptions' => $resSub, 'rebbils' => $resRebill]);
            } elseif ($this->arr['types_of_messages'] == 'otm') {
                json_encode(['subscriptions' => [], 'rebbils' => []]);
            }
        } elseif ($this->arr['types_of_subscriptions'] == 'dcb') {
            // @TODO выгрузка для dcb
        }
        return json_encode(['subscriptions' => $resSub, 'rebbils' => $resRebill]);
    }

    // Агрегированная статистика (лиды/профит/клики) для /rawAdmin — см. skill
    // raw-admin-stats-export. mod определяет, какой из репозиторных методов вызвать.
    public function getRawDataAPIAdmin($request) : false|string
    {

        ini_set('memory_limit', -1);

        $this->saveLog('input', 'test', json_encode($request->all()));
        $clicks = [];

        $this->arr['group_by'] = $request['group_by'] ?? [];
        $this->arr['group_by_click'] = $request['group_by_click'] ?? [];
        $this->arr['partner_ids'] = $request['partner_ids'] ?? [];
        $this->arr['affiliate_ids'] = $request['affiliate_ids'] ?? [];
        $this->arr['offer_ids'] = $request['offer_ids'] ?? [];
        $this->arr['mod'] = $request['mod'] ?? [];
        $this->arr['operator_codes'] = $request['operator_codes'] ?? [];



        if(isset($request['subscriptionType']) && $request['subscriptionType'] == 'sbs'){
            if ($this->arr['mod'] == 'full') {
                // Covers every subscription regardless of click attribution —
                // loadAllSmsSubscribeAdminSbs() itself now leftJoins click_ids, so this
                // is one query instead of two separate ones merged together.
                $resSub = $this->deliveryChargeSMSRepository->loadAllSmsSubscribeAdminSbs(
                    $request['date_start'],
                    $request['date_end'],
                    $this->arr['partner_ids'],
                    $this->arr['affiliate_ids'],
                    $this->arr['offer_ids'],
                    $this->arr['group_by'],
                    $this->arr['operator_codes']
                );
            } elseif ($this->arr['mod'] == 'binom') {
                $resSub = $this->deliveryChargeSMSRepository->loadAllSmsSubscribeAdminBinomSbs(
                    $request['date_start'],
                    $request['date_end'],
                    $this->arr['partner_ids'],
                    $this->arr['affiliate_ids'],
                    $this->arr['offer_ids'],
                    $this->arr['group_by'],
                    $this->arr['operator_codes']
                );

            } else {
                // mod isn't validated/required — without this, an omitted or
                // unrecognized mod left $resSub undefined here.
                $resSub = [];
            }

            $clicks =  $this->deliveryChargeSMSRepository->loadAllClickIdSbs(
                $request['date_start'],
                $request['date_end'],
                $this->arr['partner_ids'],
                $this->arr['affiliate_ids'],
                $this->arr['offer_ids'],
                $this->arr['group_by_click']);

        } elseif (isset($request['subscriptionType']) && $request['subscriptionType'] == 'otm') {

            if ($this->arr['mod'] == 'full') {

                $resSub = [];
            } elseif ($this->arr['mod'] == 'binom') {

                $resSub = [];
            }


            $clicks =  [];

        } else {
            $resSub = [];
        }


        return json_encode(['subscriptions' => $resSub, 'clicks' => $clicks]);
    }

    // Полная история подписок + ребиллов по одному номеру или binom click id —
    // для саппорта/админки (/checkNumber), см. skill check-number-admin.
    public function checkApiNumber($request): array
    {
        // @TODO переделать
        $this->saveLog('input data', 'checkApiNumber', $request->all());
        $cleaned = preg_replace('/^0+/', '', ltrim($request->msisdn, '+'));
        $msIsDn =  $cleaned;
        $finalRes = [];
        $this->saveLog('input data 00', 'checkApiNumber', $msIsDn);
        if ($msIsDn) {
            $resWithClickidSub = $this->deliveryChargeSMSRepository->getForAdminClickId($msIsDn);
            $resWithouClickidSub = $this->deliveryChargeSMSRepository->getForAdmin($msIsDn);
            $subscriptions = array_merge($resWithClickidSub, $resWithouClickidSub);
        } elseif (isset($request['binom_click_id'])) {
            $subscriptions = $this->deliveryChargeSMSRepository->getForAdminClickIdBinomId($request['binom_click_id']);
        }

        $count = 0;
        if (isset($subscriptions)) {
            foreach ($subscriptions as $subscription){
                $resRebill = $this->rebillRepository->getRebilAdmin($subscription['session_id']);
                $finalRes[$count++] = ['subsriptions' => $subscription, 'rebill' => $resRebill];
            }
        }

        $this->saveLog('output', 'checkApiNumber', $finalRes);
        return $finalRes;
    }

    /**
     * Мёртвый код: роут /getRawDataAPI, вызывавший этот метод, удалён из routes/api.php —
     * недостижим. Судя по 'aggregatorName' => 'NTH' в ответе — наследие старой
     * NTH/mobile-gw интеграции, предшествовавшей текущему MediaPayPlus-флоу.
     */
    public function getRawDataAPIAction($request): bool|string
    {
        ini_set('memory_limit', -1);

        foreach ($request->all() as $key => $value) {
            $this->arr[$key] = htmlspecialchars(trim($value));
        }
        $operatorsData = $this->operatorRepository->selectOperatorsData();
        $servicesData = $this->serviceRepository->selectServicesData();

        $otResDeliveryChargeSMSOld = $this->deliveryChargeSMSRepository->loadOTResDeliveryChargeSMSOld($this->arr['date_start'], $this->arr['date_end']);
        $otResMessageChargeSMSOld = $this->deliveryMessageSMSRepository->loadOTResMessageChargeSMSOld($this->arr['date_start'], $this->arr['date_end']);
        $otResClickIdsOld = $this->deliveryChargeSMSRepository->loadOTResClickIdsOld($this->arr['date_start'], $this->arr['date_end']);
//        $otResUniqueIdsOld = $this->deliveryChargeSMSRepository->loadOTResUniqueIdsOld($this->arr['date_start'], $this->arr['date_end']);

        $otResDeliveryChargeSMSNew = $this->deliveryChargeSMSRepository->loadOTResDeliveryChargeSMS($this->arr['date_start'], $this->arr['date_end']);
        $otResMessageChargeSMSNew = $this->deliveryMessageSMSRepository->loadOTResMessageChargeSMS($this->arr['date_start'], $this->arr['date_end']);
        $otResClickIdsNew = $this->deliveryChargeSMSRepository->loadOTResClickIds($this->arr['date_start'], $this->arr['date_end']);
//        $otResUniqueIdsNew = $this->deliveryChargeSMSRepository->loadOTResUniqueIds($this->arr['date_start'], $this->arr['date_end']);

        $otResDeliveryChargeSMS = array_merge($otResDeliveryChargeSMSOld, $otResDeliveryChargeSMSNew);
        $otResMessageChargeSMS = array_merge($otResMessageChargeSMSOld, $otResMessageChargeSMSNew);
        $otResClickIds = array_merge($otResClickIdsOld, $otResClickIdsNew);
        $otResUniqueIds = [];

        $clickIdLogOld = $this->clickIdRepository->loadResClickIdLogOld($this->arr['date_start'], $this->arr['date_end']);
        $clickIdLogNew = $this->clickIdRepository->loadResClickIdLogNew($this->arr['date_start'], $this->arr['date_end']);

        $clickIdLog = array_merge($clickIdLogOld, $clickIdLogNew);

        $rebills = $this->rebillRepository->getRebillDateForAdminOld($this->arr['date_start'], $this->arr['date_end']);

        // @TODO выгрузка для подписок

        return json_encode([
            'aggregatorName' => 'NTH',
            'operatorsInformation' => $operatorsData,
            'servicesInformation' => $servicesData,
            'subscriptionsData' =>
                [
                    'ot' => [
                        'flow' => ['PSMS'],
                        'deliveryChargeSMS' => $otResDeliveryChargeSMS,
                        'messageChargeSMS' => $otResMessageChargeSMS,
                        'rebbils' => [],
                        'clickIds' => $otResClickIds,
                        'uniqueIds' => $otResUniqueIds,
                        'clickIdLog' => $clickIdLog
                    ],
                    'sb' => [
                        'flow' => ['PSMS'],
                        'deliveryChargeSMS' => [],
                        'messageChargeSMS' => [],
                        'rebbils' => $rebills,
                        'clickIds' => [],
                        'uniqueIds' => [],
                        'clickIdLog' => []
                    ]
                ],

        ]);
    }

    // Построчная CSV-выгрузка подписок (+ опционально ребиллов) с фильтрами
    // для /admin-raw-csv, см. skill raw-data-csv-export.
    public function getRawDataAPICSV($request) : false|string
    {
        $this->saveLog('stst', 'test', $request->input());
        $this->arr = [
            'start' => trim($request->input('start')),
            'end' => trim($request->input('end')),
            'subscription_type' => trim($request->input('subscription_type')),
            'partner_ids' => $request->input('partner_ids', []),
            'affiliate_ids' => $request->input('affiliate_ids', []),
            'service_names' => $request->input('service_names', []),
            'operator_codes' => $request->input('operator_codes', []),
            'partner_names' => $request->input('partner_names', []),
            'offer_names' => $request->input('offer_names', []),
            'with_rebills' => filter_var($request->input('with_rebills', true), FILTER_VALIDATE_BOOLEAN),
            'rev_share_data' => $request->input('rev_share_data', [])
        ];
        // fetchAsArray() substitutes company_id via offer_names_api/offer_names_direct
        // (split by the row's is_api flag), not the raw offer_names key — without this,
        // company_id substitution silently never happened. offer_names is one flat
        // {company_id: name} map from the caller, applied to both flows.
        $this->arr['offer_names_api'] = $this->arr['offer_names'];
        $this->arr['offer_names_direct'] = $this->arr['offer_names'];

        $resultSubscription = [];
        $resultRebills = [];

        if($this->arr['subscription_type'] == 'sbs'){

            $resultSubscription = array_merge(
                $this->deliveryChargeSMSRepository->getRawSubscriptionDataNew($this->arr),
            );
            if(array_key_exists('with_rebills', $this->arr) && $this->arr['with_rebills']){
                $resultRebills = array_merge(
                    $this->rebillRepository->getRawRebillDataNew($this->arr),
                );
            }
        } elseif ($this->arr['subscription_type'] == 'otm') {

            return json_encode(['subscriptions' => [], 'rebbils' => []]);
        }

        // $resultSubscription/$resultRebills default to [] above, so any subscription_type
        // other than 'sbs'/'otm' (missing, empty, typo) falls through to an empty result
        // instead of crashing on an undefined $results — confirmed live: a real caller hit
        // this with no subscription_type at all and got a 500.
        return json_encode(array_merge($resultSubscription, $resultRebills));
    }

    // HLR/carrier-check статистика (успех/неверный/всего) по дате/партнёру/аффилиату —
    // /getLookupData, не связано с SMS-биллингом, см. skill lookup-data-hlr.
    public function getLookupData($request): mixed
    {

        $this->arr = [
            'start' => trim($request->input('date_start')),
            'end' => trim($request->input('date_end')),
            'partner_ids' => $request->input('partner_ids', []),
            'affiliate_ids' => $request->input('affiliate_ids', []),
            'group_by' => $request->input('group_by', [])
        ];

        $hlrData = $this->clickIdRepository->loadHLRData($this->arr);

        return response()->json([
            'lookupData' => $hlrData
        ]);
    }

    // Дневная воронка (лиды → списания → доход) по дате/оператору/сервису —
    // /report-data, см. skill report-daily-funnel.
    public function getReportDailyData($request) : array
    {
        $filters = [
            'partner_ids'   => $request['partner_ids']??[],
            'affiliate_ids' => $request['affiliate_ids']??[],
            'offer_ids'     => $request['offer_ids']??[],
            'service_names' => $request['service_names']??[],
            'operator_codes' => $request['operator_codes']??[],
            'with_rebills' => $request['with_rebills']??[]
        ];

        $resultSubscription = $this->deliveryChargeSMSRepository->getReportDataSubscription(
            $request['start'],
            $request['end'],
            $filters
        );

        return $resultSubscription;

    }

    // Отчёт по сессиям с ребиллами: одна строка на подписку (не на дату, в отличие
    // от getReportDailyData выше) — /report-rebills, см. skill report-rebills-per-session.
    public function getReportDataWithRebills($request) : array
    {

        ini_set('memory_limit', '-1');

        // Формирование фильтров для запроса
        $filters = [
            'partner_ids'   => $request['partner_ids'] ?? [], // Список идентификаторов партнеров
            'affiliate_ids' => $request['affiliate_ids'] ?? [], // Список идентификаторов аффилиатов
            'service_names' => $request['service_names'] ?? [], // Список названий сервисов
            'operator_codes' => $request['operator_codes'] ?? [] // Список кодов операторов
        ];

        $result = $this->deliveryChargeSMSRepository->getReportDataSubscriptionWithRebills(
            $request['start'],
            $request['end'],
            $filters
        );

        return $result;

    }
}
