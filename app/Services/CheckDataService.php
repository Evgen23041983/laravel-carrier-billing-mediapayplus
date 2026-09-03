<?php

namespace App\Services;

use App\Repositories\BlackListRepository;
use App\Repositories\ClickIdRepository;
use App\Repositories\Interfaces\BlackListRepositoryInterface;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use App\Repositories\Interfaces\UserFlagRepositoryInterface;
use App\Services\Interfaces\CheckDataServiceInterface;
use http\Env\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use App\Jobs\insertEventJob;

/**
 * Публичные проверки доступа/блокировок: есть ли у номера доступ к контенту
 * (checkMsisdn), активен ли uniqueid-флаг (checkUniqueId), блокировка номера
 * саппортом (blockNumber), чёрный список (addBlackList).
 */
class CheckDataService extends MainService implements CheckDataServiceInterface
{
    private DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository;
    private TestNumbersRepositoryInterface $testNumbersRepository;
    private UserFlagRepositoryInterface $userFlagRepository;
    private ServiceRepositoryInterface $serviceRepository;
    private BlackListRepositoryInterface $blackListRepository;
    private ClickIdRepositoryInterface $clickIdRepository;

    public function __construct(
        DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        TestNumbersRepositoryInterface $testNumbersRepository,
        UserFlagRepositoryInterface $userFlagRepository,
        ServiceRepositoryInterface $serviceRepository,
        BlackListRepositoryInterface $blackListRepository,
        ClickIdRepositoryInterface $clickIdRepository
    )
    {
        parent::__construct();
        $this->deliveryChargeSMSRepository = $deliveryChargeSMSRepository;
        $this->testNumbersRepository = $testNumbersRepository;
        $this->userFlagRepository = $userFlagRepository;
        $this->serviceRepository = $serviceRepository;
        $this->blackListRepository = $blackListRepository;
        $this->clickIdRepository = $clickIdRepository;
    }

    /**
     * Проверка доступа к платному контенту по номеру — вызывается со стороны портала,
     * не связана с DN/MO-флоу MediaPayPlus. 200 — доступ есть, 401 — не подписан.
     */
    public function checkMsisdn($request): bool|string
    {
        $this->saveLog('input data', 'user_flag', $request->all());
        $rawNumber = $request->input('number');
        $cleaned = preg_replace('/^0+/', '', ltrim($rawNumber, '+'));
        $number =  $cleaned;

        $this->saveLog('$number', 'user_flag', $number);
        $unqId = $this->checkNumberSubscription($number);

//        $noCharge = $this->deliveryChargeSMSRepository->getSessionId($number);
//        $this->saveLog('$noCharge', 'user_flag', $noCharge);
//        if (!empty($noCharge)) {
//            $this->saveLog('code', 'user_flag', json_encode(['code' => 402]));
//            return json_encode(['code' => 402]); // если юзер подписан, но нет снятия денег
//        } else {
        if($unqId) {
            $this->saveLog('code', 'user_flag', json_encode(['code' => 200]));
//            return json_encode(['code' => 200, 'message' => 'OK']);  //если юзер подписан или есть доступ к контенту
            return json_encode(['code' => 200, 'text' => "OK"]);
        } else {
            $this->saveLog('code', 'user_flag', json_encode(['code' => 401]));

            return json_encode([
                'code' => 401,
                'message' => 'User is not subscribed',
            ], 401);  //если вообще не подписан
        }
//        }

//        if($unqId) {
//            $this->saveLog('code', 'user_flag', json_encode(['code' => 200]));
//            echo json_encode(['code' => 200, 'text' => 'OK']);  //если юзер подписан или есть доступ к контенту
//        } elseif (empty($noCharge)) {
//
//            $this->saveLog('code', 'user_flag', json_encode(['code' => 402]));
//            echo json_encode(['code' => 402]); // если юзер подписан, но нет снятия денег
//        } else {
//            $this->saveLog('code', 'user_flag', json_encode(['code' => 401]));
//            echo json_encode(['code' => 401]);  //если вообще не подписан
//        }

    }

    // Тестовые номера всегда пропускаются (доступ не проверяется). Иначе — активен,
    // если есть подтверждённое списание и оно не старше 1 дня.
    private function checkNumberSubscription($number): int
    {
        $already = 0;
        $testNumbers = $this->testNumbersRepository->getTestNumbers();

        if (!in_array($number, $testNumbers)) {

            $resCheckMsisdn = $this->deliveryChargeSMSRepository->checkMsisdn($number);

            if ($resCheckMsisdn) {
                $isSub = $this->deliveryChargeSMSRepository->getSubscribedByNumber($number);

                if(isset($isSub) && $isSub) {
                    return true;
                }

//                $subscribedCount = $this->deliveryChargeSMSRepository->subscribedCount($number);

//                $isBlackList = $this->blackListRepository->getBlackList($number);
                $dateBefore =  Date('Y-m-d', strtotime("-". 1 ." days"));
                $timeBefore = $dateBefore . Date(' H:i:s');
                if ((strtotime($resCheckMsisdn['last_send_sms_time'])) > strtotime($timeBefore)) {
                    $already = 1;
                }
            }
        }
        return $already;
    }

