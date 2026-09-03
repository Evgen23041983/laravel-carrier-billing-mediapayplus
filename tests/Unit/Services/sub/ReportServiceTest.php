<?php

namespace Tests\Unit\Services\sub;

use App\Library\MediaPayPlusApi;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\UserFlagRepositoryInterface;
use App\Services\sub\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * ReportService currently only implements notification() - the MediaPayPlus MO
 * (mobile-originated) callback. The old idexCallback()-based flow (ACT-SB/BLD-SB/
 * FSC-BL/FFL-BL statuses from the IDEX aggregator) no longer exists on this class;
 * that integration was replaced by MediaPayPlus (see CLAUDE.md).
 *
 * MediaPayPlusApi is injected as a concrete dependency, so it's mocked directly
 * here (no Http::fake() needed for the sendMessage() call itself). The private
 * sendPostBack() helper still talks to capa.novacore.example / svc-w.example via the
 * Http facade directly (not injected), so the one test that reaches it does use
 * Http::fake() for those specific URLs.
 */
class ReportServiceTest extends TestCase
{
    private MockInterface $serviceRepository;

    private MockInterface $deliveryChargeSMSRepository;

    private MockInterface $sessionClickIdRepository;

    private MockInterface $operatorRepository;

    private MockInterface $deliveryMessageSMSRepository;

    private MockInterface $clickIdRepository;

    private MockInterface $userFlagRepository;

    private MockInterface $mediaPayPlusApi;

    private ReportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');

        $this->serviceRepository = Mockery::mock(ServiceRepositoryInterface::class);
        $this->deliveryChargeSMSRepository = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $this->sessionClickIdRepository = Mockery::mock(SessionClickIdRepositoryInterface::class);
        $this->operatorRepository = Mockery::mock(OperatorRepositoryInterface::class);
        $this->deliveryMessageSMSRepository = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        $this->clickIdRepository = Mockery::mock(ClickIdRepositoryInterface::class);
        $this->userFlagRepository = Mockery::mock(UserFlagRepositoryInterface::class);
        $this->mediaPayPlusApi = Mockery::mock(MediaPayPlusApi::class);

        $this->service = new ReportService(
            $this->serviceRepository,
            $this->deliveryChargeSMSRepository,
            $this->sessionClickIdRepository,
            $this->operatorRepository,
            $this->deliveryMessageSMSRepository,
            $this->clickIdRepository,
            $this->userFlagRepository,
            $this->mediaPayPlusApi,
        );

