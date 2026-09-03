<?php

namespace App\Services\Interfaces;

// Контракт неполный: ClickIdService реализует ещё insertClickLogTemp и
// getIdAgent, не вынесенные сюда.
interface ClickIdServiceInterface
{


    public function clickIdService($request);


    public function insertClickIdAPI($request);

    public function delClickLog();


}
