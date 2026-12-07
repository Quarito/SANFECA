<?php

namespace App\Services\Anfeca;

use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

/**
 * Reglas de antecedentes y refrendo sobre HISTORICO_CERTIFICADO y SOLICITUD:
 *  - El refrendo lo inicia explícitamente la persona capturando el número de su certificado.
 *  - El certificado debe pertenecer a la persona autorizada. Si el histórico carece de CURP, se contrasta el nombre completo.
 *  - Una persona puede tener varios certificados: cada uno se valida por su propio folio.
 *  - Periodicidad: el siguiente refrendo procede a partir de (último año registrado + 3).
 *  - No se admite un segundo refrendo del mismo certificado mientras otro esté en curso o ya enviado en el periodo.
 */
final class ConsultaRefrendo
{
    public function __construct(private readonly HistoricoCertificados $historico)
    {
    }

    private function identidad(int $usuario): ?object
    {
        $cuenta = Cuenta::find($usuario);
        if (!$cuenta || !$cuenta->datosAutorizados()) {
            return null;
        }
        return DB::table('persona')->where('pers_id_persona', $cuenta->usua_id_persona)
            ->first(['pers_curp', 'pers_nombre', 'pers_apellido_paterno', 'pers_apellido_materno']);
    }

    /** Certificado propio y válido para refrendo, o null (respuesta genérica: no revela datos de terceros). */
    public function validarCertificadoAnterior(int $usuario, string $certificacion, string $numero): ?Fluent
    {
        $numero = trim($numero);
        if (!preg_match('/^[0-9]{1,7}$/', $numero)) {
            return null;
        }
        $persona = $this->identidad($usuario);
        $certificado = $persona ? $this->historico->certificado($numero, $certificacion) : null;
        if (!$certificado || !$this->historico->identidadCoincide($certificado, $persona)) {
            return null;
        }

        return trim((string) $certificado->primera_vez) === '' ? null : $certificado;
    }

    /**
     * Certificado operativo acreditado.
     *
     * Los años y folios vigentes proceden de PostgreSQL.
     * El histórico se conserva como fuente de identidad
     * y antecedentes originales.
     *
     * No genera registros ni modifica solicitudes.
     */
    public function validarCertificadoVigente(
        int $usuario,
        string $certificacion,
        string $numero
    ): ?Fluent {
        $datos = app(
            ConsultaAntecedentesVigentes::class
        )->consultar(
            $usuario,
            $certificacion,
            $numero
        );

        if (!$datos) {
            return null;
        }

        return new Fluent([
            'id' => $datos['certificado_id'],
            'certificado_operativo_id' =>
                $datos['certificado_id'],
            'numero_certificado' =>
                $datos['folio_vigente'],
            'folio_historico' =>
                $datos['folio_original'],
            'certificacion' =>
                $datos['certificacion'],
            'area_certificacion' =>
                $datos['area_certificacion'],
            'primera_vez' =>
                $datos['primera_vez'],
            'refrendos_operativos' =>
                $datos['refrendos'],
            'vigencia_operativa' =>
                $datos['vigencia'],
            'origen' => 'operativo'
        ]);
    }

    /**
     * Resuelve antecedentes para un tramite de refrendo.
     *
     * Prioridad: informacion operativa acreditada.
     * El historico no sustituye correcciones existentes.
     * No realiza escrituras ni crea solicitudes.
     */
    public function resolverParaTramite(
        int $usuario,
        string $certificacion,
        string $folio
    ): array {

        $folio = trim($folio);

        $resultado = [
            'estado' => 'no_verificado',
            'certificado' => null,
            'origen' => null
        ];

        if (
            !preg_match('/^[0-9]{1,7}$/D', $folio)
            || ltrim($folio, '0') === ''
        ) {
            return $resultado;
        }

        $cuenta = Cuenta::find($usuario);

        if (
            !$cuenta
            || $cuenta->rol !== Cuenta::ROL_SOLICITANTE
            || !$cuenta->datosAutorizados()
        ) {
            return $resultado;
        }

        $vigente = $this->validarCertificadoVigente(
            $usuario,
            $certificacion,
            $folio
        );

        if ($vigente) {

            return [
                'estado' => 'verificado',
                'certificado' => $vigente,
                'origen' => 'operativo'
            ];
        }

        $historico = $this->validarCertificadoAnterior(
            $usuario,
            $certificacion,
            $folio
        );

        if (!$historico) {
            return $resultado;
        }

        $procedencia = app(
            ProcedenciaCertificados::class
        );

        $relacion = $procedencia->resolverFolio($folio);

        $claves = array_unique([
            ltrim($folio, '0'),
            ltrim($relacion['operativo'], '0')
        ]);

        $existeOperativo = DB::table('certificado')
            ->whereIn(
                DB::raw("ltrim(cert_folio, '0')"),
                $claves
            )->exists();

        // No regresar al historico si existe un
        // certificado operativo que requiere conciliacion.

        if (
            $existeOperativo
            || $relacion['operativo'] !== $folio
        ) {
            return [
                'estado' => 'requiere_conciliacion',
                'certificado' => null,
                'origen' => null
            ];
        }

        // AUD-03: la conciliación se acota a la TITULARIDAD relevante. Solo se examinan los certificados operativos que
        // la evidencia atribuye a esta misma persona; un certificado sin evidencia (dueño desconocido) o de otra persona
        // no bloquea un folio ajeno. Si la relación propia es incompleta no se infiere identidad: se detiene solo esta
        // operación y se deja diagnóstico (sin datos personales) para Coordinación.
        foreach ($procedencia->certificadosDe((int) $cuenta->usua_id_persona) as $id) {

            if (!$procedencia->consultar($id)) {

                \Illuminate\Support\Facades\Log::notice('ANFECA: antecedente propio sin procedencia acreditada', [
                    'certificado' => $id,
                    'usuario' => $usuario,
                ]);

                return [
                    'estado' => 'requiere_conciliacion',
                    'certificado' => null,
                    'origen' => null
                ];
            }
        }

        // Antecedente valido pendiente de transferencia.
        // No constituye autorizacion de un nuevo refrendo.

        return [
            'estado' => 'pendiente_transferencia',
            'certificado' => $historico,
            'origen' => 'historico'
        ];
    }

