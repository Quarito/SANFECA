<?php

namespace App\Services\Anfeca;

use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Transferencia INDIVIDUAL de antecedentes históricos hacia las tablas operativas (certificado y
 * refrendo_certificado) para un solicitante con identidad autorizada.
 *
 * Reglas:
 *  - historico_certificado es de solo lectura: nunca se modifica;
 *  - el certificado original va en «certificado» y los refrendos acumulados en «refrendo_certificado»;
 *  - idempotente por folio (un segundo intento reconoce el certificado existente y no lo duplica);
 *  - no inventa evaluaciones: solo se ejecuta si la estructura de la base en uso admite certificados sin evaluación
 *    (certificado.cert_id_evaluacion y refrendo_certificado.rece_id_evaluacion NULL). Si no, devuelve
 *    «impedimento_estructural» sin escribir nada; la decisión estructural es institucional;
 *  - no atribuye artículo 13 ni 14 a registros históricos sin evidencia (rece_art13 = false y rece_art14 = NULL
 *    significan «no acreditado», no «no aplica»);
 *  - la evidencia de procedencia se registra de forma atómica con PostgreSQL (pendiente dentro de la transacción,
 *    confirmada después del commit; ver ProcedenciaCertificados);
 *  - no depende del nombre de la base de datos ni del entorno.
 */
final class PersistenciaAntecedentes
{
    public function __construct(
        private readonly TransferenciaAntecedentes $preparacion,
        private readonly CertificadosOperativos $operativos,
        private readonly VigenciaCertificadoOperativo $vigencia,
        private readonly ProcedenciaCertificados $procedencia
    ) {
    }

    /** @return array{apta:bool,motivo:?string} */
    public function estructuraAptaParaTransferencia(): array
    {
        $nulos = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where(function ($q) {
                $q->where(fn ($w) => $w->where('table_name', 'certificado')->where('column_name', 'cert_id_evaluacion'))
                    ->orWhere(fn ($w) => $w->where('table_name', 'refrendo_certificado')->where('column_name', 'rece_id_evaluacion'));
            })
            ->pluck('is_nullable', 'column_name');

        if (($nulos['cert_id_evaluacion'] ?? 'NO') !== 'YES') {
            return [
                'apta' => false,
                'motivo' => 'certificado.cert_id_evaluacion no admite NULL, lo que difiere del modelo institucional vigente (integer NULL, corrección N-01): '
                    .'registrar un antecedente histórico exigiría una evaluación inexistente. La base debe corresponder al modelo institucional; la aplicación no modifica la estructura.',
            ];
        }

        if (($nulos['rece_id_evaluacion'] ?? 'NO') !== 'YES') {
            return ['apta' => false, 'motivo' => 'refrendo_certificado.rece_id_evaluacion no admite NULL, lo que difiere del modelo institucional vigente.'];
        }

        return ['apta' => true, 'motivo' => null];
    }

    /**
     * @return array{estado:string,motivo?:string,resultados:list<array<string,mixed>>}
     */
    public function transferirIndividual(int $usuario): array
    {
        $cuenta = Cuenta::find($usuario);

        if (!$cuenta || $cuenta->rol !== Cuenta::ROL_SOLICITANTE || !$cuenta->datosAutorizados()) {
            return ['estado' => 'no_autorizado', 'resultados' => []];
        }

        $estructura = $this->estructuraAptaParaTransferencia();

        if (!$estructura['apta']) {
            return ['estado' => 'impedimento_estructural', 'motivo' => $estructura['motivo'], 'resultados' => []];
        }

        $folios = [];

        foreach ($this->preparacion->preparar($usuario) as $registro) {
            $folios[] = (string) $registro['folio'];
        }

        $resultados = [];

        foreach ($folios as $folio) {
            $resultados[] = $this->transferirFolio($usuario, $folio);
        }

        $estado = $resultados === [] ? 'sin_antecedentes' : 'procesado';

        return ['estado' => $estado, 'resultados' => $resultados];
    }

