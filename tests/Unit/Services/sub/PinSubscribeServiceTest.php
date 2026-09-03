<?php

namespace Tests\Unit\Services\sub;

use App\Enums\StatusEnum;
use App\Library\TMTAPI;
use App\Repositories\Interfaces\BlackListRepositoryInterface;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use App\Services\sub\PinSubscribeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * PinSubscribeService currently only implements addNumber() (see the class'
 * PinSubscribeServiceInterface). checkPin(), sendCloseSubscriptionRequest(),
 * closeSubscription(), closeSubscription2() and antifraudGetJs() are still called
 * by PinSubscribeController but are NOT implemented on this class anymore -
 * calling them throws "Call to undefined method" at runtime. That's a real
 * production bug (see CLAUDE.md's "Known gaps" section / the Postman collection's
 * notes on those routes), not something a test should paper over, so this file
 * only tests addNumber() - the one method that actually exists.
 */
class PinSubscribeServiceTest extends TestCase
{
    private MockInterface $serviceRepository;

    private MockInterface $deliveryChargeSMSRepository;

    private MockInterface $sessionClickIdRepository;

    private MockInterface $clickIdRepository;

    private MockInterface $blackListRepository;

    private MockInterface $tmtAPI;

    private PinSubscribeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');

        $this->serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $this->deliveryChargeSMSRepository = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $this->sessionClickIdRepository = Mockery::mock(SessionClickIdRepositoryInterface::class);
        $this->clickIdRepository = Mockery::mock(ClickIdRepositoryInterface::class);
        $this->blackListRepository = Mockery::mock(BlackListRepositoryInterface::class);
        $this->tmtAPI = Mockery::mock(TMTAPI::class);