    /** ¿Está activa la consulta operativa de refrendo? (bandera apagada por omisión) */
    public function operativoActivo(): bool
    {
        return (bool) config('anfeca_8088.consulta_operativa_refrendo', false);
    }

    /**
     * FUENTE ÚNICA de antecedentes (AUD-04) para consulta visual, guardado, datos de refrendo, solicitud activa y envío.
     *
     *  · Bandera APAGADA: únicamente el histórico (comportamiento existente); estados «verificado» (origen histórico) o
     *    «no_verificado». Nunca se mezclan datos operativos.
     *  · Bandera ENCENDIDA: resolverParaTramite() (operativo acreditado; histórico solo como «pendiente_transferencia»).
     *
     * Matriz: consulta y guardado usan SIEMPRE la misma resolución; no existe un estado híbrido que muestre una versión
     * y guarde otra.
     *
     * @return array{estado:string,certificado:?Fluent,origen:?string}
     */
    public function fuenteAntecedente(int $usuario, string $certificacion, string $folio): array
    {
        if ($this->operativoActivo()) {
            try {
                $resolucion = $this->resolverParaTramite($usuario, $certificacion, $folio);

                // El operativo tiene prioridad; si el antecedente aún no se transfirió (la transferencia es automática y
                // posterior a la autorización) se sigue atendiendo con su histórico, sin bloquear al solicitante.
                if ($resolucion['estado'] === 'pendiente_transferencia' && $resolucion['certificado']) {
                    return ['estado' => 'verificado', 'certificado' => $resolucion['certificado'], 'origen' => 'historico'];
                }

                return $resolucion;
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                // Relación ambigua o evidencia pendiente (409 de ProcedenciaCertificados): se detiene SOLO esta operación,
                // sin inferir identidad ni exponer datos de terceros.
                if ($e->getStatusCode() !== 409) {
                    throw $e;
                }

                return ['estado' => 'requiere_conciliacion', 'certificado' => null, 'origen' => null];
            }
        }

        $historico = $this->validarCertificadoAnterior($usuario, $certificacion, trim($folio));

        return $historico
            ? ['estado' => 'verificado', 'certificado' => $historico, 'origen' => 'historico']
            : ['estado' => 'no_verificado', 'certificado' => null, 'origen' => null];
    }

    /** Antecedentes de la persona en la certificación (pantalla de selección). */
    public function consultar(int $usuario, ?string $certificacion): array
    {
        $resultado = ['estado' => 'sin_seleccion', 'total' => 0, 'verificados' => 0, 'posibles_coincidencias' => 0, 'historial' => []];
        if (!$certificacion) {
            return $resultado;
        }
        $persona = $this->identidad($usuario);
        $certificados = $persona ? $this->historico->dePersona($persona, $certificacion) : [];
        $historial = array_map(fn (Fluent $c) => [
            'certificacion' => $c->certificacion,
            'primera_vez' => trim((string) $c->primera_vez),
            'refrendos' => $this->refrendos($c),
        ], $certificados);

        return [
            'estado' => $certificados ? 'verificado' : 'sin_vinculacion',
            'total' => count($certificados),
            'verificados' => count($certificados),
            'posibles_coincidencias' => 0,
            'historial' => $historial,
        ];
    }

    /** @return list<array{numero:int, anio:string}> */
    public function refrendos(Fluent $certificado): array
    {
        if ($certificado->origen === 'operativo') {
            return $certificado->refrendos_operativos ?? [];
        }

        $lista = [];
        for ($i = 1; $i <= (int) config('anfeca_8088.refrendos_maximos', 7); $i++) {
            $anio = trim((string) $certificado->{'refrendo_'.$i});
            if ($anio !== '') {
                $lista[] = ['numero' => $i, 'anio' => $anio];
            }
        }

        return $lista;
    }

