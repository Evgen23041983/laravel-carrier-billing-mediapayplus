<?php

namespace App\Repositories;

use App\Repositories\Interfaces\KeywordRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Полный список ключевых слов из таблицы keywords (не путать с per-service
// config('mediapayplus.keywords') — это отдельная, project-level конфигурация).
class KeywordRepository implements KeywordRepositoryInterface
{
    /**
     * @return array
     */
    public function  selectKeywordsData(): array
    {
        return DB::table('keywords')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }
}
