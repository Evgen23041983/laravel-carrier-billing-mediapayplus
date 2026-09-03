<?php

namespace App\Repositories;

use App\Repositories\Interfaces\UserAgentRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Разобранный User-Agent (см. ParseUserAgentTrait) — сырой лог по клику для антифрода/аналитики.
class UserAgentRepository implements UserAgentRepositoryInterface
{

    public function addUserAgent(array $userAgent): int
    {
        return DB::table('user_agents')->insertGetId([
            'browser' => $userAgent['browser'],
            'os' => $userAgent['os'],
            'device' => $userAgent['device'],
            'ip' => $userAgent['ip'],
            'row' => $userAgent['row'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
