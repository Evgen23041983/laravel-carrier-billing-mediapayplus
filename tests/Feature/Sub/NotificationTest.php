<?php

namespace Tests\Feature\Sub;

use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\UserFlagRepositoryInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/sub/notification (ReportController::notification),
 * the MediaPayPlus MO callback. Request shapes and the MediaPayPlus sendMessage
 * response are taken from storage/logs/custom/sub/2026/07/notification.log and
 * mediapayplus.log.
 */
class NotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');

        config([
            'mediapayplus.base_url' => 'https://dc.mediapayplus.com',
            'mediapayplus.default_shortcode' => '19999',
            'mediapayplus.free_shortcode' => '54999',
            'mediapayplus.shortcodes' => ['19000' => 0.57, '19999' => 2.29, '54999' => 0.00],
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_optin_keyword_creates_charge_and_sends_welcome_mt(): void
    {
        // real MO input, from notification.log
        $payload = ['msisdn' => '306900000002', 'mnc' => '1', 'message' => 'AI'];

        $this->app->instance(SessionClickIdRepositoryInterface::class, tap(Mockery::mock(SessionClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSessionIdByMsisdn')->with('306900000002')->andReturn([
                'service' => 'grsvc',
                'session_id' => 'GR4t2t3XrBjg260708test',
                'click_id' => 'test',
                'disable_postback' => 0,
            ]);
        }));

        $this->app->instance(ServiceRepositoryInterface::class, tap(Mockery::mock(ServiceRepositoryInterface::class), function ($m) {
            // shape matches serviceData logged in postBack.log, minus the MediaPayPlus password field
            $m->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn([
                'serviceId' => 1,
                'serviceName' => 'CinemAI',
                'channel_id' => 36,
                'keywordName' => 'AI',
                'stopName' => 'STOP',
                'message' => 'Welcome to our service',
            ]);
        }));

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('checkMsisdnSubscribe')->with('306900000002', 'grsvc')->andReturn(null);
        $deliveryCharge->shouldReceive('createDeliveryChargeSms')->once()->andReturn(27);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $this->app->instance(UserFlagRepositoryInterface::class, tap(Mockery::mock(UserFlagRepositoryInterface::class), function ($m) {
            $m->shouldReceive('addAndGetUserFlag')->once()->andReturn(5);
        }));

        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryMessageSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('createDeliveryMessageSMSSub')->twice()->andReturn(true);
        }));

        $this->app->instance(OperatorRepositoryInterface::class, tap(Mockery::mock(OperatorRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getOperatorIdById')->with('1')->andReturn(['connection_id' => 3, 'code' => '20201']);
        }));

        // no click log on record for this session -> postback is skipped
        $this->app->instance(ClickIdRepositoryInterface::class, tap(Mockery::mock(ClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getClickIdLog')->with('test')->andReturn(null);
        }));

        // real MediaPayPlus sendMessage response, from mediapayplus.log
        Http::fake([
            'dc.mediapayplus.com/sendMessage' => Http::response(
                json_encode(['status' => 1, 'messageId' => 'a01169f1-13be-4242-81da-5f499d837407', 'referenceId' => 'GR4t2t3XrBjg260708test']),
                200,
            ),
        ]);

        $response = $this->postJson('/api/sub/notification', $payload);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        Http::assertSent(fn ($request) => $request->url() === 'https://dc.mediapayplus.com/sendMessage'
            && $request['msisdn'] === '306900000002'
            && $request['shortcode'] === '19999');
    }

    public function test_optout_keyword_unsubscribes_and_sends_free_confirmation_mt(): void
    {
        $payload = ['msisdn' => '306900000002', 'mnc' => '1', 'message' => 'STOP'];

        $this->app->instance(SessionClickIdRepositoryInterface::class, tap(Mockery::mock(SessionClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSessionIdByMsisdn')->andReturn(['service' => 'grsvc']);
        }));

        $this->app->instance(ServiceRepositoryInterface::class, tap(Mockery::mock(ServiceRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getServiceDataByNameLP')->andReturn([
                'serviceId' => 1,
                'serviceName' => 'CinemAI',
                'channel_id' => 36,
                'stopName' => 'STOP',
                'keywordName' => 'AI',
            ]);
            $m->shouldReceive('getMessageByType')->once()->with(1, 'goodbye')->andReturn('H DIAGRAFH SAS EXEI OLOKLIROTHEI');
        }));

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('updateIsUnsubscribedMsisdn')->once()->with('306900000002');
        $deliveryCharge->shouldReceive('createDeliveryChargeSms')->never();
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $this->app->instance(OperatorRepositoryInterface::class, tap(Mockery::mock(OperatorRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getOperatorIdById')->with('1')->andReturn(['connection_id' => 3]);
        }));

        Http::fake([
            'dc.mediapayplus.com/sendMessage' => Http::response(
                json_encode(['status' => 1, 'messageId' => 'unsub-msg-001']),
                200,
            ),
        ]);

        $response = $this->postJson('/api/sub/notification', $payload);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        Http::assertSent(fn ($request) => $request->url() === 'https://dc.mediapayplus.com/sendMessage'
            && $request['shortcode'] === '54999'
            && $request['tariff'] === 0);
    }

    public function test_invalid_keyword_sends_free_error_mt(): void
    {
        $payload = ['msisdn' => '306900000002', 'mnc' => '1', 'message' => 'GARBAGE'];

        $this->app->instance(SessionClickIdRepositoryInterface::class, tap(Mockery::mock(SessionClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSessionIdByMsisdn')->andReturn(['service' => 'grsvc']);
        }));

        $this->app->instance(ServiceRepositoryInterface::class, tap(Mockery::mock(ServiceRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getServiceDataByNameLP')->andReturn([
                'serviceId' => 1,
                'serviceName' => 'CinemAI',
                'channel_id' => 36,
                'stopName' => 'STOP',
                'keywordName' => 'AI',
            ]);
            $m->shouldReceive('getMessageByType')->once()->with(1, 'info')->andReturn('TO MHNYMA SAS DEN EXEI THN SOSTH MORFH');
        }));

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('updateIsUnsubscribedMsisdn')->never();
        $deliveryCharge->shouldReceive('checkMsisdnSubscribe')->never();
        $deliveryCharge->shouldReceive('createDeliveryChargeSms')->never();
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $this->app->instance(OperatorRepositoryInterface::class, tap(Mockery::mock(OperatorRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getOperatorIdById')->with('1')->andReturn(['connection_id' => 3]);
        }));

        Http::fake([
            'dc.mediapayplus.com/sendMessage' => Http::response(
                json_encode(['status' => 1, 'messageId' => 'err-msg-001']),
                200,
            ),
        ]);

        $response = $this->postJson('/api/sub/notification', $payload);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        Http::assertSent(fn ($request) => $request->url() === 'https://dc.mediapayplus.com/sendMessage'
            && $request['shortcode'] === '54999'
            && $request['tariff'] === 0);
    }

    public function test_returns_ok_without_side_effects_when_no_session_exists(): void
    {
        $payload = ['msisdn' => '306900000000', 'mnc' => '1', 'message' => 'AI'];

        $this->app->instance(SessionClickIdRepositoryInterface::class, tap(Mockery::mock(SessionClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSessionIdByMsisdn')->with('306900000000')->andReturn(null);
        }));

        $serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $serviceRepository->shouldReceive('getServiceDataByNameLP')->never();
        $this->app->instance(ServiceRepositoryInterface::class, $serviceRepository);

        Http::fake();

        $response = $this->postJson('/api/sub/notification', $payload);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        Http::assertNothingSent();
    }
}
