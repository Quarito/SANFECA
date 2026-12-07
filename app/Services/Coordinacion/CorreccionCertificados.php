<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\ProcedenciaCertificados;
use App\Services\Anfeca\TransferenciaAntecedentes;
use App\Services\Anfeca\VigenciaCertificadoOperativo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CorreccionCertificados
{
    public function __construct(
        private readonly AlcanceZona $alcance,
        private readonly ProcedenciaCertificados $procedencia,
        private readonly AlmacenPrivado $almacen,
        private readonly TransferenciaAntecedentes $antecedentes,
        private readonly VigenciaCertificadoOperativo $vigencia
    ) {}

    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages([
            'correccion' => $mensaje
        ]);
    }

    public function version(array $registro): string
    {
        $datos = [
            $registro['certificado_id'],
            $registro['folio_operativo'],
            $registro['anio_operativo']
        ];

        foreach ($registro['refrendos'] as $id => $r) {
            $datos[] = [
                $id,
                $r['numero'],
                $r['anio_operativo']
            ];
        }

        return hash(
            'sha256',
            json_encode($datos, JSON_THROW_ON_ERROR)
        );
    }

    public function corregir(
        Cuenta $usuario,
        int $certificadoId,
        string $folioNuevo,
        int $anio,
        array $aniosRefrendo,
        string $motivo,
        string $version
    ): array {

        abort_unless(
            $this->alcance->esNacional($usuario),
            403
        );

        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException(
                'Se requiere una transacción independiente.'
            );
        }

        $folioNuevo = trim($folioNuevo);

        if (
            !preg_match('/^[0-9]{1,7}$/D', $folioNuevo)
            || ltrim($folioNuevo, '0') === ''
        ) {
            $this->rechazar('Capture un folio válido.');
        }

        $motivo = trim($motivo);

        if (
            mb_strlen($motivo) < 5
            || mb_strlen($motivo) > 300
        ) {
            $this->rechazar(
                'Capture un motivo de 5 a 300 caracteres.'
            );
        }

        $directorio = ProcedenciaCertificados::DIRECTORIO_AUDITORIA;

        $archivo = null;
        $cambiosPrevistos = [];

        try {

        $resultado = DB::transaction(function () use (
            $usuario,
            $certificadoId,
            $folioNuevo,
            $anio,
            $aniosRefrendo,
            $motivo,
            $version,
            $directorio,
            &$archivo,
            &$cambiosPrevistos
        ) {

            DB::statement(
                "SET LOCAL lock_timeout = '10s'"
            );

            DB::selectOne(
                'SELECT pg_advisory_xact_lock(1062027, -13)'
            );

            $actualUsuario = Cuenta::find($usuario->id);

            abort_unless(
                $actualUsuario
                && $this->alcance->esNacional($actualUsuario),
                403
            );

            $origen = $this->procedencia->consultar(
                $certificadoId
            );

            if (!$origen) {
                $this->rechazar(
                    'No se ha acreditado la procedencia.'
                );
            }

            $persona = DB::table('persona')
                ->where(
                    'pers_id_persona',
                    $origen['persona_id']
                )
                ->where('pers_activo', true)
                ->lockForUpdate()
                ->first();

            if (!$persona) {
                $this->rechazar(
                    'El titular no se encuentra activo.'
                );
            }

            DB::statement(
                'LOCK TABLE certificado
                 IN SHARE ROW EXCLUSIVE MODE'
            );

            $certificado = DB::table('certificado')
                ->where(
                    'cert_id_certificado',
                    $certificadoId
                )
                ->lockForUpdate()
                ->first();

            if (!$certificado) {
                $this->rechazar(
                    'El certificado no existe.'
                );
            }

            $refrendos = DB::table('refrendo_certificado')
                ->where(
                    'rece_id_certificado',
                    $certificadoId
                )
                ->orderBy('rece_numero_refrendo')
                ->lockForUpdate()
                ->get();

            $origen = $this->procedencia->consultar(
                $certificadoId
            );

            if (
                !$origen
                || !hash_equals(
                    $this->version($origen),
                    $version
                )
            ) {
                $this->rechazar(
                    'Los datos cambiaron. Consulte nuevamente.'
                );
            }

            $usuarios = DB::table('usuario as u')
                ->join(
                    'rol as r',
                    'r.rol_id_rol',
                    '=',
                    'u.usua_id_rol'
                )
                ->where('r.rol_nombre', 'solicitante')
                ->pluck('u.usua_id_usuario');

            $titulares = [];

            foreach ($usuarios as $id) {

                foreach (
                    $this->antecedentes->preparar((int) $id)
                    as $a
                ) {

                    if (
                        (string) $a['folio']
                        === (string) $origen['folio_historico']
                    ) {
                        $titulares[] = (int) $a['persona_id'];
                    }
                }
            }

            $titulares = array_values(
                array_unique($titulares)
            );

            if ($titulares !== [$origen['persona_id']]) {
                $this->rechazar(
                    'Existe un conflicto de titularidad.'
                );
            }

            $duplicados = DB::table('certificado')
                ->whereRaw(
                    "ltrim(cert_folio, '0') = ?",
                    [ltrim($certificado->cert_folio, '0')]
                )->count();

            if ($duplicados !== 1) {
                $this->rechazar(
                    'El folio requiere conciliación.'
                );
            }

            if (
                $refrendos->count()
                !== count($origen['refrendos'])
            ) {
                $this->rechazar(
                    'Existen refrendos que requieren revisión.'
                );
            }

            $idsEsperados = array_keys(
                $origen['refrendos']
            );

            $idsRecibidos = array_keys($aniosRefrendo);

            sort($idsEsperados);
            sort($idsRecibidos);

            if ($idsEsperados !== $idsRecibidos) {
                $this->rechazar(
                    'La relación de refrendos es incorrecta.'
                );
            }

            if ($folioNuevo !== $origen['folio_operativo']) {

                $clave = ltrim($folioNuevo, '0');

                $ocupado = DB::table('certificado')
                    ->where(
                        'cert_id_certificado',
                        '<>',
                        $certificadoId
                    )
                    ->whereRaw(
                        "ltrim(cert_folio, '0') = ?",
                        [$clave]
                    )
                    ->exists();

                $historicoOcupado =
                    DB::table('historico_certificado')
                    ->whereRaw(
                        "ltrim(hice_folio_certificado, '0') = ?",
                        [$clave]
                    )
                    ->where(
                        'hice_folio_certificado',
                        '<>',
                        $origen['folio_historico']
                    )
                    ->exists();

                $solicitudAjena = DB::table('solicitud')
                    ->whereRaw(
                        "ltrim(soli_numero_certificado::text, '0') = ?",
                        [$clave]
                    )
                    ->where(
                        'soli_id_persona',
                        '<>',
                        $origen['persona_id']
                    )
                    ->exists();

                if ($ocupado || $historicoOcupado || $solicitudAjena) {
                    $this->rechazar(
                        'El folio está asociado a otro registro.'
                    );
                }
            }

            $certificadoNuevo = clone $certificado;
            $certificadoNuevo->cert_folio = $folioNuevo;
            $certificadoNuevo->cert_anio = (string) $anio;

            $refrendosNuevos = $refrendos->map(
                function ($r) use ($aniosRefrendo) {

                    $nuevo = clone $r;

                    $nuevo->rece_anio_refrendo = (int)
                        $aniosRefrendo[
                            $r->rece_id_refrendo_certificacion
                        ];

                    return $nuevo;
                }
            );

            $vigenciaAntes = $this->vigencia->calcular(
                $certificado,
                $refrendos
            );

            $vigenciaDespues = $this->vigencia->calcular(
                $certificadoNuevo,
                $refrendosNuevos
            );

            if (!$vigenciaDespues['valido']) {
                $this->rechazar(
                    'Los años deben respetar el orden cronológico.'
                );
            }

            $cambios = [];

            if ($folioNuevo !== $origen['folio_operativo']) {

                $cambios[] = [
                    'tabla' => 'certificado',
                    'id' => $certificadoId,
                    'campo' => 'cert_folio',
                    'antes' => $origen['folio_operativo'],
                    'despues' => $folioNuevo
                ];
            }

            if ((int) $certificado->cert_anio !== $anio) {
                $cambios[] = [
                    'tabla' => 'certificado',
                    'id' => $certificadoId,
                    'campo' => 'cert_anio',
                    'antes' => (int) $certificado->cert_anio,
                    'despues' => $anio
                ];
            }

            foreach ($refrendosNuevos as $i => $nuevo) {

                $anterior = $refrendos[$i];

                if (
                    (int) $anterior->rece_anio_refrendo
                    !== (int) $nuevo->rece_anio_refrendo
                ) {
                    $cambios[] = [
                        'tabla' => 'refrendo_certificado',
                        'id' => $nuevo->rece_id_refrendo_certificacion,
                        'campo' => 'rece_anio_refrendo',
                        'antes' => (int) $anterior->rece_anio_refrendo,
                        'despues' => (int) $nuevo->rece_anio_refrendo
                    ];
                }
            }

            if ($cambios === []) {
                $this->rechazar(
                    'No existen cambios para guardar.'
                );
            }

            $solicitudes = DB::table('solicitud')
                ->where(
                    'soli_id_persona',
                    $origen['persona_id']
                )
                ->whereIn(
                    'soli_numero_certificado',
                    array_unique([
                        $origen['folio_historico'],
                        $origen['folio_operativo'],
                        $folioNuevo
                    ])
                )
                ->pluck('soli_id_solicitud')
                ->all();

            if ($this->almacen->listar($directorio, $certificadoId.'-*.pendiente') !== []) {
                $this->rechazar(
                    'Existe una operación pendiente de conciliación.'
                );
            }

            $archivo = $directorio.'/'
                .$certificadoId.'-'
                .bin2hex(random_bytes(16))
                .'.pendiente';

            $evidencia = [
                'fecha' => now('America/Mexico_City')
                    ->format('Y-m-d\TH:i:s.uP'),
                'usuario_id' => $usuario->id,
                'certificado_id' => $certificadoId,
                'folio' => $folioNuevo,
                'folio_historico' => $origen['folio_historico'],
                'folio_anterior' => $origen['folio_operativo'],
                'persona_id' => $origen['persona_id'],
                'motivo' => $motivo,
                'cambios' => $cambios,
                'vigencia_antes' => $vigenciaAntes,
                'vigencia_despues' => $vigenciaDespues,
                // Solicitudes vinculadas al antecedente: se SEÑALAN para revisión; nunca se cancelan ni modifican.
                'solicitudes_para_revision' => $solicitudes
            ];

            // Escritura atómica y protegida (evidencia «pendiente» antes de modificar PostgreSQL).
            $this->almacen->escribir($archivo, $evidencia);
            $cambiosPrevistos = $cambios;

            foreach ($cambios as $cambio) {

                $pk = $cambio['tabla'] === 'certificado'
                    ? 'cert_id_certificado'
                    : 'rece_id_refrendo_certificacion';

                $filas = DB::table($cambio['tabla'])
                    ->where($pk, $cambio['id'])
                    ->where(
                        $cambio['campo'],
                        $cambio['antes']
                    )
                    ->update([
                        $cambio['campo'] =>
                            $cambio['despues']
                    ]);

                if ($filas !== 1) {
                    throw new RuntimeException(
                        'Actualización inconsistente.'
                    );
                }
            }

            return $evidencia;
        });

        } catch (\Throwable $e) {
            // La transacción se revirtió. Si la evidencia pendiente quedó escrita y PostgreSQL conserva los valores
            // anteriores, se retira para no bloquear correcciones futuras; si hay duda, se conserva para conciliar.
            if ($archivo !== null && $this->estadoCambios($cambiosPrevistos) === 'ninguno') {
                try {
                    // No se borra: la evidencia se conserva como «descartada» (trazabilidad).
                    $this->almacen->renombrar($archivo, substr($archivo, 0, -10).'.descartada.json');
                } catch (\Throwable) {
                }
            }

            throw $e;
        }

        // Si falla esta confirmación, conservar la evidencia pendiente y bloquear posteriores correcciones
        // (conciliarPendientes() la resuelve de forma idempotente).
        try {
            $this->almacen->renombrar($archivo, substr($archivo, 0, -10).'.confirmado.json');
        } catch (\Throwable) {
            throw new RuntimeException('Cambio aplicado; auditoría requiere conciliación.');
        }

        return $resultado;
    }

    /** @return 'todos'|'ninguno'|'parcial' según los valores actuales frente a los cambios previstos */
    private function estadoCambios(array $cambios): string
    {
        if ($cambios === []) {
            return 'ninguno';
        }

        $aplicados = 0;

        foreach ($cambios as $c) {
            $pk = $c['tabla'] === 'certificado' ? 'cert_id_certificado' : 'rece_id_refrendo_certificacion';
            $valor = DB::table($c['tabla'])->where($pk, $c['id'])->value($c['campo']);

            if ((string) $valor === (string) $c['despues']) {
                $aplicados++;
            } elseif ((string) $valor !== (string) $c['antes']) {
                return 'parcial';
            }
        }

        return $aplicados === count($cambios) ? 'todos' : ($aplicados === 0 ? 'ninguno' : 'parcial');
    }

    /**
     * Recuperación tras una interrupción: confirma la evidencia pendiente cuyos cambios ya están aplicados, retira la
     * que no se aplicó y deja señalada la que quedó en estado dudoso. Idempotente.
     *
     * @return array{confirmadas:int,retiradas:int,sin_resolver:int}
     */
    public function conciliarPendientes(bool $aplicar = true): array
    {
        $r = ['confirmadas' => 0, 'retiradas' => 0, 'sin_resolver' => 0];

        foreach ($this->almacen->listar(ProcedenciaCertificados::DIRECTORIO_AUDITORIA, '*.pendiente') as $ruta) {
            $datos = $this->almacen->leer($ruta);
            $estado = $datos === null ? 'parcial' : $this->estadoCambios($datos['cambios'] ?? []);

            if ($estado === 'todos') {
                if ($aplicar) {
                    $this->almacen->renombrar($ruta, substr($ruta, 0, -10).'.confirmado.json');
                }
                $r['confirmadas']++;
            } elseif ($estado === 'ninguno') {
                if ($aplicar) {
                    $this->almacen->renombrar($ruta, substr($ruta, 0, -10).'.descartada.json');
                }
                $r['retiradas']++;
            } else {
                $r['sin_resolver']++;
            }
        }

        return $r;
    }
}
