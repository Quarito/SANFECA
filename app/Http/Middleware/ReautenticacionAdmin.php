<?php

namespace App\Http\Middleware;

use App\Services\Admin\AutorizacionAdmin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** F17-02 · Operaciones sensibles del Admin: exigen haberse reautenticado (contraseña propia) en los últimos minutos. */
class ReautenticacionAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!AutorizacionAdmin::reautenticado($request)) {
            return response()->json(['message' => 'Confirme su contraseña para realizar esta operación.', 'reautenticacion_requerida' => true], 423);
        }

        return $next($request);
    }
}
