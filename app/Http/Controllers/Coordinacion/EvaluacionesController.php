<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\ConsultaSolicitudes;
use App\Services\Coordinacion\EvaluacionNumerica;
use App\Services\Coordinacion\RecepcionDocumental;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Evaluaciones (Fase 14). Solo expedientes COMPLETOS dentro del alcance del usuario. La captura es exclusivamente
 * numérica; el resultado se calcula (EvaluacionNumerica). Sin dictámenes, folios ni certificados (reglas pendientes).
 */
final class EvaluacionesController extends Controller
{
    private const POR_PAGINA = 20;

    public function index(
        Request $request,
        RecepcionDocumental $recepcion,
        ConsultaSolicitudes $consulta,
        EvaluacionNumerica $evaluacion
    ) {
        $usuario = $request->user();

        $recepcion->autorizar($usuario);
        $recepcion->comprobarCatalogos();

        // H-11: «Pendientes de entrega» ya no es un filtro válido (la pantalla solo contiene expedientes completos).
        $datos = $request->validate([
            'folio' => ['nullable', 'integer', 'min:1'],
            'estado' => ['nullable', 'in:completadas,evaluadas'],
        ]);

        $base = $consulta->base($usuario)
            ->where('s.estado', 'enviado')
            ->select([
                's.id',
                's.tipo_tramite',
                's.area_certificacion',
                's.fecha_envio',
                'd.nombres',
                'd.apellido_paterno',
                'd.apellido_materno',
                'i.nombre as institucion',
            ])
            ->distinct();

        $recepcion->filtrarCompletas($base);

        // Fase 18.1: una evaluación NUEVA con la evidencia pendiente, inconsistente o no disponible NO está concluida (ni cuenta en los indicadores). `con_fila` = existe la fila.
        $evidencias = app(\App\Services\Coordinacion\EvidenciaEvaluacion::class);
        $noConcluidas = $evidencias->noConcluidas();
        $ids = array_keys($noConcluidas);
        $base->selectRaw('EXISTS (SELECT 1 FROM evaluacion ev WHERE ev.eval_id_solicitud = s.id'.($ids !== [] ? ' AND ev.eval_id_evaluacion NOT IN ('.implode(',', array_fill(0, count($ids), '?')).')' : '').') AS evaluada', $ids)
            ->selectRaw('EXISTS (SELECT 1 FROM evaluacion ev WHERE ev.eval_id_solicitud = s.id) AS con_fila');

        $q = DB::query()->fromSub($base, 't');

        $resumen = (clone $q)
            ->selectRaw('COUNT(*) AS total, COUNT(*) FILTER (WHERE NOT evaluada) AS completadas, COUNT(*) FILTER (WHERE evaluada) AS evaluadas')
            ->first();

        if (!empty($datos['folio'])) {
            $q->where('id', $datos['folio']);
        }

        match ($datos['estado'] ?? '') {
            'completadas' => $q->where('evaluada', false),
            'evaluadas' => $q->where('evaluada', true),
            default => null,
        };

        // Orden determinista (folio descendente) y consecutivo visual continuo entre páginas y filtros (H-07).
        $solicitudes = $q->orderByDesc('id')->paginate(self::POR_PAGINA)->withQueryString();
        $primero = (int) ($solicitudes->firstItem() ?? 1);

        $filas = $solicitudes->getCollection()->values()->map(function ($s, int $i) use ($evaluacion, $primero, $usuario) {
            $modelo = app(\App\Services\Anfeca\Tramites::class)->porId((int) $s->id);
            $requiere = $modelo !== null && EvaluacionNumerica::requierePuntuacion($modelo);
            $inciso = \App\Services\Anfeca\RequisitosArticulo::inciso($modelo);
            $articuloPendiente = \App\Services\Anfeca\RequisitosArticulo::incisoPendiente($modelo);
            $tramiteTexto = match (true) {
                $s->tipo_tramite === 'inicial' => 'Primera vez',
                $articuloPendiente => 'Refrendo por artículo',
                $inciso !== null => 'Refrendo por artículo '.$inciso,
                default => 'Refrendo',
            };
            $pendienteEv = !$s->evaluada && $s->con_fila;   // evaluación registrada cuya evidencia aún no está confirmada: NO concluida
            $registrada = $s->evaluada ? $evaluacion->cargar((int) $s->id) : null;
            $idFila = $s->con_fila ? (int) DB::table('evaluacion')->where('eval_id_solicitud', $s->id)->value('eval_id_evaluacion') : null;
            $completa = $s->evaluada ? true : $evaluacion->documentacionElectronicaCompleta((int) $s->id);

            return [
                'num' => $primero + $i,                       // consecutivo visual: NO es folio ni identificador
                'folio' => (int) $s->id,
                'solicitante' => trim(implode(' ', array_filter([$s->nombres, $s->apellido_paterno, $s->apellido_materno]))),
                'institucion' => $s->institucion,
                'tramite' => $tramiteTexto,
                'requiere_puntuacion' => $requiere,
                'articulo_pendiente' => $articuloPendiente,
                'area' => $s->area_certificacion,
                'evaluada' => (bool) $s->evaluada,
                'puntuacion' => $registrada['puntuacion'] ?? null,
                'resultado' => $registrada['resultado'] ?? EvaluacionNumerica::resultado(null),
                'fecha' => $registrada['fecha'] ?? null,
                'hora' => $registrada['hora'] ?? null,
                'inconsistente' => !$completa || $articuloPendiente || ($modelo?->tipo_tramite === 'refrendo' && $modelo->datosRefrendo === null),
                'urlExpediente' => route('coordinacion.solicitudes.ver', $s->id),
                'urlGuardar' => route('coordinacion.evaluaciones.registrar', $s->id),
                'urlEvidencia' => route('coordinacion.evaluaciones.evidencia', $s->id),
                'evidencia' => app(\App\Services\Coordinacion\EvidenciaEvaluacion::class)->situacion((int) $s->id, $requiere, $idFila),
                'evidencia_pendiente' => $pendienteEv,
                'urlReconciliar' => route('coordinacion.evaluaciones.evidencia.reconciliar', $s->id),
            ];
        })->all();

        return response()->view('coordinacion.evaluaciones', [
            'solicitudes' => $solicitudes,
            'resumen' => $resumen,
            'datos' => $datos,
            'filas' => $filas,
            'parametros' => ['minimo' => EvaluacionNumerica::minimo(), 'maximo' => EvaluacionNumerica::maximo()],
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** Carga y valida la evidencia Excel (temporal): no registra la evaluación. */
    public function cargarEvidencia(Request $request, int $solicitud, \App\Services\Coordinacion\EvidenciaEvaluacion $evidencia): JsonResponse
    {
        $request->validate(['excel' => ['required', 'file']], ['excel.required' => 'Seleccione el archivo Excel que respalda la evaluación.', 'excel.file' => 'La carga del archivo no se completó. Inténtelo de nuevo.', 'excel.uploaded' => 'El archivo no pudo cargarse: puede exceder el tamaño que permite el servidor (upload_max_filesize = '.ini_get('upload_max_filesize').', post_max_size = '.ini_get('post_max_size').'). Solicite a la administración técnica revisar los límites de carga.']);
        $r = $evidencia->recibir($request->user(), $solicitud, $request->file('excel'));

        return response()->json(['mensaje' => 'Archivo validado.', 'evidencia' => $r])->header('Cache-Control', 'no-store');
    }

    public function cancelarEvidencia(Request $request, int $solicitud, \App\Services\Coordinacion\EvidenciaEvaluacion $evidencia): JsonResponse
    {
        $evidencia->cancelar($request->user(), $solicitud, (string) $request->input('token', ''));

        return response()->json(['mensaje' => 'Archivo descartado.']);
    }

    /** Reintenta la confirmación de la evidencia de una evaluación pendiente (única vía de recuperación; escritura). */
    public function reconciliarEvidencia(Request $request, int $solicitud, \App\Services\Coordinacion\EvidenciaEvaluacion $evidencia, EvaluacionNumerica $evaluacion): JsonResponse
    {
        app(\App\Services\Coordinacion\RecepcionDocumental::class)->autorizar($request->user());
        abort_unless(app(ConsultaSolicitudes::class)->permite($request->user(), $solicitud), 404);
        $estado = $evidencia->reconciliar($solicitud);
        $id = DB::table('evaluacion')->where('eval_id_solicitud', $solicitud)->value('eval_id_evaluacion');
        $sit = $evidencia->situacion($solicitud, true, $id === null ? null : (int) $id);
        abort_unless($sit['concluida'], 409, 'La evidencia sigue sin poder confirmarse ('.$sit['etiqueta'].'). Consulte a la administración técnica.');

        return response()->json(['mensaje' => 'Evidencia confirmada.', 'evaluacion' => $evaluacion->cargar($solicitud), 'evidencia' => $sit, 'reconciliacion' => $estado]);
    }

    /** Descarga autenticada y autorizada (alcance por zona) de la evidencia confirmada. */
    public function descargarEvidencia(Request $request, int $solicitud, \App\Services\Coordinacion\EvidenciaEvaluacion $evidencia)
    {
        $d = $evidencia->paraDescarga($request->user(), $solicitud);
        abort_if($d === null, 404);

        return response()->download($d['ruta'], $d['nombre'], ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** Registra la evaluación numérica. Laravel valida, autoriza, bloquea y persiste; responde con la fila recargada de PostgreSQL. */
    public function registrar(Request $request, int $solicitud, EvaluacionNumerica $evaluacion): JsonResponse
    {
        $request->validate(['confirmacion' => ['required', 'accepted']], ['confirmacion.accepted' => 'Debe confirmar el registro de la evaluación.']);

        $fila = $evaluacion->registrar($request->user(), $solicitud, $request->input('puntuacion'), $request->input('evidencia'));

        return response()->json(['mensaje' => 'Evaluación registrada.', 'evaluacion' => $fila]);
    }
}
