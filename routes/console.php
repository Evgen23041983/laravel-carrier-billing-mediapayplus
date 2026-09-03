<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// Дефолтная Laravel-команда, реальных cron/artisan-команд проекта тут нет
// (ребилл запускается через /api/rebill по внешнему HTTP-cron, не через artisan).
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