    // Проверка/активация флага доступа по uniqueid (не MSISDN) — отдельный механизм
    // авторизации доступа к контенту, используемый порталом.
    public function checkUniqueId($request)
    {
        if(empty($request['uniqueid'])) {
            return response()->json(['code' => 400, 'text' => "The uniqueid field is required."], 400);
        }
        $userFlag = $this->userFlagRepository->getUserFlagData($request['uniqueid']);

        $this->saveLog('input UNIQUE _ID', 'user_flag', ['ALL' => $request->all(), 'userFlag' => $userFlag]);

        if ($userFlag){

            $this->userFlagRepository->updateUserFlag($userFlag['id']);

            if ($userFlag['is_active'] == 1) {
                return response()->json(['code' => 200, 'text' => "OK"]);
            } else {
                return response()->json(['code' => 401, 'text' => "Unauthorized"], 401);
            }
        } else {
            return response()->json(['code' => 400, 'text' => "Error uniqueid " . $request['uniqueid']], 400);
        }
    }

    /**
     * @param $request
     * @return JsonResponse
     */
    public function addBlackList($request): JsonResponse
    {
        $this->blackListRepository->addBlackList($request['number']);
        return response()->json(['code' => 200, 'text' => "OK"]);
    }

    /**
     * @param $request
     * @return JsonResponse
     */
    // Отмечает клик как "кнопка нажата" — либо по внутреннему clickId, либо по
    // партнёрскому (partnerClickId), в зависимости от того, что передал вызывающий.
    public function updateClickButton($request): JsonResponse
    {
        if (isset($request->clickId)) {
            $clickId = $request->clickId;
            $this->clickIdRepository->updateClickButton($clickId);
            return response()->json(['response' => 'ok', 'code' => 200, 'message' => 'Correct data']);
        }
        else if(isset($request->partnerClickId)) {
            $clickId = $request->partnerClickId;
            $this->clickIdRepository->updateClickButtonApi($clickId);
            return response()->json(['response' => 'ok', 'code' => 200, 'message' => 'Correct data']);
        }
        else {
            return response()->json(['response' => 'ok', 'code' => 500, 'message' => 'Correct data']);
        }
    }

    // Саппорт-инструмент: блокировка номера и/или отключение доступа к контенту,
    // отдельно для onetime и subscription сервисов.
    public function blockNumber($request): JsonResponse
    {
        $this->saveLog('input', 'blocked', $request);
        $isUserBlocked['is_blocked'] = '';
        $isContentBlocked = '';
        $otUserId = '';
        $subUserId ='';
        $number = $request['number'];
        if (substr($number, 0, 2) === "00") {
            $number = substr($number, 2);
        }
        $this->saveLog('input', 'blocked', $number);
        if ($number && isset($request['is_user_active']) !== null && $request['type_sub'] == 'onetime') {
            $isUserBlocked= $this->blackListRepository->blockNumber($number, $request['is_user_active'], 'onetime');
        }

        if ($number && isset($request['is_user_active']) !== null && $request['type_sub'] == 'subscription') {
            $isUserBlocked= $this->blackListRepository->blockNumber($number, $request['is_user_active'], 'subscription');
        }

        if ($number && isset($request['is_content_allowed']) !== null && $request['type_sub'] == 'onetime') {

            $otUserId = $this->userFlagRepository->getUserFlagIdOt($number, $request['serviceName']);

            if ($otUserId) {
                $isContentBlocked = $this->userFlagRepository->updateUserFlagNoActive($otUserId, $request['is_content_allowed']);
            }

        }

        if ($number && isset($request['is_content_allowed']) !== null && $request['type_sub'] == 'subscription') {
            $subUserId = $this->userFlagRepository->getUserFlagIdSub($number, $request['serviceName']);

            if ($subUserId) {
                $isContentBlocked = $this->userFlagRepository->updateUserFlagNoActive($subUserId, $request['is_content_allowed']);
            }
        }

        return response()->json(['status' => 200, 'is_user_active' => $isUserBlocked['is_blocked'], 'is_content_allowed' => $isContentBlocked]);
    }

    // Асинхронно (после ответа клиенту) кладёт событие трекинга в очередь —
    // не блокирует запрос ожиданием записи в БД.
    public function insertEvents($request)
    {
        insertEventJob::dispatchAfterResponse([
            'pub_id' => $request->input('pub_id'),
            'partner_id' => $request->input('partner_id'),
            'event_type' => $request->input('event_type'),
            'company' => $request->input('company'),
            'os' => $request->input('os') ?? 'unknown',
        ]);

        return response()->json(['status' => 200, 'code' => 'SUCCESS']);
    }
}
