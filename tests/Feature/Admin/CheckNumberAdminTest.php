<?php

namespace Tests\Feature\Admin;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/checkNumber (StatasticController::checkApiNumber).
 * Requires the api-key header (see skill check-number-admin). Not the same route
 * as /api/checkMsisdn (public access check) despite the similar name.
 */
class CheckNumberAdminTest extends TestCase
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
        $response = $this->postJson('/api/checkNumber', ['msisdn' => '306900000001']);

        $response->assertStatus(403);
        $response->assertJson(['code' => 403, 'error' => 'Forbidden']);
    }

    public function test_wrong_api_key_is_unauthorized(): void
    {
        $response = $this->postJson('/api/checkNumber', ['msisdn' => '306900000001'], [
            'api-key' => 'wrong-key',
        ]);

        $response->assertStatus(401);
        $response->assertJson(['code' => 401, 'error' => 'Unauthorized']);
    }

    public function test_missing_msisdn_and_binom_click_id_returns_400(): void
    {
        $response = $this->postJson('/api/checkNumber', [], [
            'api-key' => self::API_KEY,
        ]);

        $response->assertStatus(400);
    }

    public function test_msisdn_merges_click_attributed_and_non_attributed_subscriptions_with_rebills(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getForAdminClickId')->once()->with('306900000001')
                ->andReturn([['session_id' => 'GR-sess-1', 'serviceName' => 'CinemAI']]);
            $m->shouldReceive('getForAdmin')->once()->with('306900000001')
                ->andReturn([['session_id' => 'GR-sess-2', 'serviceName' => 'CinemAI']]);
        }));

        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getRebilAdmin')->once()->with('GR-sess-1')->andReturn([['rebill_time' => '2026-07-10']]);
            $m->shouldReceive('getRebilAdmin')->once()->with('GR-sess-2')->andReturn([]);
        }));

        $response = $this->postJson('/api/checkNumber', ['msisdn' => '306900000001'], [
            'api-key' => self::API_KEY,
        ]);

        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertCount(2, $body);
        $this->assertEquals('GR-sess-1', $body[0]['subsriptions']['session_id']);
        $this->assertEquals([['rebill_time' => '2026-07-10']], $body[0]['rebill']);
        $this->assertEquals('GR-sess-2', $body[1]['subsriptions']['session_id']);
    }

    public function test_binom_click_id_used_when_msisdn_empty(): void
    {
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, tap(Mockery::mock(DeliveryChargeSMSRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getForAdminClickIdBinomId')->once()->with('binom-123')
                ->andReturn([['session_id' => 'GR-sess-3']]);
        }));

        $this->app->instance(RebillRepositoryInterface::class, tap(Mockery::mock(RebillRepositoryInterface::class), function ($m) {
            $m->shouldReceive('getRebilAdmin')->once()->with('GR-sess-3')->andReturn([]);
        }));

        // Lookup by affiliate click id when no MSISDN is given (msisdn / binom_click_id are required_without each other).
        $response = $this->postJson('/api/checkNumber', [
            'binom_click_id' => 'binom-123',
        ], ['api-key' => self::API_KEY]);
        $response->assertOk();
        $body = json_decode($response->getContent(), true);
        $this->assertEquals('GR-sess-3', $body[0]['subsriptions']['session_id']);
    }
}
