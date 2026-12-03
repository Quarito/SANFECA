<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use App\Services\Anfeca\DocumentosPdm;
use App\Services\Anfeca\Tramites;
use App\Services\Coordinacion\AlcanceZona;
use App\Services\Coordinacion\RevisionDocumental;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Revision documental sobre las tablas institucionales.
 *
 * Reutiliza las rutas de coordinacion y delega las escrituras
 * al servicio RevisionDocumental.
 *
 * No depende de revisiones_documentales ni activa PDM.
 */
final class RevisionDocumentalController extends Controller
{
    public function __construct(
        private readonly RevisionDocumental $revision,
        private readonly AlcanceZona $alcance,
        private readonly Tramites $tramites,
    ) {
    }

    /**
     * Restringe las operaciones al superusuario nacional
     * con acceso al expediente correspondiente.
     */
    private function autorizar(
        Request $request,
        int $solicitud
    ): Cuenta {
        $usuario = $request->user();

        abort_unless(
            $usuario instanceof Cuenta
            && $this->alcance->esNacional($usuario)
            && Gate::forUser($usuario)
                ->allows('acceder-coordinacion'),
            403
        );

        $modelo = $this->tramites->porId($solicitud);

        abort_unless(
            $modelo !== null
            && Gate::forUser($usuario)->allows(
                'descargarDocumentoComoCoordinacion',
                $modelo
            ),
            404
        );

        abort_unless(
            $modelo->estado === 'enviado',
            409,
            'Solo se revisan solicitudes enviadas.'
        );

        return $usuario;
    }

    /**
     * Las respuestas documentales no deben almacenarse
     * en caches compartidas ni en el navegador.
     */
    private function respuesta(array $datos): JsonResponse
    {
        return response()->json($datos)
            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            )
            ->header('Pragma', 'no-cache')
            ->header(
                'Referrer-Policy',
                'no-referrer'
            );
    }

    /**
     * Resumen de documentos probatorios revisables.
     * Los archivos sin referencia verificable se excluyen.
     */
    public function resumen(
        Request $request,
        int $solicitud
    ): JsonResponse {
        $usuario = $this->autorizar(
            $request,
            $solicitud
        );

        $documentos = [];
        $noRevisables = [];

        foreach (
            DocumentosPdm::PROBATORIOS as $campo
        ) {
            try {
                $documentos[$campo] =
                    $this->revision->consultar(
                        $usuario,
                        $solicitud,
                        $campo
                    );
            } catch (HttpExceptionInterface $e) {
                if (
                    !in_array(
                        $e->getStatusCode(),
                        [404, 409],
                        true
                    )
                ) {
                    throw $e;
                }

                $noRevisables[] = $campo;
            }
        }

        return $this->respuesta([
            'solicitud_id' => $solicitud,
            'documentos' => $documentos,
            'no_revisables' => $noRevisables,
        ]);
    }

    /**
     * Recupera el historial de estados de la version
     * documental vigente y autorizada.
     */
    public function historial(
        Request $request,
        int $solicitud,
        string $campo
    ): JsonResponse {
        $usuario = $this->autorizar(
            $request,
            $solicitud
        );

        $actual = $this->revision->consultar(
            $usuario,
            $solicitud,
            $campo
        );

        $historial = DB::table(
            'estado_solicitud_documento as e'
        )
            ->join(
                'estado_documento as c',
                'c.esdo_id_estado_documento',
                '=',
                'e.esdo_id_estado_documento'
            )
            ->where(
                'e.esdo_id_documentacion',
                $actual['documentacion_id']
            )
            ->orderBy(
                'e.esdo_id_estado_solicitud_docume'
            )
            ->get([
                'e.esdo_id_estado_solicitud_docume as id',
                'e.esdo_id_estado_documento as estado_id',
                'c.esdo_estado_documento as estado',
                'e.esdo_observacion as observacion',
                'e.esdo_fecha as fecha',
                'e.esdo_hora as hora',
            ]);

        return $this->respuesta([
            'actual' => $actual,
            'historial' => $historial->all(),
        ]);
    }

    /**
     * Registra una validacion o rechazo.
     * El servicio comprueba nuevamente permisos,
     * version, concurrencia y estado de la solicitud.
     */
    public function registrar(
        Request $request,
        int $solicitud,
        string $campo
    ): JsonResponse {
        $usuario = $this->autorizar(
            $request,
            $solicitud
        );

        $datos = $request->validate([
            'estado_id' => [
                'required',
                'integer',
                'in:2,3',
            ],
            'observacion' => [
                'nullable',
                'string',
                'max:300',
            ],
            'token' => [
                'required',
                'string',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'ultimo_evento' => [
                'required',
                'integer',
                'min:1',
            ],
        ]);

        $resultado = $this->revision->registrar(
            $usuario,
            $solicitud,
            $campo,
            (int) $datos['estado_id'],
            (string) ($datos['observacion'] ?? ''),
            $datos['token'],
            (int) $datos['ultimo_evento']
        );

        return $this->respuesta([
            'mensaje' => 'Revision registrada correctamente.',
            'actual' => $resultado,
        ]);
    }
}
