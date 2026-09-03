<?php

namespace App\Services;

use App\Traits\CurlTrait;
use App\Traits\LogsTrait;
use App\Traits\MessagePlaceholdersTrait;
use App\Traits\ParseUserAgentTrait;
use App\Traits\RandomizerTrait;
use App\Traits\TelegramTrait;

/**
 * Базовый класс для всех sub-сервисов (PinSubscribeService, ReportService,
 * SubscribeService, RebillService и др.) — подключает общие трейты: логирование
 * (LogsTrait), curl-запросы (CurlTrait), генерацию случайных строк (RandomizerTrait),
 * алерты в Telegram (TelegramTrait), парсинг User-Agent (ParseUserAgentTrait) и
 * подстановку плейсхолдеров {service name}/{keyword}/{portal url} в тексты SMS
 * (MessagePlaceholdersTrait). Собственной логики не содержит.
 */
class MainService
{
    use LogsTrait,
        CurlTrait,
        RandomizerTrait,
        TelegramTrait,
        ParseUserAgentTrait,
        MessagePlaceholdersTrait;
}
