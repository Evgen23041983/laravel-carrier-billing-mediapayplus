<?php

namespace Tests\Feature\Sub;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for GET /api/rebill (RebillController::smsRebill).
 *
 * NOTE: RebillService::rebillOne() builds its short-link via
 * App\Library\AddLinkFromApiNew::addLink(), which issues a raw curl_exec() against
 * https://wooh.xyz — it doesn't go through the Http facade, so it can't be
 * intercepted with Http::fake(). That means the "happy path" past that point (and
 * therefore the real successful/failed MediaPayPlus sendMessage() calls seen in
 * storage/logs/custom/sub/2026/07/rebill.log, e.g. the logged
 * {"status":0,"errorCode":"10001","errorMessage":"Invalid service id"} failure)
 * cannot be exercised hermetically without either refactoring AddLinkFromApiNew to
 * use Http::fake()-able Illuminate\Support\Facades\Http, or wrapping it behind an
 * injectable interface. These tests therefore only cover smsRebill()'s guard
 * clauses, which all return before that call is reached.
 */
class RebillTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_returns_success_when_no_subscribers_are_due(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('checkLastSmsSend')->once()->andReturn([]);
        }));

        $response = $this->getJson('/api/rebill');

        $response->assertOk()->assertExactJson(['code' => 'SUCCESS']);
    }

    public function test_skips_subscriber_without_a_rebill_message_template(): void
    {
        // real session/msisdn pairing seen in rebill.log
        $subscriber = ['sessionId' => 'GR4t2t3XrBjg260708test', 'msisdn' => '306900000002', 'service' => 'grsvc'];

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('checkLastSmsSend')->once()->andReturn([$subscriber]);
        $deliveryCharge->shouldReceive('updateDay')->once()->with('GR4t2t3XrBjg260708test', Mockery::type('string'));
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $serviceRepository->shouldReceive('getMessageRebill')->with('GR4t2t3XrBjg260708test')->andReturn(null);
        $serviceRepository->shouldReceive('getServiceDataByNameLP')->never();
        $this->app->instance(ServiceRepositoryInterface::class, $serviceRepository);

        $response = $this->getJson('/api/rebill');

        $response->assertOk()->assertExactJson(['code' => 'SUCCESS']);
    }

    public function test_skips_subscriber_when_service_is_not_found(): void
    {
        $subscriber = ['sessionId' => 'GR4t2t3XrBjg260708test', 'msisdn' => '306900000002', 'service' => 'grsvc'];

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('checkLastSmsSend')->once()->andReturn([$subscriber]);
        $deliveryCharge->shouldReceive('updateDay')->once();
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $serviceRepository->shouldReceive('getMessageRebill')->andReturn('Reply STOP to unsubscribe {link} {price}');
        $serviceRepository->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn(null);
        $this->app->instance(ServiceRepositoryInterface::class, $serviceRepository);

        $operatorRepository = Mockery::mock(OperatorRepositoryInterface::class);
        $operatorRepository->shouldReceive('getOperatorIdByCode')->never();
        $this->app->instance(OperatorRepositoryInterface::class, $operatorRepository);

        $response = $this->getJson('/api/rebill');

        $response->assertOk()->assertExactJson(['code' => 'SUCCESS']);
    }

    public function test_skips_subscriber_when_operator_is_not_found(): void
    {
        $subscriber = [
            'sessionId' => 'GR4t2t3XrBjg260708test',
            'msisdn' => '306900000002',
            'service' => 'grsvc',
            'operatorCode' => '99999',
        ];

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('checkLastSmsSend')->once()->andReturn([$subscriber]);
        $deliveryCharge->shouldReceive('updateDay')->once();
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $serviceRepository->shouldReceive('getMessageRebill')->andReturn('Reply STOP to unsubscribe {link} {price}');
        $serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(['channel_id' => 36, 'serviceName' => 'CinemAI']);
        $this->app->instance(ServiceRepositoryInterface::class, $serviceRepository);

        $this->app->instance(OperatorRepositoryInterface::class, tap(Mockery::mock(OperatorRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getOperatorIdByCode')->with('99999')->andReturn(null);
        }));

        // Reaching AddLinkFromApiNew::addLink() (raw curl to wooh.xyz) would mean this
        // guard clause failed to short-circuit — RebillRepository::createRebill must
        // never be called in that case either.
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldReceive('createRebill')->never();
        }));

        $response = $this->getJson('/api/rebill');

        $response->assertOk()->assertExactJson(['code' => 'SUCCESS']);
    }

    public function test_skips_rebill_when_monthly_cap_would_be_exceeded(): void
    {
        config([
            'mediapayplus.default_shortcode' => '19999',
            'mediapayplus.shortcodes' => ['19000' => 0.57, '19999' => 2.29],
            'mediapayplus.monthly_cap' => 27.48,
        ]);

        $subscriber = [
            'sessionId' => 'GR4t2t3XrBjg260708test',
            'msisdn' => '306900000002',
            'service' => 'grsvc',
            'operatorCode' => '20210',
            'serviceLink' => 'https://example.com/lp',
            'uniqueId' => 'unique-1',
        ];

        $deliveryCharge = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryCharge->shouldReceive('checkLastSmsSend')->once()->andReturn([$subscriber]);
        $deliveryCharge->shouldReceive('updateDay')->once();
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryCharge);

        $serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $serviceRepository->shouldReceive('getMessageRebill')->andReturn('Reply STOP to unsubscribe {link} {price}');
        $serviceRepository->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn(['channel_id' => 36, 'serviceName' => 'CinemAI']);
        $this->app->instance(ServiceRepositoryInterface::class, $serviceRepository);

        $this->app->instance(OperatorRepositoryInterface::class, tap(Mockery::mock(OperatorRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getOperatorIdByCode')->with('20210')->andReturn(['connection_id' => 4]);
        }));

        // Already billed 25.50 this month across rebills — the 2.29 primary attempt
        // would push the confirmed total (27.79) past the 27.48 EETT monthly cap.
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getMonthlyChargedTotal')->andReturn(25.50);
            $m->shouldReceive('createRebill')->never();
        }));

        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryMessageSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getMonthlyChargedTotal')->andReturn(0.0);
        }));

        // Reaching AddLinkFromApiNew::addLink() (raw curl to wooh.xyz) or sendMessage
        // would mean the cap check failed to short-circuit.
        Http::fake();

        $response = $this->getJson('/api/rebill');

        $response->assertOk()->assertExactJson(['code' => 'SUCCESS']);
        Http::assertNothingSent();
    }
}