    /**
     * AUD-06: transferencia automática INDIVIDUAL dentro del flujo de Certificación. Solo el folio que el solicitante
     * autorizado consulta (nunca masiva), con compuerta estructural, bloqueos, idempotencia y procedencia. No crea
     * solicitudes ni evaluaciones.
     *
     * @return array<string,mixed> estado: transferido|existente_no_modificado|impedimento_estructural|no_autorizado|...
     */
    public function transferirFolioDeTitular(int $usuario, string $folio): array
    {
        $folio = trim($folio);
        $cuenta = Cuenta::find($usuario);

        if (!$cuenta || $cuenta->rol !== Cuenta::ROL_SOLICITANTE || !$cuenta->datosAutorizados()) {
            return ['folio' => $folio, 'estado' => 'no_autorizado'];
        }

        $estructura = $this->estructuraAptaParaTransferencia();

        if (!$estructura['apta']) {
            return ['folio' => $folio, 'estado' => 'impedimento_estructural', 'motivo' => $estructura['motivo']];
        }

        // El folio debe pertenecer al titular (el listado se calcula desde su identidad autorizada).
        $propios = array_map(fn ($r) => (string) $r['folio'], $this->preparacion->preparar($usuario));

        if (!in_array($folio, $propios, true)) {
            return ['folio' => $folio, 'estado' => 'no_autorizado'];
        }

        return $this->transferirFolio($usuario, $folio);
    }

