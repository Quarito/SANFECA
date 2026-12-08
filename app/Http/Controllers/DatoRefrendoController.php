<?php

namespace App\Http\Controllers;

use App\Services\Anfeca\ConsultaRefrendo;
use App\Services\Anfeca\HistoricoCertificados;
use App\Services\Anfeca\SolicitudActiva;
use App\Services\Anfeca\Tramites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Datos de refrendo sobre SOLICITUD (SOLI_ART14, SOLI_ART13, SOLI_ID_ARTICULO → ARTICULO_SUBINDICE) y el evento
 * «Datos de refrendo registrados». El número de refrendo correspondiente se calcula del histórico del certificado.
 */
class DatoRefrendoController extends Controller
{
    public function __construct(
        private readonly SolicitudActiva $activa,
        private readonly Tramites $tramites,
        private readonly ConsultaRefrendo $refrendo,
        private readonly HistoricoCertificados $historico,
    ) {
    }

    private function solicitudRefrendo(Request $request)
    {
        $solicitud = $this->activa->borrador($request->user());

        return $solicitud && $solicitud->tipo_tramite === 'refrendo' ? $solicitud : null;
    }

    /**
     * Recupera antecedentes vigentes sin modificar
     * el certificado ni su registro historico.
     */
    private function certificadoOperativo(
        int $usuario,
        $solicitud
    ): \Illuminate\Support\Fluent {

        $resultado = $this->refrendo->resolverParaTramite(
            $usuario,
            (string) $solicitud->certificacion,
            (string) $solicitud->numero_certificado
        );

        $certificado = $resultado['certificado'];

        if (
            $resultado['estado'] !== 'verificado'
            || !$certificado
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'numero_certificado' =>
                    'Los antecedentes del certificado requieren revisión.'
            ]);
        }

        $vigencia = $this->refrendo
            ->verificarVigenciaRefrendo($certificado);

        if (
            !($vigencia['valido'] ?? true)
            || !($vigencia['elegible'] ?? false)
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'numero_certificado' =>
                    'El certificado no corresponde al periodo vigente de refrendo.'
            ]);
        }

        if (
            (string) $certificado->numero_certificado
            !== (string) $solicitud->numero_certificado
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'numero_certificado' =>
                    'El folio del certificado fue actualizado. Solicite la revisión de su trámite.'
            ]);
        }

        return $certificado;
    }

    /**
     * Consulta de solo lectura de una solicitud de refrendo ya enviada. No altera solicitudes, no exige evaluación y
     * distingue el número solicitado (calculado al enviar) del número otorgado (solo si existe registro en
     * refrendo_certificado vinculado a la evaluación de esa solicitud).
     */
    private function consulta($enviada)
    {
        $numeros = DB::table('refrendo_certificado as r')
            ->join('evaluacion as e', 'e.eval_id_evaluacion', '=', 'r.rece_id_evaluacion')
            ->where('e.eval_id_solicitud', $enviada->id)
            ->pluck('r.rece_numero_refrendo');

        $numeroAsignado = $numeros->count() === 1 ? (int) $numeros->first() : null;
        $numero = $numeroAsignado;
        $origenNumero = $numeroAsignado !== null ? 'asignado' : 'requiere_revision';

        // NUMERO_REFRENDO_SOLICITADO_V1: sin registro otorgado, se muestra el número solicitado solo si
        // el histórico y los antecedentes operativos coinciden.
        // AUD-05: sin registro «otorgado» ligado a una evaluación real, el número NO es un dato congelado al envío: es un
        // CÁLCULO a partir de los antecedentes (origen «solicitado_calculado») o «requiere_revision» si no se puede
        // acreditar. AUD-04: una sola fuente según la bandera (apagada = histórico; encendida = histórico y operativo
        // deben concordar).
        if ($numeros->isEmpty()) {

            $usuario = (int) $enviada->user_id;
            $certificacion = (string) $enviada->certificacion;
            $folio = (string) $enviada->numero_certificado;

            $historico = $this->refrendo->validarCertificadoAnterior($usuario, $certificacion, $folio);

            if ($historico) {
                $numeroHistorico = (int) $this->refrendo->obtenerDatosRefrendo($historico)['refrendo_actual'];

                if (!$this->refrendo->operativoActivo()) {
                    $numero = $numeroHistorico > 0 ? $numeroHistorico : null;
                    $origenNumero = $numero !== null ? 'solicitado_calculado' : 'requiere_revision';
                } else {
                    $resolucion = $this->refrendo->resolverParaTramite($usuario, $certificacion, $folio);

                    if ($resolucion['estado'] === 'verificado' && $resolucion['certificado']) {
                        $numeroOperativo = (int) $this->refrendo->obtenerDatosRefrendo($resolucion['certificado'])['refrendo_actual'];

                        if ($numeroHistorico > 0 && $numeroHistorico === $numeroOperativo) {
                            $numero = $numeroOperativo;
                            $origenNumero = 'solicitado_calculado';
                        }
                    } elseif ($resolucion['estado'] === 'pendiente_transferencia' && $numeroHistorico > 0) {
                        // Aún no transferido (la transferencia es automática y posterior a la autorización): solo existe el histórico.
                        $numero = $numeroHistorico;
                        $origenNumero = 'solicitado_calculado';
                    }
                }
            }
        }

        $incisos = \App\Services\Anfeca\Catalogo::incisosDisponibles();
        // Conservar la opción autorizada aunque el catálogo haya cambiado después.
        if ($enviada->inciso && !in_array($enviada->inciso, $incisos, true)) {
            $incisos[] = $enviada->inciso;
        }

        $datos = $enviada->refrendoRegistrado
            ? ['aplica_articulo_14' => $enviada->articulo14, 'inciso_articulo_14' => $enviada->articulo14 ? $enviada->inciso : null]
            : [];

        return view('registro.refrendo', [
            'incisos' => $incisos,
            'solicitud' => $enviada,
            'datosRefrendo' => $datos,
            'datosAutomaticos' => [
                'refrendo_actual' => $numero ?? 'Requiere revisión',
                'numero_refrendo_asignado' => $numeroAsignado,
                'origen_numero_refrendo' => $origenNumero,
            ],
            'consulta' => true,
        ]);
    }

    public function create(Request $request)
    {
        $solicitud = $this->solicitudRefrendo($request);
        if (!$solicitud) {
            // REFRENDO_SOLO_CONSULTA_V1: el envío bloquea la edición, no la consulta.
            $enviada = $this->tramites->ultimaEnviada((int) $request->user()->usua_id_persona);
            if ($enviada && $enviada->tipo_tramite === 'refrendo') {
                return $this->consulta($enviada);
            }

            return redirect()->route('registro.certificacion')
                ->with('error', 'No existe un refrendo activo. Primero debe guardar su selección de certificación.');
        }
        // DATOS_REFRENDO_OPERATIVOS_V1
        if (config(
            'anfeca_8088.consulta_operativa_refrendo',
            false
        )) {

            $certificado = $this->certificadoOperativo(
                (int) $request->user()->id,
                $solicitud
            );

        } else {

        $certificado = $this->historico->certificado((string) $solicitud->numero_certificado, $solicitud->certificacion);

        }

        return view('registro.refrendo', [
            'incisos' => \App\Services\Anfeca\Catalogo::incisosDisponibles(),
            'solicitud' => $solicitud,
            'datosRefrendo' => $solicitud->datosRefrendo,
            'datosAutomaticos' => $this->refrendo->obtenerDatosRefrendo($certificado),
        ]);
    }

    public function store(Request $request)
    {
        $solicitud = $this->solicitudRefrendo($request);
        if (!$solicitud) {
            $enviada = $this->tramites->ultimaEnviada((int) $request->user()->usua_id_persona);
            if ($enviada && $enviada->tipo_tramite === 'refrendo') {
                // Solicitud enviada: solo lectura; no se modifica nada y se continúa la navegación.
                return redirect()->route('registro.formacion');
            }

            return redirect()->route('registro.certificacion')->with('error', 'No existe una solicitud de refrendo activa.');
        }

        // OBS-023: solo incisos aprobados presentes en ARTICULO_SUBINDICE (misma lista que la pantalla).
        $datos = $request->validate([
            'aplica_articulo_14' => ['required', 'boolean'],
            'inciso_articulo_14' => ['nullable', 'required_if:aplica_articulo_14,1', \Illuminate\Validation\Rule::in(\App\Services\Anfeca\Catalogo::incisosDisponibles())],
        ], [
            'inciso_articulo_14.required_if' => 'Seleccione el inciso del artículo 13 o 14.',
            'inciso_articulo_14.in' => 'El inciso seleccionado no está disponible en el catálogo de artículos.',
        ]);
        $aplica = (int) $datos['aplica_articulo_14'] === 1;

        $operativo = config(
            'anfeca_8088.consulta_operativa_refrendo',
            false
        );

        $usuario = (int) $request->user()->id;
        $persona = (int) $request->user()->usua_id_persona;

        DB::transaction(function () use (
            $solicitud,
            $aplica,
            $datos,
            $operativo,
            $usuario,
            $persona
        ) {

            if ($operativo) {

                // Mismo bloqueo utilizado por las
                // correcciones administrativas.
                DB::selectOne(
                    'SELECT pg_advisory_xact_lock(1062027, -13)'
                );

                $titular = DB::table('persona')
                    ->where('pers_id_persona', $persona)
                    ->where('pers_activo', true)
                    ->lockForUpdate()
                    ->first();

                abort_unless($titular, 403);
            }

            $actual = $this->tramites->bloquear($solicitud->id);
            app(\App\Services\Anfeca\EtapasSolicitud::class)->exigirSinInconsistencias((int) $solicitud->id);
            abort_unless($actual && $actual->estado === 'borrador', 409, 'La solicitud ya no admite modificaciones.');
            if ($operativo) {

                abort_unless(
                    $actual->tipo_tramite === 'refrendo',
                    409
                );

                $this->certificadoOperativo(
                    $usuario,
                    $actual
                );
            }

            $this->tramites->guardarRefrendo($solicitud->id, $aplica, $aplica ? $datos['inciso_articulo_14'] : null);
        });

        // Todos los refrendos, incluido artículo 14, continúan a Formación académica.
        // OBS-019: sin confirmación transitoria; el indicador verde de la barra lateral refleja la etapa concluida.
        return redirect()->route('registro.formacion');
    }
}
