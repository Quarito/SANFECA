<?php

namespace App\Http\Controllers;

use App\Services\Anfeca\DocumentosPdm;
use App\Services\Anfeca\RequisitosArticulo;
use App\Services\Anfeca\SolicitudActiva;
use App\Services\Anfeca\SolicitudVista as SolicitudCertificacion;
use App\Services\Anfeca\Tramites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Documentos probatorios sobre SOLICITUD_DOCUMENTO, ESTADO_SOLICITUD_DOCUMENTO y PAGO (36 tablas oficiales).
 * Una vez guardados quedan en solo consulta, igual que antes.
 */
class DocumentoProbatorioController extends Controller
{
    public function __construct(
        private readonly SolicitudActiva $activa,
        private readonly DocumentosPdm $documentosPdm,
        private readonly Tramites $tramites,
    ) {
    }

    private const ACADEMICOS = [
        'titulo_origen_archivo' => 'Título de Licenciatura',
        'cedula_origen_archivo' => 'Cédula de Licenciatura',
        'titulo_ultimo_grado_archivo' => 'Título de último grado',
        'cedula_ultimo_grado_archivo' => 'Cédula de último grado',
    ];

    private const NUEVOS = [
        'constancia_antiguedad_archivo' => 'Constancia de Antigüedad',
        'comprobante_pago_archivo' => 'Comprobante de Pago',
    ];

    // OBS-023: los documentos adicionales por inciso y el formato Word se determinan en RequisitosArticulo, la
    // misma regla que usan Finalización, el acuse y la consulta.
    private function esArticulo14(SolicitudCertificacion $solicitud): bool
    {
        return RequisitosArticulo::aplica($solicitud);
    }

    /** @return array<string, string> campo => nombre de los documentos que se capturan en esta pantalla */
    private function camposDocumentos(SolicitudCertificacion $solicitud): array
    {
        return array_merge(self::NUEVOS, RequisitosArticulo::documentos($solicitud));
    }

    // FORMATO_ARTICULO_14_ANFECA
    // Formato oficial (Word) de la solicitud de refrendo por artículo 14.
    private const FORMATO_ARTICULO_14 = 'documentos/ANFECA_Formato_Refrendo_Articulo_14.docx';
    private const FORMATO_ARTICULO_14_NOMBRE = 'Solicitud_Refrendo_Articulo_14_ANFECA.docx';

    /**
     * El formato se ofrece SOLO en refrendos por artículo 14 (incisos 14, 14.1,
     * 14.2 y 14.3). El supuesto 13.1 comparte documentos con el artículo 14
     * (esArticulo14) pero, por ahora, no habilita la descarga del formato.
     */
    private function ofreceFormatoArticulo14(SolicitudCertificacion $solicitud): bool
    {
        return RequisitosArticulo::ofreceFormato($solicitud);
    }

private function solicitudActiva(Request $request): ?SolicitudCertificacion
{
    return $this->activa->borrador($request->user());
}

    private function verificarSolicitud(Request $request)
    {
        $solicitud = $this->solicitudActiva($request);

        if (!$solicitud) {
            return redirect()
                ->route('registro.certificacion')
                ->with('error', 'No existe una solicitud válida para continuar.');
        }

        if (
            $solicitud->tipo_tramite === 'refrendo'
            && !$solicitud->datosRefrendo
        ) {
            return redirect()
                ->route('registro.refrendo')
                ->with('error', 'Primero debe completar los datos de refrendo.');
        }

        // OBS-023: un refrendo marcado por artículo 13 o 14 sin inciso reconocible (expedientes guardados antes de
        // esta corrección) vuelve a Datos de refrendo; nunca se le presentan solo los documentos ordinarios.
        if (RequisitosArticulo::incisoPendiente($solicitud)) {
            return redirect()
                ->route('registro.refrendo')
                ->with('error', 'Seleccione nuevamente el inciso del artículo 13 o 14 para continuar con sus documentos probatorios.');
        }

        // FORMACION_OBLIGATORIA_ETAPA_1_ANFECA
        // Aplica también a refrendos del artículo 14.
        $formacion = $solicitud->formacionAcademica;

        if (
            !$formacion
            || $formacion->formacion_completada_at === null
        ) {
            return redirect()
                ->route('registro.formacion')
                ->with(
                    'error',
                    'Primero debe guardar y autorizar su formación académica.'
                );
        }

        return $solicitud;
    }

