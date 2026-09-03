<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// Подставляет дефолты для /confirm-mo-generation (вход в флоу подписки — приём
// MSISDN с лендинга), чтобы PinSubscribeService::addNumber() не падал на
// отсутствующих полях, если лендинг их не передал (например, при ручном тесте).
class AddNumber
{
    use NormalizesMsisdn;

    public function handle(Request $request, Closure $next)
    {
        $request->mergeIfMissing([
            'userip' => '1.1.1.1',
            'url'    => '',
        ]);

        // Если clickid не пришёл — генерируем временный для теста.
        $clickid = $request->input('clickid');
        $request->merge([
            'clickid' => empty($clickid) ? 'R' . rand(1000, 9999) : $clickid,
        ]);

        $this->normalizeMsisdn($request);

        return $next($request);
    }
}