        config([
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

    private function makeRequest(array $data): Request
    {
        return Request::create('/api/sub/notification', 'POST', $data);
    }

    private function serviceData(array $overrides = []): array
    {
        // shape matches the real serviceData logged in storage/logs/custom/sub/2026/07/postBack.log
        return array_merge([
            'serviceId' => 1,
            'serviceName' => 'CinemAI',
            'channel_id' => 36,
            'businessNumber' => '54999',
            'keywordName' => 'AI',
            'stopName' => 'STOP',
            'message' => 'Welcome to our service',
        ], $overrides);
    }

    public function test_returns_ok_without_side_effects_when_no_session_exists(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->with('306900000000')->andReturn(null);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->never();

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000000', 'mnc' => '1', 'message' => 'AI',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_returns_ok_without_side_effects_when_service_not_found(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['service' => 'unknown']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->with('unknown')->andReturn(null);
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->never();

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'AI',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_optout_keyword_unsubscribes_and_sends_free_confirmation_mt(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['service' => 'grsvc']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn($this->serviceData());

        $this->deliveryChargeSMSRepository->shouldReceive('updateIsUnsubscribedMsisdn')->once()->with('306900000002');
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->never();
        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')->never();

        $this->serviceRepository->shouldReceive('getMessageByType')->once()->with(1, 'goodbye')
            ->andReturn('H DIAGRAFH SAS EXEI OLOKLIROTHEI');
        $this->operatorRepository->shouldReceive('getOperatorIdById')->with('1')->andReturn(['connection_id' => 3]);

        $this->mediaPayPlusApi->shouldReceive('sendMessage')
            ->once()
            ->with(3, 36, '54999', 'CinemAI', '306900000002', 'H DIAGRAFH SAS EXEI OLOKLIROTHEI', 'CinemAI', 0, Mockery::type('string'))
            ->andReturn(['success' => true, 'raw' => ['status' => 1, 'messageId' => 'unsub-msg-001']]);

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'STOP',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_invalid_keyword_sends_free_error_mt_without_treating_it_as_optin(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['service' => 'grsvc']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn($this->serviceData());

        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->never();
        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')->never();
        $this->deliveryChargeSMSRepository->shouldReceive('updateIsUnsubscribedMsisdn')->never();

        $this->serviceRepository->shouldReceive('getMessageByType')->once()->with(1, 'info')
            ->andReturn('TO MHNYMA SAS DEN EXEI THN SOSTH MORFH');
        $this->operatorRepository->shouldReceive('getOperatorIdById')->with('1')->andReturn(['connection_id' => 3]);

        $this->mediaPayPlusApi->shouldReceive('sendMessage')
            ->once()
            ->with(3, 36, '54999', 'CinemAI', '306900000002', 'TO MHNYMA SAS DEN EXEI THN SOSTH MORFH', 'CinemAI', 0, Mockery::type('string'))
            ->andReturn(['success' => true, 'raw' => ['status' => 1, 'messageId' => 'err-msg-001']]);

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'GARBAGE',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_optin_is_idempotent_when_already_subscribed(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['service' => 'grsvc']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData());
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->with('306900000002', 'grsvc')->andReturn(['id' => 1]);
        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')->never();
        $this->mediaPayPlusApi->shouldReceive('sendMessage')->never();

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'AI',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_optin_creates_charge_and_sends_welcome_mt_without_click_log(): void
    {
        // real MO input, from storage/logs/custom/sub/2026/07/notification.log
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->with('306900000002')->andReturn([
            'service' => 'grsvc',
            'session_id' => 'GR4t2t3XrBjg260708test',
            'click_id' => 'test',
            'disable_postback' => 0,
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn($this->serviceData());
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->with('306900000002', 'grsvc')->andReturn(null);

        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')
            ->once()
            ->with(1, 1, Mockery::type('string'), 'GR4t2t3XrBjg260708test', '306900000002', 'AI', 'STOP', '1', Mockery::type('int'), Mockery::type('string'))
            ->andReturn(27);

        $this->userFlagRepository->shouldReceive('addAndGetUserFlag')->once()->andReturn(5);
        $this->operatorRepository->shouldReceive('getOperatorIdById')->with('1')->andReturn(['connection_id' => 3, 'code' => '20201']);

        // real successful MediaPayPlus response shape, from mediapayplus.log
        $this->mediaPayPlusApi->shouldReceive('sendMessage')
            ->once()
            ->with(3, 36, '19999', 'CinemAI', '306900000002', 'Welcome to our service', 'CinemAI', 2.29, 'GR4t2t3XrBjg260708test')
            ->andReturn(['success' => true, 'raw' => ['status' => 1, 'messageId' => 'a01169f1-13be-4242-81da-5f499d837407', 'referenceId' => 'GR4t2t3XrBjg260708test']]);

        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')->twice()->andReturn(true);

        $this->clickIdRepository->shouldReceive('getClickIdLog')->with('test')->andReturn(null);

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'AI',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_optin_substitutes_service_name_and_keyword_placeholders_in_welcome_text(): void
    {
        // real welcome template from service_messages — both {service name} and
        // {keyword} must be substituted, not just {service name} (regression test for
        // a live bug where {keyword} was left as the literal, un-substituted string).
        $realWelcomeTemplate = 'AΠEPIOPIΣTO ΠEPIEXOMENO ΣTO KINHTO ΣOY AΠO THN{service name}!ΧΡ:2.29/SMS/12SMSX27.48/MHNA ΣYN ΤΕΛH KINHTHΣ ΔΙAΓΡ: STOP {keyword} ΣΤΟ 19999. MPP LTD ΤHΛ: 2107783277';
        $expectedContent = 'AΠEPIOPIΣTO ΠEPIEXOMENO ΣTO KINHTO ΣOY AΠO THNCinemAI!ΧΡ:2.29/SMS/12SMSX27.48/MHNA ΣYN ΤΕΛH KINHTHΣ ΔΙAΓΡ: STOP AI ΣΤΟ 19999. MPP LTD ΤHΛ: 2107783277';

        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn([
            'service' => 'grsvc', 'session_id' => 'GR-sess-placeholder', 'click_id' => 'test', 'disable_postback' => 0,
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData(['message' => $realWelcomeTemplate]));
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->andReturn(null);
        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')->once()->andReturn(27);
        $this->userFlagRepository->shouldReceive('addAndGetUserFlag')->once()->andReturn(5);
        $this->operatorRepository->shouldReceive('getOperatorIdById')->andReturn(['connection_id' => 3, 'code' => '20201']);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')->twice()->andReturn(true);

        $this->mediaPayPlusApi->shouldReceive('sendMessage')
            ->once()
            ->with(3, 36, '19999', 'CinemAI', '306900000002', $expectedContent, 'CinemAI', 2.29, 'GR-sess-placeholder')
            ->andReturn(['success' => true, 'raw' => ['status' => 1, 'messageId' => 'msg-1', 'referenceId' => 'GR-sess-placeholder']]);

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'AI',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_optin_does_not_record_a_second_message_when_mt_send_fails(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn([
            'service' => 'grsvc', 'session_id' => 'GR-sess-1', 'click_id' => 'test', 'disable_postback' => 0,
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData());
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->andReturn(null);
        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')->once()->andReturn(27);
        $this->userFlagRepository->shouldReceive('addAndGetUserFlag')->once()->andReturn(5);
        $this->operatorRepository->shouldReceive('getOperatorIdById')->andReturn(['connection_id' => 3, 'code' => '20201']);

        $this->mediaPayPlusApi->shouldReceive('sendMessage')->once()->andReturn([
            'success' => false,
            'raw' => ['status' => 0, 'errorCode' => '10001', 'errorMessage' => 'Invalid service id'],
        ]);

        // only the initial "welcome" createDeliveryMessageSMSSub call, not a second one for the (failed) send
        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')->once()->andReturn(true);

        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'AI',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_optin_links_click_id_and_sends_postback_when_click_log_exists(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn([
            'service' => 'grsvc', 'session_id' => 'GR-sess-2', 'click_id' => 'test', 'disable_postback' => 0,
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData());
        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSubscribe')->andReturn(null);
        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')->once()->andReturn(27);
        $this->userFlagRepository->shouldReceive('addAndGetUserFlag')->once()->andReturn(5);
        $this->operatorRepository->shouldReceive('getOperatorIdById')->with('1')->andReturn(['connection_id' => 3, 'code' => '20201']);

        $this->mediaPayPlusApi->shouldReceive('sendMessage')->once()->andReturn([
            'success' => true,
            'raw' => ['status' => 1, 'messageId' => 'msg-001', 'referenceId' => 'GR-sess-2'],
        ]);
        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')->twice()->andReturn(true);

        $clickIdLog = [
            'core_click_id' => 'test', 'binom_click_id' => 'bnm1', 'partner_click_id' => 'pc1',
            'partner_id' => 'p1', 'pub_id' => 'pub1', 'source_id' => 's1', 'company_id' => 'c1',
            'come_in_time' => '2026-07-09 00:00:00', 'sub_1' => '', 'sub_2' => '', 'sub_3' => '',
            'sub_4' => '', 'sub_5' => '', 'is_api' => 0, 'os' => 'android', 'id_user_agent' => null,
        ];
        $this->clickIdRepository->shouldReceive('getClickIdLog')->with('test')->andReturn($clickIdLog);
        $this->clickIdRepository->shouldReceive('createClickId')->once()->andReturn(99);
        $this->deliveryChargeSMSRepository->shouldReceive('updateIdClickId')->once()->with('GR-sess-2', 99);
        $this->clickIdRepository->shouldReceive('updateClickIdsRate')->once();

        // sendPostBack() (private, not injected) talks to these directly via the Http facade.
        // No soft_cap/hard_cap in the pbcore response, so the Telegram-alert branches are not triggered
        // (sendTelegramMessage uses a raw curl call that Http::fake() can't intercept).
        Http::fake([
            'capa.novacore.example/*' => Http::response(['rate' => 1.5, 'leads' => 1], 200),
            'svc-w.example/*' => Http::response('OK', 200),
        ]);

        $result = $this->service->notification($this->makeRequest([
            'msisdn' => '306900000002', 'mnc' => '1', 'message' => 'AI',
        ]));

        $this->assertEquals('OK', $result);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'capa.novacore.example'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'svc-w.example'));
    }
}