    public function create(Request $request)
    {
        $consulta = $this->activa->paraConsulta($request->user());
        $resultado = $consulta?->estado === 'enviado' ? $consulta : $this->verificarSolicitud($request);

        if (!$resultado instanceof SolicitudCertificacion) {
            return $resultado;
        }

        $solicitud = $resultado;
        $formacion = $solicitud->formacionAcademica;
        $documentos = $solicitud->documentosProbatorios;

        $academicos = [];

        foreach (self::ACADEMICOS as $campo => $nombre) {
            if (!\App\Services\Formacion\RequisitosFormacion::documentoAplica($formacion, $campo)) {
                continue;   // solo licenciatura: sin documentos de posgrado
            }
            $ruta = $formacion?->{$campo};
            $disponible = !empty($ruta)
                && $this->documentosPdm->disco()->exists($ruta);

            $academicos[$campo] = [
                'nombre' => $nombre,
                'disponible' => $disponible,
                'url' => $disponible
                    ? route('registro.documentos.ver', $campo)
                    : null,
            ];
        }

        $nuevos = [];

        $esArticulo14 = $this->esArticulo14($solicitud);
        $camposDocumentos = $this->camposDocumentos($solicitud);
        $pideLink = RequisitosArticulo::pideLink($solicitud);

        foreach ($camposDocumentos as $campo => $nombre) {
            $ruta = $documentos?->{$campo};
            $disponible = !empty($ruta)
                && $this->documentosPdm->disco()->exists($ruta);

            $nuevos[$campo] = [
                'nombre' => $nombre,
                'disponible' => $disponible,
                'url' => $disponible
                    ? route('registro.documentos.ver', $campo)
                    : null,
            ];
        }

        return view('registro.documentos-probatorios', [
            'academicos' => $academicos,
            'nuevos' => $nuevos,
            'link' => $pideLink ? old('link', $documentos?->link ?? '') : '',
            'pideLink' => $pideLink,
            'soloLigaPendiente' => $this->soloLigaPendiente($solicitud),
            'ligaEnviadoPendiente' =>
                $solicitud->estado === 'enviado'
                && $this->soloLigaPendiente($solicitud),
            'esArticulo14' => $esArticulo14,
            'documentosBloqueados' => $solicitud->estado === 'enviado' || $documentos !== null,
            'formatoArticulo14Url' => $this->ofreceFormatoArticulo14($solicitud)
                ? route('registro.documentos.formato-articulo-14')
                : null,
        ]);
    }


    /**
     * Permite completar exclusivamente la liga omitida
     * en un refrendo normal que permanece en borrador.
     * No desbloquea documentos previamente guardados.
     */
    private function soloLigaPendiente(
        SolicitudCertificacion $solicitud
    ): bool {
        $documentos = $solicitud->documentosProbatorios;

        return in_array(
                $solicitud->estado,
                ['borrador', 'enviado'],
                true
            )
            && $solicitud->tipo_tramite === 'refrendo'
            && RequisitosArticulo::pideLink($solicitud)
            && $documentos !== null
            && trim((string) ($documentos->link ?? '')) === '';
    }

    private function guardarLigaPendiente(
        Request $request,
        SolicitudCertificacion $solicitud
    ) {
        $datos = $request->validate([
            'link' => ['required', 'url:http,https', 'max:300'],
        ]);

        DB::transaction(function () use ($solicitud, $datos, $request) {

            $actual = $this->tramites->bloquear($solicitud->id);

            abort_unless(
                $actual
                && (int) $actual->persona_id
                    === (int) $request->user()->usua_id_persona
                && $actual->estado === $solicitud->estado
                && $this->soloLigaPendiente($actual),
                409,
                'La solicitud ya no admite esta modificacion.'
            );

            $constancia = $this->documentosPdm
                ->vigentes($actual->id)['constancia_antiguedad_archivo']
                ?? null;

            abort_unless(
                $constancia
                && $this->documentosPdm->rutaDe(
                    $actual->id,
                    (int) $constancia->socu
                ),
                409,
                'No existe una constancia de antiguedad vigente.'
            );

            $referencia = DB::table('solicitud_documento')
                ->where('socu_id_solicitud', $actual->id)
                ->where('socu_id_documentacion', (int) $constancia->socu)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $referencia
                && trim((string) $referencia->sodo_url) === '',
                409,
                'La liga ya fue registrada.'
            );

            $afectadas = DB::table('solicitud_documento')
                ->where('socu_id_solicitud', $actual->id)
                ->where('socu_id_documentacion', (int) $constancia->socu)
                ->update(['sodo_url' => $datos['link']]);

            abort_unless($afectadas === 1, 409);
        });

