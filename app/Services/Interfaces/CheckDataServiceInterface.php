<?php

namespace App\Services\Interfaces;

// Контракт неполный: CheckDataService реально реализует ещё checkMsisdn,
// addBlackList, updateClickButton, insertEvents — в интерфейс не вынесены.
// CheckDataController их всё равно вызывает через свойство, типизированное этим
// интерфейсом (в рантайме работает, т.к. объект — конкретный класс, но IDE/статанализ
// такие вызовы не увидят).
interface CheckDataServiceInterface
{
    public function checkUniqueId($uniqueId);
    public function blockNumber($request);
}