        $this->service = new PinSubscribeService(
            $this->serviceRepository,
            $this->deliveryChargeSMSRepository,
            $this->sessionClickIdRepository,
            $this->clickIdRepository,
            Mockery::mock(TestNumbersRepositoryInterface::class),
            Mockery::mock(DeliveryMessageSMSRepositoryInterface::class),
            $this->blackListRepository,
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function makeRequest(array $data): Request
    {
        return Request::create('/api/confirm-mo-generation', 'POST', $data);
    }

    private function realTmtResponse(): array
    {
        // captured verbatim from storage/logs/custom/sub/2026/07/getOperatorTMT.log
        return [
            'number' => 306900000001,
            'current_carrier' => ['lrn' => null, 'mcc' => '202', 'mnc' => '10', 'name' => 'Wind Hellas Telecommunications', 'spid' => '30572', 'ocn' => null],
            'original_carrier' => ['mcc' => '202', 'mnc' => '10', 'name' => 'Wind Hellas Telecommunications', 'spid' => '30572', 'ocn' => null],
            'ported' => false,
            'status' => 0,
            'status_message' => 'Success',
            'type' => 'mobile',
        ];
    }

    public function test_blocked_number_returns_block_status_without_calling_tmt(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->with('306900000001', 'subscription')->andReturn(0);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->never();
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once()->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '306900000001', 'service' => 'grsvc', 'clickid' => 'c1']),
            $this->tmtAPI,
        )->getData(true);

        $this->assertEquals(StatusEnum::BLOCK->value, $data['serviceConfiguration']['status']);
        $this->assertEquals('Number is blocked', $data['serviceConfiguration']['statusText']);
    }

    public function test_tmt_failure_returns_error_operator_result(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->andReturn([
            'status' => 1,
            'status_message' => 'Operator not found',
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->never();
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once()->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '306900000001', 'service' => 'grsvc', 'clickid' => 'c1']),
            $this->tmtAPI,
        )->getData(true);

        $this->assertEquals(StatusEnum::ERROR->value, $data['status']);
        $this->assertEquals(StatusEnum::ERROR->value, $data['operatorResult']['status']);
        $this->assertEquals('Operator not found', $data['operatorResult']['statusText']);
    }

    public function test_unknown_service_returns_service_not_found(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->andReturn($this->realTmtResponse());
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->with('unknown-service')->andReturn(null);
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->never();
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once()->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '306900000001', 'service' => 'unknown-service', 'clickid' => 'c1']),
            $this->tmtAPI,
        )->getData(true);

        $this->assertEquals(StatusEnum::ERROR->value, $data['status']);
        $this->assertEquals(StatusEnum::SERVICE_NOT_FOUND->value, $data['serviceConfiguration']['status']);
    }

    public function test_new_number_returns_success_and_operator_detected(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->with('306900000001', 'subscription')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->with('306900000001', 'test')->andReturn($this->realTmtResponse());
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn(['serviceId' => 36, 'businessNumber' => '54999', 'keywordName' => 'AI']);
        $this->blackListRepository->shouldReceive('getBlackList')->with('306900000001')->andReturn(null);
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->with('306900000001', 'grsvc')->andReturn(null);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->with('test')->andReturn(null);

        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')
            ->once()
            ->with(
                Mockery::pattern('/^GR.+test$/'),
                'operator detected',
                'test',
                null,
                '306900000001',
                '203.0.113.30',
                '20210',
                StatusEnum::SUCCESS->value,
                'grsvc',
            )
            ->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest([
                'msisdn' => '306900000001',
                'service' => 'grsvc',
                'clickid' => 'test',
                'userip' => '203.0.113.30',
            ]),
            $this->tmtAPI,
        )->getData(true);

        // matches the response actually logged in storage/logs/custom/sub/2026/07/smsAuthorize.log
        $this->assertEquals(StatusEnum::SUCCESS->value, $data['status']);
        $this->assertEquals('20210', $data['operatorResult']['nwc']);
        $this->assertEquals('Wind Hellas Telecommunications', $data['operatorResult']['operatorName']);
        $this->assertEquals(StatusEnum::SUCCESS->value, $data['sendDataResult']['status']);
        $this->assertEquals('operator detected', $data['sendDataResult']['statusText']);
    }

    public function test_recently_subscribed_number_returns_already_exist(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->andReturn($this->realTmtResponse());
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(['serviceId' => 36]);
        $this->blackListRepository->shouldReceive('getBlackList')->andReturn(null);
        // charged within the last 3 days -> counts as "already subscribed"
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->andReturn([
            'last_send_sms_time' => date('Y-m-d H:i:s', strtotime('-1 day')),
        ]);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once()->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '306900000001', 'service' => 'grsvc', 'clickid' => 'c1']),
            $this->tmtAPI,
        )->getData(true);

        $this->assertEquals(StatusEnum::ALREADY_EXIST->value, $data['sendDataResult']['status']);
        $this->assertEquals('User is already subscribed', $data['sendDataResult']['statusText']);
    }

    public function test_subscription_older_than_days_access_is_treated_as_new(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->andReturn($this->realTmtResponse());
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(['serviceId' => 36]);
        $this->blackListRepository->shouldReceive('getBlackList')->andReturn(null);
        // last charge was 10 days ago -> outside the 3-day window, so this is NOT "already subscribed"
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->andReturn([
            'last_send_sms_time' => date('Y-m-d H:i:s', strtotime('-10 days')),
        ]);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once()->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '306900000001', 'service' => 'grsvc', 'clickid' => 'c1']),
            $this->tmtAPI,
        )->getData(true);

        $this->assertEquals(StatusEnum::SUCCESS->value, $data['sendDataResult']['status']);
        $this->assertEquals('operator detected', $data['sendDataResult']['statusText']);
    }

    public function test_blacklisted_number_is_treated_as_already_subscribed_without_querying_delivery_charge(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->andReturn($this->realTmtResponse());
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(['serviceId' => 36]);
        $this->blackListRepository->shouldReceive('getBlackList')->with('306900000001')->andReturn([['id' => 1]]);
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->never();
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once()->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '306900000001', 'service' => 'grsvc', 'clickid' => 'c1']),
            $this->tmtAPI,
        )->getData(true);

        $this->assertEquals(StatusEnum::ALREADY_EXIST->value, $data['sendDataResult']['status']);
    }

    public function test_hardcoded_test_number_skips_the_subscription_check(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->andReturn(array_merge($this->realTmtResponse(), ['number' => 48781079504]));
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(['serviceId' => 36]);
        $this->blackListRepository->shouldReceive('getBlackList')->with('48781079504')->andReturn(null);
        // hardcoded in PinSubscribeService::checkNumberSubscription() -> checkMsisdnSubscribe must never be hit
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->never();
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once()->andReturn(1);

        $data = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '48781079504', 'service' => 'grsvc', 'clickid' => 'c1']),
            $this->tmtAPI,
        )->getData(true);

        $this->assertEquals(StatusEnum::SUCCESS->value, $data['sendDataResult']['status']);
    }

    public function test_passes_click_id_log_id_to_session_when_click_log_exists(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->once()->andReturn($this->realTmtResponse());
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(['serviceId' => 36]);
        $this->blackListRepository->shouldReceive('getBlackList')->andReturn(null);
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->andReturn(null);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->with('c1')->andReturn(['id' => 42]);

        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')
            ->once()
            ->with(
                Mockery::type('string'),
                Mockery::type('string'),
                'c1',
                42,
                Mockery::any(),
                Mockery::any(),
                Mockery::any(),
                Mockery::any(),
                Mockery::any(),
            )
            ->andReturn(1);

        $this->service->addNumber(
            $this->makeRequest(['msisdn' => '306900000001', 'service' => 'grsvc', 'clickid' => 'c1']),
            $this->tmtAPI,
        );
    }
}
