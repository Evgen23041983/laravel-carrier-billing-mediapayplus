<?php

namespace App\Repositories\Interfaces;

/** Список тестовых номеров — для них пропускается часть проверок (см. вызовы в сервисах). */
interface TestNumbersRepositoryInterface
{
    /**
     * @return mixed
     */
    public function getTestNumbers(): mixed;
}
