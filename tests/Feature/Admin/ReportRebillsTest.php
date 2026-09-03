<?php

namespace Tests\Feature\Admin;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/report-rebills (StatasticController::getReportDataWithRebills).
 * Requires the api-key header. One row per subscription session (see skill
 * report-rebills-per-session) — not the same grain as /api/report-data.
 */
class ReportRebillsTest extends TestCase
{
    private const API_KEY = 'test-admin-key';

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

    public function test_missing_api_key_is_forbidden(): void
    {
        $response = $this->postJson('/api/report-rebills', ['start' => '2026-07-01', 'end' => '2026-07-31']);

        $response->assertStatus(403);
    }

    public function test_missing_start_or_end_returns_400(): void
    {
        $response = $this->postJson('/api/report-rebills', ['end' => '2026-07-31'], ['api-key' => self::API_KEY]);

        $response->assertStatus(400);
    }

    public function test_offer_ids_is_not_a_supported_filter(): void
    {
        // Unlike /report-data, this endpoint's controller never reads offer_ids off
        // the request — confirm it's simply not passed through, not silently dropped
        // somewhere deeper.
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getReportDataSubscriptionWithRebills')
                ->once()
                ->with('2026-07-01', '2026-07-31', [
                    'partner_ids' => [],
                    'affiliate_ids' => [],
                    'service_names' => [],
                    'operator_codes' => [],
                ])
                ->andReturn([]);
        }));

        $response = $this->postJson('/api/report-rebills', [
            'start' => '2026-07-01',
            'end' => '2026-07-31',
            'offer_ids' => ['999'],
        ], ['api-key' => self::API_KEY]);

        $response->assertOk();
    }

    public function test_returns_per_session_rows_wrapped_in_an_outer_array(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getReportDataSubscriptionWithRebills')
                ->once()
                ->andReturn([
                    ['session_id' => 'GR-sess-1', 'charged_sms' => 2, 'billed_payout' => 1],
                ]);
        }));

        $response = $this->postJson('/api/report-rebills', [
            'start' => '2026-07-01',
            'end' => '2026-07-31',
        ], ['api-key' => self::API_KEY]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertEquals(
            [['session_id' => 'GR-sess-1', 'charged_sms' => 2, 'billed_payout' => 1]],
            $body[0]
        );
    }
}
