<?php

namespace Tests\Feature\Admin;

use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * Feature tests for POST /api/getLookupData (StatasticController::getLookupData).
 * No api-key required, no request validation at all (see skill lookup-data-hlr).
 */
class LookupDataTest extends TestCase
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

    public function test_returns_hlr_data_grouped_by_date_partner_pub(): void
    {
        $this->app->instance(ClickIdRepositoryInterface::class, tap(Mockery::mock(ClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('loadHLRData')
                ->once()
                ->with([
                    'start' => '2026-07-01',
                    'end' => '2026-07-31',
                    'partner_ids' => ['5'],
                    'affiliate_ids' => [],
                    'group_by' => [],
                ])
                ->andReturn([
                    ['date' => '2026-07-01', 'partner_id' => '5', 'pub_id' => '10', 'invalid' => 2, 'success' => 8, 'count' => 10],
                ]);
        }));

        $response = $this->postJson('/api/getLookupData', [
            'date_start' => '2026-07-01',
            'date_end' => '2026-07-31',
            'partner_ids' => ['5'],
        ]);

        $response->assertOk();
        $response->assertJson([
            'lookupData' => [
                ['date' => '2026-07-01', 'partner_id' => '5', 'pub_id' => '10', 'invalid' => 2, 'success' => 8, 'count' => 10],
            ],
        ]);
    }

    public function test_no_api_key_required(): void
    {
        $this->app->instance(ClickIdRepositoryInterface::class, tap(Mockery::mock(ClickIdRepositoryInterface::class), function ($m) {
            $m->shouldReceive('loadHLRData')->once()->andReturn([]);
        }));

        // Deliberately no api-key header — this route doesn't require one.
        $response = $this->postJson('/api/getLookupData', [
            'date_start' => '2026-07-01',
            'date_end' => '2026-07-31',
        ]);

        $response->assertOk();
    }
}
