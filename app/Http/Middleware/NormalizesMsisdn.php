<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;

// Общий хелпер для AddNumber/AddPin: приводит вход к единому полю msisdn
// (лендинг иногда шлёт 'number' вместо 'msisdn') и убирает ведущие нули
// (международный формат без '+', см. AddNumber.php в app/Http/Requests).
trait NormalizesMsisdn
{
    protected function normalizeMsisdn(Request $request): void
    {
        $msisdn = $request->input('number') ?? $request->input('msisdn');

        $request->merge([
            'msisdn' => $msisdn ? ltrim($msisdn, '0') : null,
        ]);
    }
}
