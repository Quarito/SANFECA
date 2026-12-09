<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las cuentas de coordinación no utilizan el flujo de solicitantes
 * (no capturan datos personales ni crean solicitudes): se envían a su módulo.
 * Invitados y solicitantes continúan sin cambios.
 */
class SoloSolicitantes
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->esCoordinador()) {
            return redirect()->route('coordinacion.inicio');
        }
        // El rol admin (Administración técnica) NUNCA utiliza el flujo de solicitantes: con autorización vigente va a su módulo; sin ella, se deniega (no se trata como solicitante).
        if ($request->user()?->rol === \App\Models\Cuenta::ROL_ADMIN) {
            abort_unless($request->user()->esAdminTecnico(), 403);

            return redirect()->route('admin.inicio');
        }

        return $next($request);
    }
}
