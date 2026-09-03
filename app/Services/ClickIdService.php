<?php

namespace App\Services;

use App\Jobs\insertClickIdAPI;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\PartnerSetupRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\UserAgentRepositoryInterface;
use App\Services\Interfaces\ClickIdServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;

/**
 * Приём и хранение кликов с лендингов/API партнёров (click_ids_log/*_temp),
 * привязка User-Agent к клику. Не связан напрямую с MediaPayPlus SMS-флоу —
 * это трекинг-слой, который используют репорты и постбэки.
 */
class ClickIdService extends MainService implements ClickIdServiceInterface
{
    public array $arr = [];
    private ClickIdRepositoryInterface $clickIdRepository;
    private ServiceRepositoryInterface $serviceRepository;
    private PartnerSetupRepositoryInterface $partnerSetupRepository;
    protected UserAgentRepositoryInterface $userAgentRepository;

    public function __construct(
        ClickIdRepositoryInterface $clickIdRepository,
        ServiceRepositoryInterface $serviceRepository,
        PartnerSetupRepositoryInterface $partnerSetupRepository,
        UserAgentRepositoryInterface $userAgentRepository
    )
    {
        parent::__construct();
        $this->clickIdRepository = $clickIdRepository;
        $this->serviceRepository = $serviceRepository;
        $this->partnerSetupRepository = $partnerSetupRepository;
        $this->userAgentRepository = $userAgentRepository;
    }


    // Пишет клик сразу в две таблицы: *_temp (временная/рабочая) и постоянную —
    // одними и теми же данными, обе синхронно в рамках одного запроса.
    public function clickIdService($request)
    {
        $data = $request->all();
        $idUserAgent = null;

        if (array_key_exists('userAgent', $data) && $data['userAgent'] != 'unknown') {

            $idUserAgent = $this->getIdAgent($data);

        }

       $this->clickIdRepository->createClickIdLogTemp(
            $request->core_click_id,
            $request->binom_click_id,
            $request->aff_click_id,
            $request->affiliate_id,
            $request->pid,
            $request->sub2, //source_id
            $request->company_id,
//            $request->service,
            $request->sub1,
            $request->sub2,
            $request->sub3,
            $request->sub4,
            $request->sub5,
            $request->os_name??null,
            $idUserAgent
        );

            $this->clickIdRepository->createClickIdLog(
            $request->core_click_id,
            $request->binom_click_id,
            $request->aff_click_id,
            $request->affiliate_id,
            $request->pid,
            $request->sub2, //source_id
            $request->company_id,
//            $request->service,
            $request->sub1,
            $request->sub2,
            $request->sub3,
            $request->sub4,
            $request->sub5,
            $request->os_name??null,
            $idUserAgent
        );

        return Response::json(['code' => 'SUCCESS'], 200);
    }


    // API-вариант того же трекинга кликов (не с лендинга, а от партнёра напрямую) —
    // пишет в *_api таблицы, ответ всегда "успех" вне зависимости от результата записи.
    public function insertClickIdAPI($request)
    {
        $data = $request->all();
        if (array_key_exists('userAgent', $data) && $data['userAgent'] != 'unknown') {

            $idUserAgent = $this->getIdAgent($data);

            $data['idUserAgent'] = $idUserAgent;

        }

        $this->clickIdRepository->createClickIdAPI($data);
        $this->clickIdRepository->createClickIdAPITemp($data);


        $resCheckAccess = json_encode([
            'status' => 200,
            'sendDataResult' => [
                'status' => 200,
                'statusText' => 'OK',
            ],
            'serviceConfiguration' => [
                'status' => 200,
                'statusText' => 'OK',
            ]
        ]);

        http_response_code(200);

        return $resCheckAccess;
    }

    /**
     * @return string
     */
    // Cron-джоба переноса *_temp кликов старше 2 дней в постоянную таблицу.
    // sleep(60) держит запрос открытым минуту между переносом и удалением —
    // видимо, буфер на случай гонки с параллельной записью, не убирать без проверки.
    public function insertClickLogTemp(): string
    {
        $this->saveLog('cron', 'test', 'table clickId_log cleared');
        $this->clickIdRepository->insertClickLogTemp(2);
        sleep(60);
        $this->clickIdRepository->deleteClickLog(2);
        return 'table clickId_log cleared';
    }

    // Прямая чистка click_ids_log от строк старше 2 дней (без переноса, в отличие
    // от insertClickLogTemp выше) — отдельная cron-задача ротации.
    public function delClickLog(): string
    {

        DB::table('click_ids_log')
            ->whereRaw('click_ids_log.come_in_time < NOW() - INTERVAL ? DAY', [2])
            ->delete();

        return 'table clickId_log cleared';
    }

    /**
     * @param $data
     * @return int
     */
    // Парсит строку User-Agent (через ParseUserAgentTrait) и сохраняет вместе с IP,
    // возвращает id уже сохранённой записи — используется как FK в click-логах.
    public function getIdAgent($data): int
    {
        $userAgentData = $this->parseUserAgent($data['userAgent']);

        if (array_key_exists('ip', $data)) {
            $ip = $data['ip'];
        } else {
            $ip = 'unknown';
        }

        $userAgentData['ip'] = $ip;
        $userAgentData['row'] = $data['userAgent'];

        return $this->userAgentRepository->addUserAgent($userAgentData);
    }

}
