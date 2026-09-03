<?php

namespace Tests\Feature\Sub;

use App\Library\TMTAPI;
use App\Repositories\Interfaces\BlackListRepositoryInterface;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/confirm-mo-generation (PinSubscribeController::addNumber).
 * The old path /api/confirm-pin-generation is kept as an alias — see routes/api.php.
 *
 * Request/response fixtures below are taken verbatim from real traffic captured in
 * storage/logs/custom/sub/2026/07/smsAuthorize.log and getOperatorTMT.log, so the
 * "known good" test asserts against the exact response the app produced in the wild.
 */
class ConfirmPinGenerationTest extends TestCase
{
    private const REAL_REQUEST = [
        'msisdn' => '306900000001',
        'clickid' => 'test',
        'service' => 'grsvc',
        'userip' => '203.0.113.30',
        'url' => 'https://landings.example/edc/youbster/general/asd/lp3_tr_ypdvgf/?clickid=ua4et8&trackingid=d4onsbavrftc738b9c40&affclickid={click_id}&sub1={pub_id}&sub4={sub_3}&sub5={gclid}&ssid={ssid}',
    ];

    // real TMT response for a Wind Hellas number, from getOperatorTMT.log
    private const REAL_TMT_RESPONSE = [
        'number' => 306900000001,
        'current_carrier' => ['lrn' => null, 'mcc' => '202', 'mnc' => '10', 'name' => 'Wind Hellas Telecommunications', 'spid' => '30572', 'ocn' => null],
        'original_carrier' => ['mcc' => '202', 'mnc' => '10', 'name' => 'Wind Hellas Telecommunications', 'spid' => '30572', 'ocn' => null],
        'ported' => false,
        'status' => 0,
        'status_message' => 'Success',
        'type' => 'mobile',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('api-key', 'test-admin-key');
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');

        // Unused by addNumber() but required to construct PinSubscribeService via the container.
        $this->app->instance(TestNumbersRepositoryInterface::class, Mockery::mock(TestNumbersRepositoryInterface::class));
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, Mockery::mock(DeliveryMessageSMSRepositoryInterface::class));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_returns_operator_and_service_for_a_known_number(): void
    {
        $tmt = Mockery::mock(TMTAPI::class);
        $tmt->shouldReceive('getOperatorTMT')->once()->with('306900000001', 'test')->andReturn(self::REAL_TMT_RESPONSE);
        $this->app->instance(TMTAPI::class, $tmt);

        $blackList = Mockery::mock(BlackListRepositoryInterface::class);
        $blackList->shouldReceive('getBlockNumber')->with('306900000001', 'subscription')->andReturn(1);
        $blackList->shouldReceive('getBlackList')->with('306900000001')->andReturn(null);
        $this->app->instance(BlackListRepositoryInterface::class, $blackList);

        $serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $serviceRepository->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn([
            'serviceId' => 36,
            'serviceName' => 'CinemAI',
            'keywordName' => 'AI',
            'stopName' => 'STOP',
            'businessNumber' => '54999',
        ]);
        $this->app->instance(ServiceRepositoryInterface::class, $serviceRepository);

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('checkMsisdnSubscribe')->with('306900000001', 'grsvc')->andReturn(null);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $clickId = Mockery::mock(ClickIdRepositoryInterface::class);
        $clickId->shouldReceive('getClickIdLog')->with('test')->andReturn(null);
        $this->app->instance(ClickIdRepositoryInterface::class, $clickId);

        $sessionClickId = Mockery::mock(SessionClickIdRepositoryInterface::class);
        $sessionClickId->shouldReceive('createSessionClickId')->once()->andReturn(1);
        $this->app->instance(SessionClickIdRepositoryInterface::class, $sessionClickId);

        $response = $this->postJson('/api/confirm-mo-generation', self::REAL_REQUEST);

        // Matches the exact response body logged in storage/logs/custom/sub/2026/07/smsAuthorize.log
        $response->assertOk()->assertExactJson([
            'status' => 200,
            'operatorResult' => [
                'status' => 200,
                'statusText' => 'Success',
                'nwc' => '20210',
                'operatorName' => 'Wind Hellas Telecommunications',
            ],
            'sendDataResult' => [
                'status' => 200,
                'statusText' => 'operator detected',
            ],
            'serviceConfiguration' => [
                'status' => 200,
                'statusText' => 'service name grsvc',
            ],
            'businessNumber' => '54999',
            'keyword' => 'AI',
        ]);
    }

