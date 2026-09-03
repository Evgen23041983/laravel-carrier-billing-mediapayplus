<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// Basic-auth-подобная проверка для коллбэков старого агрегатора IDEX (не
// MediaPayPlus) — логин/пароль сверяются с config('idex.*').
class IdexCallbackAuth
{
    public function handle(Request $request, Closure $next)
    {
        $expectedUser     = config('idex.callback_user');
        $expectedPassword = config('idex.callback_password');

        if (
            $request->input('User') !== $expectedUser ||
            $request->input('Password') !== $expectedPassword
        ) {
            Log::channel('single')->warning('IDEX callback auth failed', [
                'ip'   => $request->ip(),
                'User' => $request->input('User'),
            ]);

            // Return 200 so IDEX does not retry the callback
            // (отдаём 200 вместо 401/403, чтобы IDEX не начал ретраить коллбэк)
            return response('OK', 200);
        }

        return $next($request);
    }
}