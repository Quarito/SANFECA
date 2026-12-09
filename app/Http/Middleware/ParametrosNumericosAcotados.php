<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F17-06 · Los identificadores numéricos de ruta se acotan a 9 dígitos (menores que el entero de PostgreSQL y de PHP). Un valor mayor responde 404
 * en lugar de provocar un error de tipo (HTTP 500) en el controlador, que además podría revelar detalles internos. No cambia ninguna ruta válida.
 */
class ParametrosNumericosAcotados
{
    private const PARAMETROS = ['solicitud', 'solicitudId', 'usuario', 'coordinador', 'incidencia', 'id', 'version', 'certificado'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::PARAMETROS as $nombre) {
            $valor = $request->route($nombre);
            if (is_string($valor) && ctype_digit($valor) && strlen(ltrim($valor, '0')) > 9) {
                abort(404);
            }
        }

        return $next($request);
    }
}