        return redirect()
            ->route(
                $solicitud->estado === 'enviado'
                    ? 'registro.documentos'
                    : 'registro.compromiso'
            )
            ->with('success', 'La liga de evidencias fue guardada.');
    }


    /**
     * Regularizacion exclusiva de una liga pendiente.
     * No modifica estado, folio, fechas, acuse ni evaluacion.
     */
    public function complementarLiga(Request $request)
    {
        $solicitud = $this->activa->paraConsulta(
            $request->user()
        );

        abort_unless(
            $solicitud
            && $solicitud->estado === 'enviado'
            && (int) $solicitud->persona_id
                === (int) $request->user()->usua_id_persona
            && $this->soloLigaPendiente($solicitud),
            409,
            'No existe una liga pendiente que pueda complementar.'
        );

        return $this->guardarLigaPendiente(
            $request,
            $solicitud
        );
    }

    public function store(Request $request)
    {
        $resultado = $this->verificarSolicitud($request);

        if (!$resultado instanceof SolicitudCertificacion) {
            return $resultado;
        }

        $solicitud = $resultado;
        $actual = $solicitud->documentosProbatorios;

        if ($this->soloLigaPendiente($solicitud)) {
            return $this->guardarLigaPendiente($request, $solicitud);
        }

        if ($actual !== null) {
            return redirect()
                ->route('registro.documentos')
                ->with(
                    'error',
                    'Los documentos probatorios ya fueron guardados. Solo pueden consultarse.'
                );
        }

        $camposDocumentos = $this->camposDocumentos($solicitud);

        // Liga obligatoria en primera vez y refrendo normal.
        // En refrendo por articulo no aplica.
        $reglas = [
            'link' => RequisitosArticulo::pideLink($solicitud)
                ? ['required', 'url:http,https', 'max:300']
                : ['exclude'],
        ];

        foreach ($camposDocumentos as $campo => $nombre) {
            // H-027: nuevas cargas y sustituciones exclusivamente PDF (5 MB); lo ya guardado se conserva.
            $reglas[$campo] = \App\Services\Anfeca\PdfValido::reglas(empty($actual?->{$campo}));
        }

        $datos = $request->validate($reglas);

        foreach (array_keys($camposDocumentos) as $campo) {
            unset($datos[$campo]);
        }

        $rutasCreadas = [];

        try {
            DB::transaction(function () use ($solicitud, $datos, $camposDocumentos, $request, &$rutasCreadas) {
                $solicitudBloqueada = $this->tramites->bloquear($solicitud->id);
                app(\App\Services\Anfeca\EtapasSolicitud::class)->exigirSinInconsistencias((int) $solicitud->id);

                if (!$solicitudBloqueada || $solicitudBloqueada->estado !== 'borrador') {
                    throw new \RuntimeException('La solicitud ya no admite modificaciones.');
                }

                if ($this->documentosPdm->probatorios($solicitudBloqueada->id) !== null) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'documentos' =>
                            'Los documentos ya están guardados y no pueden modificarse.',
                    ]);
                }

                if (
                    RequisitosArticulo::pideLink($solicitudBloqueada)
                    !== RequisitosArticulo::pideLink($solicitud)
                ) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'link' => 'La modalidad cambio. Actualice la pagina.',
                    ]);
                }

                $camposCargados = array_keys(array_filter($camposDocumentos, fn ($nombre, $campo) => $request->hasFile($campo), ARRAY_FILTER_USE_BOTH));
                if (filled($datos['link'] ?? null)) {
                    $camposCargados[] = 'link';
                }
                $this->documentosPdm->verificarCatalogo($camposCargados);

                foreach ($camposDocumentos as $campo => $nombre) {
                    if ($request->hasFile($campo)) {
                        $rutasCreadas[] = $this->documentosPdm->guardar($solicitudBloqueada->id, $campo, $request->file($campo), $campo === 'constancia_antiguedad_archivo' ? ($datos['link'] ?? null) : null);
                    }
                }

                // Evento «Documentos probatorios registrados» (ESTADO_SOLICITUD).
                $this->tramites->registrarEvento($solicitudBloqueada->id, 'DP');
            });
        } catch (\Throwable $e) {
            foreach ($rutasCreadas as $ruta) {
                $this->documentosPdm->disco()->delete($ruta);
            }

            if ($e instanceof \Illuminate\Validation\ValidationException) {
                throw $e;
            }

            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'documentos' => 'No fue posible guardar los documentos.',
                ]);
        }

        // NAVEGACION_COMPROMISO_ANFECA_20261119
        // OBS-019: sin confirmación transitoria de la etapa anterior al entrar a Compromiso.
        return redirect()->route('registro.compromiso');
    }

    /**
     * Descarga del formato oficial de refrendo por artículo 14.
     * Requiere sesión, datos autorizados (middleware) y una solicitud activa
     * propia que sea refrendo por artículo 14; en cualquier otro caso, 404.
     * Se entrega el archivo original sin transformarlo.
     */
    public function formatoArticulo14(Request $request)
    {
        $resultado = $this->verificarSolicitud($request);

        if (
            !$resultado instanceof SolicitudCertificacion
            || !$this->ofreceFormatoArticulo14($resultado)
        ) {
            abort(404);
        }

        $ruta = resource_path(self::FORMATO_ARTICULO_14);

        abort_unless(is_file($ruta), 404);

        return response()->download(
            $ruta,
            self::FORMATO_ARTICULO_14_NOMBRE,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    public function ver(Request $request, string $campo)
    {
        $solicitud = $this->activa->paraConsulta($request->user());
        abort_unless($solicitud, 404);

        if (array_key_exists($campo, self::ACADEMICOS)) {
            $registro = $solicitud->formacionAcademica;
        } elseif (array_key_exists($campo, $this->camposDocumentos($solicitud))) {
            $registro = $solicitud->documentosProbatorios;
        } else {
            abort(404);
        }

        $ruta = $registro?->{$campo};

        abort_if(
            empty($ruta) || !$this->documentosPdm->disco()->exists($ruta),
            404
        );

        $disco = $this->documentosPdm->disco();
        $mime = $disco->mimeType($ruta);
        abort_unless(in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true), 404);

        return $disco->response($ruta, $campo.'.'.pathinfo($ruta, PATHINFO_EXTENSION), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
