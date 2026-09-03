<?php

namespace App\Enums;

// Похоже, нигде фактически не используется (нет ни одного ResponseStatus::CASE по
// коду) — только импортируется в паре мест (PinSubscribeService/PinSubscribeController)
// без реального обращения к кейсам. Судя по названиям кейсов (USER_PERIOD_BETWEEN_
// CHARGES, INVALID_PIN, SESSION_OPENED, OVERCAPA) — остаток PIN/OTP-флоу, который в
// этой интеграции не используется (см. StatusEnum — фактически применяемый набор
// статусов для addNumber()).
enum ResponseStatus: int
{
    case ERROR = 400;
    case SERVICE_NOT_FOUND = 1004;
    case SUCCESS = 200;
    case USER_ALREADY_SUBSCRIBED = 420;
    case USER_PERIOD_BETWEEN_CHARGES = 416;
    case NO_PROVIDER = 410;
    case INVALID_PIN = 401;
    case SESSION_OPENED = 412;
    case OVERCAPA = 424;

    public function text(): string
    {
        return match($this) {
            self::ERROR => 'Error',
            self::SERVICE_NOT_FOUND => 'service not found',
            self::SUCCESS => 'OK',
            self::USER_ALREADY_SUBSCRIBED => 'user is already subscribed',
            self::USER_PERIOD_BETWEEN_CHARGES => 'The period between charges is not over',
            self::NO_PROVIDER => 'No provider',
            self::INVALID_PIN => 'invalid PIN',
            self::SESSION_OPENED => 'Session already opened',
            self::OVERCAPA => 'Overcapa',
        };
    }
}