    /** @return array<string,mixed> */
    private function transferirFolio(int $usuario, string $folio): array
    {
        $pendiente = null;

        try {
            $resultado = DB::transaction(function () use ($usuario, $folio, &$pendiente) {
                DB::selectOne('SELECT pg_advisory_xact_lock(1062027, -13)');

                $cuenta = Cuenta::query()->where('usua_id_usuario', $usuario)->lockForUpdate()->first();

                if (!$cuenta || $cuenta->rol !== Cuenta::ROL_SOLICITANTE || !$cuenta->datosAutorizados()) {
                    return ['folio' => $folio, 'estado' => 'no_autorizado'];
                }

                $persona = DB::table('persona')
                    ->where('pers_id_persona', $cuenta->usua_id_persona)
                    ->where('pers_activo', true)
                    ->lockForUpdate()
                    ->first();

                if (!$persona) {
                    return ['folio' => $folio, 'estado' => 'no_autorizado'];
                }

                // Revalidar dentro de la transacción: los datos pudieron cambiar desde la preparación.
                $registro = collect($this->preparacion->preparar($usuario))
                    ->first(fn ($r) => (string) $r['folio'] === $folio);

                if (!$registro || (int) $registro['persona_id'] !== (int) $persona->pers_id_persona) {
                    return ['folio' => $folio, 'estado' => 'identidad_no_confirmada'];
                }

                if (!preg_match('/^[0-9]{1,7}$/D', $folio) || ltrim($folio, '0') === '') {
                    return ['folio' => $folio, 'estado' => 'folio_invalido'];
                }

                DB::statement('LOCK TABLE certificado IN SHARE ROW EXCLUSIVE MODE');

                // Folio original y folio vigente (puede haber sido corregido administrativamente).
                $relacion = $this->procedencia->resolverFolio($folio);

                if ($relacion['historico'] !== $folio) {
                    return ['folio' => $folio, 'estado' => 'procedencia_inconsistente'];
                }

                $claves = array_unique([ltrim($folio, '0'), ltrim($relacion['operativo'], '0')]);

                $existentes = DB::table('certificado')
                    ->whereIn(DB::raw("ltrim(cert_folio, '0')"), $claves)
                    ->lockForUpdate()
                    ->get();

                if ($existentes->isNotEmpty()) {
                    if ($existentes->count() !== 1) {
                        return ['folio' => $folio, 'estado' => 'conflicto_de_folios'];
                    }

                    $existente = $existentes->first();
                    $id = (int) $existente->cert_id_certificado;
                    $origen = $this->procedencia->consultar($id);

                    if (
                        !$origen
                        || $origen['persona_id'] !== (int) $registro['persona_id']
                        || $origen['folio_historico'] !== $folio
                        || $origen['folio_operativo'] !== (string) $existente->cert_folio
                    ) {
                        // Existe un certificado con ese folio cuya procedencia no se acredita: no se toca.
                        return ['folio' => $folio, 'estado' => 'existente_requiere_conciliacion', 'certificado_id' => $id];
                    }

                    $calculo = $this->vigencia->calcular($existente, $this->operativos->refrendos($id));

                    return [
                        'folio' => $folio,
                        'folio_vigente' => (string) $existente->cert_folio,
                        'certificado_id' => $id,
                        'estado' => $calculo['valido'] ? 'existente_no_modificado' : 'existente_vigencia_requiere_revision',
                    ];
                }

                if ($relacion['operativo'] !== $folio) {
                    return ['folio' => $folio, 'estado' => 'folio_corregido_no_conciliado'];
                }

                // Solo la ausencia de evidencia de artículo 13 es esperada en antecedentes históricos.
                $observaciones = array_values(array_filter(
                    $registro['observaciones'],
                    fn ($o) => !str_starts_with($o, 'ART13_NO_ACREDITADO_REFRENDO_')
                ));

                if ($observaciones !== [] || !$registro['certificacion'] || !($registro['vigencia']['valido'] ?? false)) {
                    return ['folio' => $folio, 'estado' => 'no_apto', 'observaciones' => $observaciones];
                }

                $certificadoId = (int) DB::table('certificado')->insertGetId($registro['certificacion'], 'cert_id_certificado');
                $idsRefrendo = [];

                foreach ($registro['refrendos'] as $r) {
                    $r['rece_id_certificado'] = $certificadoId;
                    // Sin evidencia histórica: «no acreditado», nunca una atribución.
                    $r['rece_art13'] = false;
                    $r['rece_art14'] = null;
                    $idsRefrendo[] = (int) DB::table('refrendo_certificado')->insertGetId($r, 'rece_id_refrendo_certificacion');
                }

                $refrendos = $this->operativos->refrendos($certificadoId);
                $certificados = $this->operativos->porFolio($folio);

                if ($certificados->count() !== 1) {
                    throw new RuntimeException('CERTIFICADO NO CONCILIADO');
                }

                $calculo = $this->vigencia->calcular($certificados->first(), $refrendos);

                if (
                    !$calculo['valido']
                    || $refrendos->count() !== count($registro['refrendos'])
                    || $calculo['proximo_anio'] !== $registro['vigencia']['proximo_anio']
                    || $calculo['refrendo_correspondiente'] !== $registro['vigencia']['refrendo_correspondiente']
                ) {
                    throw new RuntimeException('VIGENCIA OPERATIVA INCORRECTA');
                }

                $historicos = DB::table('historico_certificado')
                    ->where('hice_folio_certificado', $folio)
                    ->orderBy('hice_id_historico_certificado')
                    ->get(['hice_id_historico_certificado', 'hice_anio_certificacion', 'hice_numero_certificacion', 'hice_tipo'])
                    ->map(fn ($h) => (array) $h)
                    ->all();

                $filas = DB::table('refrendo_certificado')
                    ->where('rece_id_certificado', $certificadoId)
                    ->orderBy('rece_numero_refrendo')
                    ->get(['rece_id_refrendo_certificacion', 'rece_numero_refrendo', 'rece_anio_refrendo'])
                    ->map(fn ($f) => (array) $f)
                    ->all();

                // Evidencia de procedencia (sin CURP/RFC): pendiente dentro de la transacción.
                $this->procedencia->registrarPendiente([
                    'folio' => $folio,
                    'persona_id' => (int) $persona->pers_id_persona,
                    'certificado' => [
                        'cert_id_certificado' => $certificadoId,
                        'cert_anio' => (string) $registro['certificacion']['cert_anio'],
                    ],
                    'historicos' => $historicos,
                    'refrendos' => $filas,
                ]);

                $pendiente = $certificadoId;

                return [
                    'folio' => $folio,
                    'estado' => 'transferido',
                    'certificado_id' => $certificadoId,
                    'refrendos' => $refrendos->count(),
                    'origen' => 'historico',
                ];
            });
        } catch (Throwable $e) {
            if ($pendiente !== null) {
                $this->procedencia->descartarPendiente($pendiente);
            }

            return ['folio' => $folio, 'estado' => 'error_revertido', 'motivo' => class_basename($e)];
        }

        if ($pendiente !== null && !$this->procedencia->confirmar($pendiente)) {
            // PostgreSQL ya confirmó; la evidencia quedó pendiente. Se resolverá con conciliarPendientes().
            $resultado['estado'] = 'transferido_pendiente_de_confirmacion';
        }

        return $resultado;
    }
}
