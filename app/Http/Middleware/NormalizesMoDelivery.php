<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class NormalizesMoDelivery
{
    /**
     * Defaults/normalizes the fields SubscribeService::smsDeliveryAction reads,
     * so the service can trust they're present instead of falling back itself.
     *
     * Подставляет дефолты для полей DN-коллбэка MediaPayPlus (/sub/delivery),
     * чтобы SubscribeService мог считать их гарантированно существующими.
     */
    public function handle(Request $request, Closure $next)
    {
        $request['messageId']   = $request['messageId'] ?? null;
        $request['msisdn']      = $request['msisdn'] ?? null;
        $request['referenceId'] = $request['referenceId'] ?? null;
        // Status is always a numeric code (0=ERROR .. 5=UNDELIVERED) per the MediaPayPlus docs.
        // status всегда приводится к int (дефолт -1 для отсутствующего/битого значения —
        // не совпадает ни с одним реальным кодом, такие DN дальше просто логируются).
        $request['status']      = (int) ($request['status'] ?? -1);

        return $next($request);
    }
}
