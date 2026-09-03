<?php
namespace App\Enums;

// HTTP-подобные, но НЕ настоящие HTTP-статусы — используются только внутри JSON-тела
// ответа PinSubscribeService::addNumber() (сам HTTP-ответ всегда 200, кроме валидации).
// Реально используются только SUCCESS/ERROR/ALREADY_EXIST/BLOCK/SERVICE_NOT_FOUND —
// остальные кейсы (SUCCESS_PIN/UNAUTHORIZED/SUBSCRIPTION_NOT_EXIST/OTHER/UNKNOWN)
// нигде по коду не используются.
enum StatusEnum: int
{
    case SUCCESS = 200;
    case SUCCESS_PIN = 201;
    case ERROR = 400;
    case UNAUTHORIZED = 1001;
    case SUBSCRIPTION_NOT_EXIST = 1002;
    case OTHER = 1003;
    case SERVICE_NOT_FOUND = 1004;
    case ALREADY_EXIST = 420;
    case UNKNOWN = 1008;
    case BLOCK = 403;

    public function text(): string
    {
        return match($this) {
            self::ERROR => 'Error',
            self::SERVICE_NOT_FOUND => 'service not found',
            self::SUCCESS => 'OK',
            self::SUCCESS_PIN => 'OK',
            self::UNAUTHORIZED => 'API Unauthorized',
            self::ALREADY_EXIST => 'User is already subscribed',
            self::BLOCK => 'Number is blocked',
            default => 'Unknown status',
        };
    }

}
