<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    // /cz/mo* — коллбэки от внешнего агрегатора (старый IDEX-флоу), у них
    // физически не может быть нашего CSRF-токена, поэтому исключены.
    protected $except = [
        '/cz/mo',
        '/cz/mo/report'
    ];
}
