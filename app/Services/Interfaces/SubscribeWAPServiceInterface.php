<?php

namespace App\Services\Interfaces;

// Пустой контракт. Забинжен в ServiceServiceProvider на класс SubscribeWAPService,
// которого нет в app/Services/ — resolve через контейнер сфейлится. Единственный
// потребитель, SubscribeWAPController, ни на один роут не навешан — не достижимо
// сейчас, но при добавлении роута сразу упадёт "Class not found".
interface SubscribeWAPServiceInterface
{

}
