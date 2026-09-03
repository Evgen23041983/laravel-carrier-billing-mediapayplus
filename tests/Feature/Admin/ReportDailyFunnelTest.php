<?php

namespace Tests\Feature\Admin;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /report-data (StatasticController::getReportDailyData).
 * Requires the api-key header. One aggregated row per date/operator/service (see
 * skill report-daily-funnel) — not the same grain as /report-rebills.
 */
class ReportDailyFunnelTest extends TestCase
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
        $response = $this->postJson('/api/report-data', ['start' => '2026-07-01', 'end' => '2026-07-31']);

        $response->assertStatus(403);
    }

    public function test_missing_start_or_end_returns_400(): void
    {
        $response = $this->postJson('/api/report-data', ['start' => '2026-07-01'], ['api-key' => self::API_KEY]);

        $response->assertStatus(400);
    }

    public function test_returns_funnel_rows_wrapped_in_an_outer_array(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getReportDataSubscription')
                ->once()
                ->with('2026-07-01', '2026-07-31', [
                    'partner_ids' => ['5'],
                    'affiliate_ids' => [],
                    'offer_ids' => [],
                    'service_names' => [],
                    'operator_codes' => [],
                    'with_rebills' => true,
                ])
                ->andReturn([
                    ['dateName' => '2026-07-01', 'operator_code' => '20209', 'service_short_name' => 'grsvc', 'lead_raw' => 10, 'charged_entry' => 4],
                ]);
        }));

        $response = $this->postJson('/api/report-data', [
            'start' => '2026-07-01',
            'end' => '2026-07-31',
            'partner_ids' => ['5'],
            'with_rebills' => true,
        ], ['api-key' => self::API_KEY]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        // getReportDailyData() wraps the result array in an extra response()->json([...])
        // array — the real rows are response[0], not the top level.
        $this->assertEquals(
            [['dateName' => '2026-07-01', 'operator_code' => '20209', 'service_short_name' => 'grsvc', 'lead_raw' => 10, 'charged_entry' => 4]],
            $body[0]
        );
    }
}
