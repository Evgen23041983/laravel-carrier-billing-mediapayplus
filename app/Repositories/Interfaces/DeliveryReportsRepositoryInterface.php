<?php

namespace App\Repositories\Interfaces;

interface DeliveryReportsRepositoryInterface
{
    /**
     * Записывает необработанный DN-коллбэк от MediaPayPlus в `delivery_reports` как есть,
     * независимо от дедупликации/бизнес-логики в SubscribeService — это аудит-лог самого
     * факта получения DN, а не таблица состояния подписки.
     */
    public function logDeliveryReport(
        ?string $messageId,
        ?string $msisdn,
        ?string $sessionId,
        ?int $status,
        ?string $statusText,
        ?string $errorCode,
        ?string $errorMessage
    ): void;
}
