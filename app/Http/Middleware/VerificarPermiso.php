<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class VerificarPermiso
{
    /**
     * Uso: permiso:productos (con varias claves basta una).
     */
    public function handle(Request $request, Closure $next, ...$claves)
    {
        if (!$request->user() || !$request->user()->tienePermiso(...$claves)) {
            return response()->json(['message' => 'No tiene permiso para realizar esta acción.'], 403);
        }

        return $next($request);
    }
}
