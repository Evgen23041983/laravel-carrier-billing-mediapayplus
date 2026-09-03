<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

// Проверка заголовка api-key для админских/статистических роутов (/rawAdmin,
// /checkNumber, /report-data, /report-rebills и т.п., алиас 'api.key').
// The secret comes from ADMIN_API_KEY (config/services.php).
class checkData
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $apiKey = $request->header('api-key');
        if(!$apiKey) {
            return Response::json([
                'code' => 403,
                'error' => 'Forbidden'
            ], 403);
        } elseif ( ! hash_equals((string) config('services.admin_api_key'), (string) $apiKey)) {
            return Response::json([
                'code' => 401,
                'error' => 'Unauthorized'
            ], 401);
        }

        return $next($request);

    }
}
