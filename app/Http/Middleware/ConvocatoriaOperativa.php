<?php

namespace App\Http\Middleware;

use App\Services\Anfeca\Convocatorias;
use App\Services\Anfeca\SolicitudActiva;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ConvocatoriaOperativa
{
    public function handle(Request $request, Closure $next): Response
    {
        $solicitud = app(SolicitudActiva::class)->borrador($request->user());
        $aviso = $solicitud ? app(Convocatorias::class)->avisoBorrador($solicitud) : null;
        if ($aviso) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $aviso['mensaje'], 'errors' => ['convocatoria' => [$aviso['mensaje']]]], 422);
            }

            return redirect()->route('registro.certificacion')->with('aviso_convocatoria', $aviso);
        }

        return $next($request);
    }
}