    /** Número del refrendo que corresponde (último registrado + 1). */
    public function refrendoCorrespondiente(SolicitudVista|Fluent $solicitud): ?int
    {
        $certificado = null;
        if ($solicitud->numero_certificado) {
            $certificado = $this->operativoActivo() && ($solicitud->user_id ?? null)
                ? $this->fuenteAntecedente((int) $solicitud->user_id, (string) $solicitud->certificacion, (string) $solicitud->numero_certificado)['certificado']
                : $this->historico->certificado((string) $solicitud->numero_certificado, $solicitud->certificacion);
        }
        if (!$certificado) {
            return null;
        }
        $numeros = array_column($this->refrendos($certificado), 'numero');

        return ($numeros ? max($numeros) : 0) + 1;
    }

    public function obtenerDatosRefrendo(Fluent $certificado): array
    {
        $numeros = array_column($this->refrendos($certificado), 'numero');

        return ['refrendo_actual' => ($numeros ? max($numeros) : 0) + 1, 'numero_refrendo_asignado' => null];
    }

    /** Vigencia por año (el histórico solo guarda años). */
    public function verificarVigenciaRefrendo(Fluent $certificado): array
    {
        if ($certificado->origen === 'operativo') {
            return $certificado->vigencia_operativa;
        }

        $ultimoAnio = preg_match('/^[0-9]{4}$/', trim((string) $certificado->primera_vez)) ? (int) $certificado->primera_vez : null;
        $ultimoRefrendo = 0;
        foreach ($this->refrendos($certificado) as ['numero' => $n, 'anio' => $anio]) {
            if (!preg_match('/^[0-9]{4}$/', $anio)) {
                return ['elegible' => false, 'motivo' => 'fecha_historica_invalida'];
            }
            $ultimoAnio = max($ultimoAnio ?? 0, (int) $anio);
            $ultimoRefrendo = max($ultimoRefrendo, $n);
        }
        if ($ultimoAnio === null) {
            return ['elegible' => false, 'motivo' => 'sin_fecha_historica'];
        }
        $proximo = $ultimoAnio + (int) config('anfeca_8088.periodicidad_refrendo', 3);
        $elegible = (int) now(Tramites::ZONA)->year >= $proximo;

        return ['elegible' => $elegible, 'ultimo_anio' => $ultimoAnio, 'proximo_anio' => $proximo,
            'refrendo_correspondiente' => $ultimoRefrendo + 1, 'motivo' => $elegible ? 'vigencia_cumplida' : 'certificado_vigente'];
    }

    /**
     * ¿Ya existe otro refrendo de este certificado en el periodo vigente (en borrador o enviado) distinto de
     * $excepto? El periodo inicia en el año del último evento histórico.
     */
    public function refrendoDuplicado(Fluent $certificado, ?int $excepto = null): bool
    {
        $vigencia = $this->verificarVigenciaRefrendo($certificado);
        $desde = ($vigencia['ultimo_anio'] ?? 0).'-12-31';

        return DB::table('solicitud as s')
            ->join('convocatoria as c', 'c.conv_id_convocatoria', '=', 's.soli_id_convocatoria')
            ->leftJoin('tipo_convocatoria as tc', 'tc.tico_id_tipo_convocatoria', '=', 'c.conv_id_tipo_convocatoria')
            ->whereRaw(Catalogo::certificacionConvocatoriaSql().' = ?', [$certificado->certificacion])
            ->where('s.soli_numero_certificado', $certificado->numero_certificado)
            ->where('s.soli_fecha_registro_solicitud', '>', $desde)
            ->when($excepto, fn ($q) => $q->where('s.soli_id_solicitud', '<>', $excepto))
            ->exists();
    }

    /**
     * Primera vez: procede salvo que la persona ya tenga un certificado de la misma certificación Y la misma área
     * (en ese caso debe tramitar el refrendo de ese certificado). Otra área = otro certificado distinto.
     */
    public function primeraVezPermitida(int $usuario, string $certificacion, string $area): bool
    {
        $persona = $this->identidad($usuario);
        if (!$persona) {
            return false;
        }
        foreach ($this->historico->dePersona($persona, $certificacion) as $c) {
            if (Catalogo::mismaArea((string) $c->area_certificacion, $area)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Huella de los antecedentes consultados: vincula la confirmación del solicitante con la identidad y con los
     * datos efectivamente mostrados (folio, área, primera vez y refrendos). Cambia si el antecedente cambia.
     */
    public function huellaAntecedentes(int $usuario, Fluent $certificado): string
    {
        $datos = [
            'usuario' => $usuario,
            'certificacion' => $certificado->certificacion,
            'folio' => (string) $certificado->numero_certificado,
            'area' => $certificado->area_certificacion,
            'primera_vez' => (string) $certificado->primera_vez,
            'refrendos' => $this->refrendos($certificado),
        ];

        return hash_hmac('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
