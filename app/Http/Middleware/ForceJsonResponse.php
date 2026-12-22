<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route /api/* selalu dijawab JSON (401 Unauthenticated, 422 validasi, dst.),
 * walau pemanggil lupa header Accept, supaya tidak pernah dialihkan ke halaman login HTML.
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
