<?php

namespace App\Http\Middleware;

use App\Services\Admin\InicializacionAdmin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La ventana de 24 h de la activación inicial del Admin comienza con la PRIMERA solicitud web tras el despliegue autorizado (no con el despliegue en sí,
 * ni con comandos de consola) y se guarda en el almacén privado: reinicios de Apache/PHP-FPM y despliegues posteriores no la reinician. Sin
 * `autorizacion_admin/autorizacion.json` en el paquete no hace nada (un archivo inexistente por petición).
 */
class IniciarVentanaActivacion
{
    public function handle(Request $request, Closure $next): Response
    {
        if (is_file(rtrim((string) config('anfeca_admin.inicializacion.directorio'), '/').'/autorizacion.json')) {
            app(InicializacionAdmin::class)->registrarPrimeraOperacion();
        }

        return $next($request);
    }
}
