<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class NormalizesMoNotification
{
    /**
     * Defaults/normalizes the fields ReportService::notification reads,
     * so the service can trust they're present instead of falling back itself.
     *
     * Подставляет дефолты для полей MO-коллбэка MediaPayPlus (/sub/notification)
     * и нормализует ключевое слово подписчика (message) для сравнения с
     * config('mediapayplus.keywords').
     */
    public function handle(Request $request, Closure $next)
    {
        $request['msisdn']  = $request['msisdn'] ?? null;
        $request['mnc']     = $request['mnc'] ?? null;
        // Aggregator has been observed double-encoding this field (e.g. "STOP%20DN"
        // arrives with the %20 still literal after Laravel's own request parsing) —
        // urldecode() before normalizing so keyword comparisons see the real text.
        // (Агрегатор иногда шлёт message двойным url-encode — раскодируем перед
        // сравнением с ключевыми словами, иначе AI/STOP не распознаются.)
        $request['message'] = strtoupper(trim(urldecode((string) ($request['message'] ?? ''))));

        return $next($request);
    }
}
