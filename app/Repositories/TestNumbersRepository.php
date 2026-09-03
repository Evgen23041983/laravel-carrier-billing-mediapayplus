<?php

namespace App\Repositories;

use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Номера из БД-таблицы test_numbers — отдельно от захардкоженного списка
// $testNumbers в PinSubscribeService::checkNumberSubscription() (два разных списка).
class TestNumbersRepository implements TestNumbersRepositoryInterface
{
    /**
     * @return mixed
     */
    public function getTestNumbers(): mixed
    {
        return DB::table('test_numbers')
            ->select('msisdn')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }
}
