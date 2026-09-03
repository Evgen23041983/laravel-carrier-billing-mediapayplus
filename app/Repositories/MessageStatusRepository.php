<?php

namespace App\Repositories;

use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Lookup id по текстовому статусу (не по DN-коду 0-5 напрямую). Инжектится в
// SubscribeService/TestController, но реально нигде не вызывается — мёртвый код.
// Опечатка "Mesaage" в двух методах не исправляю — не моя задача, только комментарии.
class MessageStatusRepository implements MessageStatusRepositoryInterface
{
    /**
     * @param $status
     * @return int
     */
    public function getMesaageStatus($status): int
    {
        return DB::table('message_statuses')
            ->where('status', '=', $status)
            ->value('id');
    }

    // Дубль getMesaageStatus(), но читает из message_statuses_sub — отдельной таблицы
    // для "sub"-варианта статусов.
    public function getMesaageStatusSub($status)
    {
        return DB::table('message_statuses_sub')
            ->where('status', '=', $status)
            ->value('id');
    }

    // Байт-в-байт дубликат getMesaageStatus() (та же таблица message_statuses),
    // только без опечатки в имени.
    public function getMessageStatusSub($status): int
    {
        return DB::table('message_statuses')
            ->where('status', '=', $status)
            ->value('id');
    }
}