    public function test_returns_already_exist_when_number_was_recently_charged(): void
    {
        $tmt = Mockery::mock(TMTAPI::class);
        $tmt->shouldReceive('getOperatorTMT')->once()->andReturn(self::REAL_TMT_RESPONSE);
        $this->app->instance(TMTAPI::class, $tmt);

        $blackList = Mockery::mock(BlackListRepositoryInterface::class);
        $blackList->shouldReceive('getBlockNumber')->andReturn(1);
        $blackList->shouldReceive('getBlackList')->andReturn(null);
        $this->app->instance(BlackListRepositoryInterface::class, $blackList);

        $this->app->instance(ServiceRepositoryInterface::class, tap(Mockery::mock(ServiceRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getServiceDataByNameLP')->andReturn(['serviceId' => 36, 'keywordName' => 'AI', 'stopName' => 'STOP']);
        }));

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        // A non-empty row with a recent last_send_sms_time means "already subscribed".
        $deliveryCharge->shouldReceive('checkMsisdnSubscribe')->andReturn([
            'last_send_sms_time' => date('Y-m-d H:i:s'),
        ]);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $this->app->instance(ClickIdRepositoryInterface::class, tap(Mockery::mock(ClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getClickIdLog')->andReturn(null);
        }));

        $sessionClickId = Mockery::mock(SessionClickIdRepositoryInterface::class);
        $sessionClickId->shouldReceive('createSessionClickId')->once()->andReturn(1);
        $this->app->instance(SessionClickIdRepositoryInterface::class, $sessionClickId);

        $response = $this->postJson('/api/confirm-mo-generation', self::REAL_REQUEST);

        $data = $response->assertOk()->json();
        $this->assertEquals(420, $data['sendDataResult']['status']);
        $this->assertEquals('User is already subscribed', $data['sendDataResult']['statusText']);
    }

    public function test_returns_blocked_when_number_is_blacklisted(): void
    {
        // TMT must not be called at all when the number is blocked up front.
        $tmt = Mockery::mock(TMTAPI::class);
        $tmt->shouldReceive('getOperatorTMT')->never();
        $this->app->instance(TMTAPI::class, $tmt);

        $blackList = Mockery::mock(BlackListRepositoryInterface::class);
        $blackList->shouldReceive('getBlockNumber')->with('306900000001', 'subscription')->andReturn(0);
        $this->app->instance(BlackListRepositoryInterface::class, $blackList);

        $this->app->instance(ClickIdRepositoryInterface::class, tap(Mockery::mock(ClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getClickIdLog')->andReturn(null);
        }));

        $sessionClickId = Mockery::mock(SessionClickIdRepositoryInterface::class);
        $sessionClickId->shouldReceive('createSessionClickId')->once()->andReturn(1);
        $this->app->instance(SessionClickIdRepositoryInterface::class, $sessionClickId);

        $response = $this->postJson('/api/confirm-mo-generation', self::REAL_REQUEST);

        $data = $response->assertOk()->json();
        $this->assertEquals(403, $data['serviceConfiguration']['status']);
        $this->assertEquals('Number is blocked', $data['serviceConfiguration']['statusText']);
    }

    public function test_returns_400_when_msisdn_and_service_are_missing(): void
    {
        $response = $this->postJson('/api/confirm-mo-generation', ['clickid' => 'test']);

        $response->assertStatus(400)->assertJson(['status' => 'error']);
    }

    public function test_old_confirm_pin_generation_path_still_works_as_an_alias(): void
    {
        // Landing pages may not all be switched over to /confirm-mo-generation yet — see
        // routes/api.php. Same controller action, same validation, just the old path.
        $response = $this->postJson('/api/confirm-pin-generation', ['clickid' => 'test']);

        $response->assertStatus(400)->assertJson(['status' => 'error']);
    }
}
