<?php

namespace Tests\Feature\Sub;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryReportsRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/sub/delivery (SubscribeController::smsDeliveryAction),
 * the MediaPayPlus DN callback. Covers the cascading-fallback business rule: primary
 * tariff (2.29) fails -> try 0.57; if that's DELIVERED, keep chaining more 0.57
 * attempts until the cumulative confirmed amount for today reaches/exceeds the 2.29
 * equivalent; if any attempt in the chain fails, stop for today (tomorrow's rebill
 * restarts at 2.29). Correlation/dedup is keyed on the vendor's own messageId per
 * attempt, not on inferring "have we already fallen back" from row order/count —
 * that heuristic is what caused two prior production SMS-loop incidents on duplicate/
 * redelivered DNs.
 */
class DeliveryTest extends TestCase
{
    private const REFERENCE_ID = 'GRqrr8UlVqIy260708test2';

    protected function setUp(): void
    {
        parent::setUp();
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');

        config([
            'mediapayplus.base_url' => 'https://dc.mediapayplus.com',
            'mediapayplus.default_shortcode' => '19999',
            'mediapayplus.shortcodes' => ['19000' => 0.57, '19999' => 2.29],
        ]);

        // Every DN unconditionally logs an audit row to delivery_reports — not asserted
        // on in most tests below, only in test_every_dn_is_logged_to_delivery_reports.
        $this->app->instance(DeliveryReportsRepositoryInterface::class, tap(Mockery::mock(DeliveryReportsRepositoryInterface::class), function ($m) {
            $m->shouldReceive('logDeliveryReport')->zeroOrMoreTimes();
        }));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function mockNotARebill(): void
    {
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getRebillId')->andReturn(null);
            // wouldExceedMonthlyCap() sums both repositories — nowhere near the cap here.
            $m->shouldReceive('getMonthlyChargedTotal')->andReturn(0.0);
        }));
    }

    private function mockFallbackSendChain(string $newMessageId, int $newStatus = 1): void
    {
        $this->app->instance(SessionClickIdRepositoryInterface::class, tap(Mockery::mock(SessionClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSessionIdByMsisdn')->with('306900000001')->andReturn([
                'service' => 'grsvc',
                'operator' => '20210',
            ]);
        }));

        $this->app->instance(ServiceRepositoryInterface::class, tap(Mockery::mock(ServiceRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn([
                'channel_id' => 36,
                'serviceName' => 'CinemAI',
                'keywordName' => 'AI',
                'serviceLink' => 'https://example.test/l',
                // Never sent by the fallback path — welcome is subscription-only
                // (ReportService::handleOptIn). If this ever gets sent instead of the
                // broadcast content below, that's the regression this test guards against.
                'message' => 'Welcome from {service name}! STOP {keyword} to unsubscribe.',
            ]);
            $m->shouldReceive('getMessageRebill')->with(self::REFERENCE_ID)->andReturn('Check it out: {portal url}');
        }));

        // Operator for the fallback send is resolved via the original charge's
        // id_operator_code (not session_click_ids.operator/TMT nwc — that doesn't
        // reliably match operators.code, a real bug found via a live prod test).
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSUbBySession')->with(self::REFERENCE_ID)->andReturn(['id_operator_code' => 9]);
        }));

        $this->app->instance(OperatorRepositoryInterface::class, tap(Mockery::mock(OperatorRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getOperatorIdById')->with(9)->andReturn(['connection_id' => 4]);
        }));

        Http::fake([
            'dc.mediapayplus.com/sendMessage' => Http::response(
                json_encode(['status' => $newStatus, 'messageId' => $newMessageId, 'referenceId' => self::REFERENCE_ID]),
                200,
            ),
        ]);
    }

    public function test_empty_reference_id_is_ignored_without_crashing(): void
    {
        // Malformed/health-check-style DN seen live in prod: status=-1, empty
        // messageId/referenceId. Must not throw (RebillRepository::getRebillId()
        // requires a non-null string) and must not touch any repository.
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldNotReceive('getRebillId');
        }));

        $response = $this->postJson('/api/sub/delivery', ['msisdn' => '306900000002']);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
    }

    public function test_every_dn_is_logged_to_delivery_reports(): void
    {
        // delivery_reports is a raw audit log of the DN itself — written unconditionally,
        // even for a malformed ping with no referenceId that every other repository
        // (dedup/state) never gets touched for. Must not participate in dedup logic.
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldNotReceive('getRebillId');
        }));

        $this->app->instance(DeliveryReportsRepositoryInterface::class, tap(Mockery::mock(DeliveryReportsRepositoryInterface::class), function ($m) {
            $m->shouldReceive('logDeliveryReport')
                ->once()
                ->with(null, '306900000002', null, -1, null, 'LGKERR02', 'Originator insufficient credit')
                ->andReturn(null);
        }));

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000002',
            'status' => -1,
            'errorCode' => 'LGKERR02',
            'errorMessage' => 'Originator insufficient credit',
        ]);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
    }

    public function test_delivered_status_for_primary_attempt_records_receipt_without_fallback(): void
    {
        $messageId = '7b434fe9-dafe-468b-9edd-5da61e10af48';
        $this->mockNotARebill();

        $deliveryMessage = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        // Send-time row for this exact messageId: primary tariff (2.29), still ACCEPTED.
        $deliveryMessage->shouldReceive('getMessageId')->with(self::REFERENCE_ID)
            ->andReturn(collect([['message_id' => $messageId, 'id_message_status' => 1, 'amount' => 2.29]]));
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with($messageId, self::REFERENCE_ID, 4, 2, Mockery::type('string'), 2.29, false)
            ->andReturn(true);
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, $deliveryMessage);

        Http::fake();

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000001',
            'messageId' => $messageId,
            'referenceId' => self::REFERENCE_ID,
            'status' => 4, // DELIVERED
        ]);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_primary_charge_failure_triggers_first_fallback_attempt(): void
    {
        $messageId = '08d62f32-81d7-461d-a193-99affd9023ff';
        $this->mockNotARebill();

        $deliveryMessage = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        $deliveryMessage->shouldReceive('getMessageId')->andReturn(
            collect([['message_id' => $messageId, 'id_message_status' => 1, 'amount' => 2.29]])
        );
        $deliveryMessage->shouldReceive('getMonthlyChargedTotal')->andReturn(0.0);
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with($messageId, self::REFERENCE_ID, 0, 2, Mockery::type('string'), 2.29, false)
            ->andReturn(true);
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with('fallback-1', self::REFERENCE_ID, 1, 2, Mockery::type('string'), 0.57, false)
            ->andReturn(true);
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, $deliveryMessage);

        $this->mockFallbackSendChain('fallback-1');

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000001',
            'messageId' => $messageId,
            'referenceId' => self::REFERENCE_ID,
            'status' => 0, // ERROR — primary charge failed
        ]);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        // Regression: connectionId must come from the original charge's
        // id_operator_code (4), not an empty/unresolved value, and placeholders must be
        // substituted — both were live bugs found via a real prod test (empty
        // connectionId -> vendor "Invalid service id"; literal "{keyword}" sent to a
        // real subscriber). Also: the fallback must send the broadcast content
        // (getMessageRebill), never the welcome template — welcome is subscription-only.
        Http::assertSent(fn ($request) => $request->url() === 'https://dc.mediapayplus.com/sendMessage'
            && $request['shortcode'] === 19000
            && $request['tariff'] === 0.57
            && $request['connectionId'] === 4
            && $request['message'] === 'Check it out: https://example.test/l');
    }

    public function test_fallback_is_skipped_when_monthly_cap_would_be_exceeded(): void
    {
        $messageId = '08d62f32-81d7-461d-a193-99affd9023ff';
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getRebillId')->andReturn(null);
            // Already billed 27.20 this month via rebills — the 0.57 fallback would push
            // the confirmed total past the 27.48 EETT monthly cap.
            $m->shouldReceive('getMonthlyChargedTotal')->andReturn(27.20);
        }));

        $deliveryMessage = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        $deliveryMessage->shouldReceive('getMessageId')->andReturn(
            collect([['message_id' => $messageId, 'id_message_status' => 1, 'amount' => 2.29]])
        );
        $deliveryMessage->shouldReceive('getMonthlyChargedTotal')->andReturn(0.0);
        // Only the DN-receipt record — the fallback attempt itself must not be sent/recorded.
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with($messageId, self::REFERENCE_ID, 0, 2, Mockery::type('string'), 2.29, false)
            ->andReturn(true);
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, $deliveryMessage);

        $this->app->instance(SessionClickIdRepositoryInterface::class, tap(Mockery::mock(SessionClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSessionIdByMsisdn')->with('306900000001')->andReturn([
                'service' => 'grsvc',
                'operator' => '20210',
            ]);
        }));
        $this->app->instance(ServiceRepositoryInterface::class, tap(Mockery::mock(ServiceRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getServiceDataByNameLP')->with('grsvc')->andReturn([
                'channel_id' => 36,
                'serviceName' => 'CinemAI',
                'message' => 'Welcome to our service',
            ]);
            $m->shouldReceive('getMessageRebill')->with(self::REFERENCE_ID)->andReturn('Check it out: {portal url}');
        }));
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getSUbBySession')->with(self::REFERENCE_ID)->andReturn(['id_operator_code' => 9]);
        }));
        $this->app->instance(OperatorRepositoryInterface::class, tap(Mockery::mock(OperatorRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getOperatorIdById')->with(9)->andReturn(['connection_id' => 4]);
        }));

        Http::fake();

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000001',
            'messageId' => $messageId,
            'referenceId' => self::REFERENCE_ID,
            'status' => 0,
        ]);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_duplicate_dn_for_already_resolved_messageid_is_ignored(): void
    {
        $messageId = '7b434fe9-dafe-468b-9edd-5da61e10af48';
        $this->mockNotARebill();

        $deliveryMessage = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        // This exact messageId already has a terminal (DELIVERED) row — a real DN for
        // it was already processed; MediaPayPlus is redelivering the same DN.
        $deliveryMessage->shouldReceive('getMessageId')->andReturn(
            collect([['message_id' => $messageId, 'id_message_status' => 4, 'amount' => 2.29]])
        );
        $deliveryMessage->shouldNotReceive('createDeliveryMessageSMSSub');
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, $deliveryMessage);

        Http::fake();

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000001',
            'messageId' => $messageId,
            'referenceId' => self::REFERENCE_ID,
            'status' => 4,
        ]);

        $response->assertOk();
        $this->assertEquals('OK', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_successful_fallback_below_primary_equivalent_sends_another_fallback(): void
    {
        $messageId = 'fallback-1';
        $this->mockNotARebill();

        $deliveryMessage = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        // Send-time row for this fallback attempt (0.57, not the primary tariff) — no
        // other delivered fallbacks yet this cycle.
        $deliveryMessage->shouldReceive('getMessageId')->andReturn(
            collect([['message_id' => $messageId, 'id_message_status' => 1, 'amount' => 0.57]])
        );
        $deliveryMessage->shouldReceive('getMonthlyChargedTotal')->andReturn(0.0);
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with($messageId, self::REFERENCE_ID, 4, 2, Mockery::type('string'), 0.57, false)
            ->andReturn(true);
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with('fallback-2', self::REFERENCE_ID, 1, 2, Mockery::type('string'), 0.57, false)
            ->andReturn(true);
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, $deliveryMessage);

        $this->mockFallbackSendChain('fallback-2');

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000001',
            'messageId' => $messageId,
            'referenceId' => self::REFERENCE_ID,
            'status' => 4, // this fallback was DELIVERED, 0.57 < 2.29 equivalent -> chain continues
        ]);

        $response->assertOk();
        Http::assertSent(fn ($request) => $request->url() === 'https://dc.mediapayplus.com/sendMessage'
            && $request['shortcode'] === 19000
            && $request['tariff'] === 0.57);
    }

    public function test_fallback_chain_stops_once_primary_equivalent_reached(): void
    {
        $messageId = 'fallback-latest';
        $this->mockNotARebill();

        $deliveryMessage = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        $deliveryMessage->shouldReceive('getMessageId')->andReturn(collect([
            ['message_id' => $messageId, 'id_message_status' => 1, 'amount' => 0.57],
            // Already delivered earlier this cycle; combined with this attempt's 0.57
            // it reaches/exceeds the 2.29 primary-tariff equivalent.
            ['message_id' => 'fallback-earlier', 'id_message_status' => 4, 'amount' => 1.72],
        ]));
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with($messageId, self::REFERENCE_ID, 4, 2, Mockery::type('string'), 0.57, false)
            ->andReturn(true);
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, $deliveryMessage);

        Http::fake();

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000001',
            'messageId' => $messageId,
            'referenceId' => self::REFERENCE_ID,
            'status' => 4,
        ]);

        $response->assertOk();
        Http::assertNothingSent();
    }

    public function test_fallback_attempt_failure_stops_chain_for_today(): void
    {
        $messageId = 'fallback-1';
        $this->mockNotARebill();

        $deliveryMessage = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        $deliveryMessage->shouldReceive('getMessageId')->andReturn(
            collect([['message_id' => $messageId, 'id_message_status' => 1, 'amount' => 0.57]])
        );
        $deliveryMessage->shouldReceive('createDeliveryMessageSMSSub')
            ->once()
            ->with($messageId, self::REFERENCE_ID, 0, 2, Mockery::type('string'), 0.57, false)
            ->andReturn(true);
        $this->app->instance(DeliveryMessageSMSRepositoryInterface::class, $deliveryMessage);

        Http::fake();

        $response = $this->postJson('/api/sub/delivery', [
            'msisdn' => '306900000001',
            'messageId' => $messageId,
            'referenceId' => self::REFERENCE_ID,
            'status' => 0, // this fallback attempt itself failed -> stop for today
        ]);

        $response->assertOk();
        Http::assertNothingSent();
    }
}
