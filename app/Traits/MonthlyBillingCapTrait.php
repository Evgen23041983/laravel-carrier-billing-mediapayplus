<?php

namespace App\Traits;

/**
 * Регуляторный (EETT, Греция) месячный потолок начислений на подписчика —
 * config('mediapayplus.monthly_cap'), по умолчанию 27.48€ с НДС. ОБЯЗАТЕЛЬНО
 * проверять этим методом перед КАЖДЫМ платным MT (и в фолбэк-цепочке
 * SubscribeService, и в ежедневном RebillService) — иначе можно легально
 * пробить регуляторный лимит и получить проблемы с EETT.
 *
 * Суммируются только подтверждённые (DELIVERED) списания — и по первой
 * подписке, и по всем ребиллам за текущий календарный месяц. Сравнение через
 * округление до центов (int), а не через float — чтобы не словить ошибку
 * округления на границе кап-суммы.
 *
 * Класс, подключающий трейт, обязан иметь свойства $rebillRepository
 * (RebillRepositoryInterface) и $deliveryMessageSMSRepository
 * (DeliveryMessageSMSRepositoryInterface) — трейт их не объявляет сам.
 */
trait MonthlyBillingCapTrait
{
    private function wouldExceedMonthlyCap(string $sessionId, float $nextTariff): bool
    {
        $monthStart = date('Y-m-01 00:00:00');
        $monthEnd = date('Y-m-t 23:59:59');

        $chargedCents = (int) round($this->rebillRepository->getMonthlyChargedTotal($sessionId, $monthStart, $monthEnd) * 100)
            + (int) round($this->deliveryMessageSMSRepository->getMonthlyChargedTotal($sessionId, $monthStart, $monthEnd) * 100);
        $capCents = (int) round(((float) config('mediapayplus.monthly_cap', 27.48)) * 100);

        // Проверяем "с запасом" — считаем, влезет ли СЛЕДУЮЩЕЕ списание, а не только
        // то, что уже начислено, чтобы не пробить кап уже отправленным MT.
        return $chargedCents + (int) round($nextTariff * 100) > $capCents;
    }
}
