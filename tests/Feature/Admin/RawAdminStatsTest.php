<?php

namespace Tests\Feature\Admin;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/rawAdmin (StatasticController::getRawDataAPIAdmin).
 * Requires the api-key header. Aggregated leads/profit/clicks (see skill
 * raw-admin-stats-export) — not the same thing as /api/admin-raw-csv.
 */
class RawAdminStatsTest extends TestCase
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
        $response = $this->postJson('/api/rawAdmin', ['date_start' => '2026-07-01', 'date_end' => '2026-07-31']);

        $response->assertStatus(403);
    }

    public function test_missing_date_start_or_date_end_returns_400(): void
    {
        $response = $this->postJson('/api/rawAdmin', ['date_start' => '2026-07-01'], ['api-key' => self::API_KEY]);

        $response->assertStatus(400);
    }

    public function test_mod_full_merges_subscriptions_and_clicks(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('loadAllSmsSubscribeAdminSbs')
                ->once()
                ->with('2026-07-01', '2026-07-31', [], [], [], [], [])
                ->andReturn([['dateName' => '2026-07-01', 'leads' => 5, 'profit' => 11.45]]);
            $m->shouldReceive('loadAllClickIdSbs')
                ->once()
                ->with('2026-07-01', '2026-07-31', [], [], [], [])
                ->andReturn([['dateName' => '2026-07-01', 'clicks' => 20]]);
        }));

        $response = $this->postJson('/api/rawAdmin', [
            'date_start' => '2026-07-01',
            'date_end' => '2026-07-31',
            'subscriptionType' => 'sbs',
            'mod' => 'full',
        ], ['api-key' => self::API_KEY]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertEquals([['dateName' => '2026-07-01', 'leads' => 5, 'profit' => 11.45]], $body['subscriptions']);
        $this->assertEquals([['dateName' => '2026-07-01', 'clicks' => 20]], $body['clicks']);
    }

    public function test_mod_binom_calls_the_narrower_repository_method(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('loadAllSmsSubscribeAdminBinomSbs')->once()->andReturn([]);
            $m->shouldReceive('loadAllClickIdSbs')->once()->andReturn([]);
            $m->shouldNotReceive('loadAllSmsSubscribeAdminSbs');
        }));

        $response = $this->postJson('/api/rawAdmin', [
            'date_start' => '2026-07-01',
            'date_end' => '2026-07-31',
            'subscriptionType' => 'sbs',
            'mod' => 'binom',
        ], ['api-key' => self::API_KEY]);

        $response->assertOk();
    }

    public function test_missing_mod_returns_empty_subscriptions_not_a_crash(): void
    {
        // Regression test: $resSub used to be left undefined here (see skill
        // raw-admin-stats-export, "Fixed" section) when mod isn't 'full' or 'binom'.
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('loadAllClickIdSbs')->once()->andReturn([]);
            $m->shouldNotReceive('loadAllSmsSubscribeAdminSbs');
            $m->shouldNotReceive('loadAllSmsSubscribeAdminBinomSbs');
        }));

        $response = $this->postJson('/api/rawAdmin', [
            'date_start' => '2026-07-01',
            'date_end' => '2026-07-31',
            'subscriptionType' => 'sbs',
            // no mod
        ], ['api-key' => self::API_KEY]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertEquals([], $body['subscriptions']);
    }

    public function test_subscription_type_otm_returns_all_empty(): void
    {
        $response = $this->postJson('/api/rawAdmin', [
            'date_start' => '2026-07-01',
            'date_end' => '2026-07-31',
            'subscriptionType' => 'otm',
            'mod' => 'full',
        ], ['api-key' => self::API_KEY]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertEquals([], $body['subscriptions']);
        $this->assertEquals([], $body['clicks']);
    }
}
