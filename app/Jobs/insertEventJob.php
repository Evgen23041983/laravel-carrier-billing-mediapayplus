<?php

namespace App\Jobs;
namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;


// Диспатчится из CheckDataService::insertEvents() через dispatchAfterResponse() —
// клиент получает ответ сразу, не дожидаясь записи в БД.
class insertEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function handle()
    {
        // Агрегированный счётчик событий по часу (date = начало часа) — если строка
        // с таким ключом уже есть за этот час, просто увеличиваем count, а не плодим
        // по строке на каждое событие.
        DB::statement("
            INSERT INTO click_event (pub_id, partner_id, event_type, count, date, company, os)
            VALUES (?, ?, ?, 1, ?, ?, ?)
            ON DUPLICATE KEY UPDATE count = count + 1
        ", [
                    $this->data['pub_id'] ?? null,
                    $this->data['partner_id'] ?? null,
                    $this->data['event_type'] ?? 0,
                    now()->startOfHour(),
                    $this->data['company'] ?? null,
                    $this->data['os'] ?? 'unknown',
                ]);
    }
}
