<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// Зарегистрирован как алиас 'add.pin' в bootstrap/app.php, но ни один роут его
// не подключает — похоже, наследие старого PIN/OTP-флоу. Проверить перед
// использованием, актуален ли он ещё.
class AddPin
{
    use NormalizesMsisdn;

    public function handle(Request $request, Closure $next)
    {
        $request->mergeIfMissing([
            'pin'     => '',
            'service' => 'AIDente',
        ]);

        $this->normalizeMsisdn($request);

        return $next($request);
    }
}
