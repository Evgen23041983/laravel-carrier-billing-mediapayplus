<?php

namespace App\Http\Middleware;

use App\Traits\RandomizerTrait;
use Closure;
use Illuminate\Http\Request;

// Зарегистрирован как алиас 'notification', но реально ни один активный роут
// его не подключает (MO-коллбэк сейчас идёт через mo.notification/
// NormalizesMoNotification). Набор полей (countryId/operatorId/aggServiceId и
// т.п.) не совпадает с текущими MediaPayPlus MO-полями — похоже на старый
// IDEX-флоу. Проверить перед использованием, актуален ли он ещё.
class Notification
{
    use
        RandomizerTrait;
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $request['msisdn'] = $request['msisdn'] ?? null;
        $request['countryId'] = $request['countryId'] ?? null;
        $request['operatorId'] = (int) $request['operatorId'] ?? null;
        $request['serviceId'] = $request['serviceId'] ?? null;
        $request['shortCode'] = $request['shortCode'] ?? null;
        $request['notificationType'] = (int) $request['notificationType'] ?? null;
        $request['chargeStatus'] = $request['chargeStatus'] ?? 0;
        $request['chargeAmount'] = $request['chargeAmount'] ?? 0;
        $request['transId'] = $request['transId'] ?? 'unknown'. self::getRandomInteger(10, false);
        $request['billingType'] = $request['billingType'] ?? null;
        $request['reason'] = $request['reason'] ?? null;
        $request['aggServiceId'] = $request['aggServiceId'] ?? null;
        $request['keyword'] = $request['keyword'] ?? null;
        return $next($request);
    }
}
