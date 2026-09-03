<?php

namespace Tests\Feature\Admin;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/admin-raw-csv (StatasticController::getRawDataAPICSV).
 * Requires the api-key header like the other admin/stats routes — see skill
 * raw-data-csv-export.
 */
class RawDataCsvExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('api-key', 'test-admin-key');
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_missing_start_or_end_returns_400(): void
    {
        $response = $this->postJson('/api/admin-raw-csv', ['subscription_type' => 'sbs']);

        $response->assertStatus(400);
    }

    public function test_requires_api_key(): void
    {
        $response = $this->withoutHeader('api-key')->postJson('/api/admin-raw-csv', [
            'subscription_type' => 'sbs', 'start' => '2026-07-01', 'end' => '2026-07-31',
        ]);

        $response->assertStatus(403);
    }

    public function test_sbs_with_rebills_merges_subscriptions_and_rebills(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getRawSubscriptionDataNew')->once()
                ->andReturn([['session_id' => 'GR-sess-1', 'is_subscription' => 1]]);
        }));
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getRawRebillDataNew')->once()
                ->andReturn([['session_id' => 'GR-sess-1', 'is_subscription' => 0]]);
        }));

        $response = $this->postJson('/api/admin-raw-csv', [
            'start' => '2026-07-01',
            'end' => '2026-07-31',
            'subscription_type' => 'sbs',
            'with_rebills' => true,
        ]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertCount(2, $body);
        $this->assertEquals(1, $body[0]['is_subscription']);
        $this->assertEquals(0, $body[1]['is_subscription']);
    }

    public function test_sbs_without_rebills_skips_the_rebill_query(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getRawSubscriptionDataNew')->once()->andReturn([['session_id' => 'GR-sess-1']]);
        }));
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldNotReceive('getRawRebillDataNew');
        }));

        $response = $this->postJson('/api/admin-raw-csv', [
            'start' => '2026-07-01',
            'end' => '2026-07-31',
            'subscription_type' => 'sbs',
            'with_rebills' => false,
        ]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertCount(1, $body);
    }

    public function test_otm_returns_empty_regardless_of_filters(): void
    {
        // subscription_type=otm is an unimplemented stub — see skill raw-data-csv-export.
        $response = $this->postJson('/api/admin-raw-csv', [
            'start' => '2026-07-01',
            'end' => '2026-07-31',
            'subscription_type' => 'otm',
            'partner_ids' => ['5'],
        ]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertEquals(['subscriptions' => [], 'rebbils' => []], $body);
    }

    public function test_missing_subscription_type_returns_empty_array_not_a_crash(): void
    {
        // Regression: subscription_type other than 'sbs'/'otm' (here: omitted entirely)
        // used to fall through to `return json_encode($results)` with $results never
        // assigned, throwing "Undefined variable $results" — hit live on prod by a real
        // caller that posted start/end without subscription_type.
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldNotReceive('getRawSubscriptionDataNew');
        }));
        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldNotReceive('getRawRebillDataNew');
        }));

        $response = $this->postJson('/api/admin-raw-csv', [
            'start' => '2026-07-01',
            'end' => '2026-07-31',
        ]);

        $response->assertOk();
        $this->assertEquals([], json_decode($response->getContent(), true));
    }
}
