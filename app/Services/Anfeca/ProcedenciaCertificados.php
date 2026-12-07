<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Evidencia de procedencia de los certificados operativos que provienen de historico_certificado.
 *
 * La evidencia vive en el almacenamiento privado auxiliar provisional (AlmacenPrivado). Para no dejar PostgreSQL y la
 * evidencia en estados contradictorios, el registro se escribe en dos tiempos:
 *   1. «pendiente» dentro de la transacción de PostgreSQL (si la escritura falla, la transacción se revierte);
 *   2. «confirmado» después del commit.
 * Un registro «pendiente» NO acredita procedencia: el certificado afectado queda como «requiere conciliación» hasta
 * que conciliarPendientes() lo confirme (existe en PostgreSQL y coincide) o lo descarte (no existe).
 * La evidencia queda vinculada a la base de datos en uso (campo «base»): una evidencia de otra base no se acepta.
 */
final class ProcedenciaCertificados
{
    public const ARCHIVO = 'procedencia/antecedentes.json';
    public const DIRECTORIO_AUDITORIA = 'auditoria-certificados';

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    private function base(): string
    {
        return (string) DB::selectOne('SELECT current_database() AS base')->base;
    }

    /** @return array<string,mixed>|null contenido válido para la base en uso, o null */
    private function contenido(): ?array
    {
        $datos = $this->almacen->leer(self::ARCHIVO);

        if ($datos === null || ($datos['base'] ?? null) !== $this->base()) {
            return null;
        }

        return $datos;
    }

    /** Registros que acreditan procedencia (los «pendiente» no cuentan). */
    private function confirmados(array $contenido): array
    {
        return array_values(array_filter(
            $contenido['antecedentes'] ?? [],
            fn ($r) => ($r['estado'] ?? 'confirmado') === 'confirmado'
        ));
    }

    public function consultar(int $certificadoId): ?array
    {
        $contenido = $this->contenido();

        if ($contenido === null) {
            return null;
        }

        $candidatos = collect($this->confirmados($contenido))
            ->filter(fn ($r) => (int) ($r['certificado']['cert_id_certificado'] ?? 0) === $certificadoId)
            ->values();

        if ($candidatos->count() !== 1) {
            return null;
        }

        $registro = $candidatos->first();

        if (($registro['origen'] ?? null) !== 'historico_certificado') {
            return null;
        }

        $certificado = DB::table('certificado')->where('cert_id_certificado', $certificadoId)->first();

        if (!$certificado || $certificado->cert_id_evaluacion !== null) {
            return null;
        }

        $folioOriginal = (string) $registro['folio'];
        $folioActual = (string) $certificado->cert_folio;

        if (!$this->folioAcreditado($certificadoId, $folioOriginal, $folioActual)) {
            return null;
        }

        $historicos = $registro['historicos'] ?? [];

        if ($historicos === []) {
            return null;
        }

        foreach ($historicos as $h) {
            $actual = DB::table('historico_certificado')
                ->where('hice_id_historico_certificado', $h['hice_id_historico_certificado'])
                ->where('hice_folio_certificado', $registro['folio'])
                ->first();

            if (!$actual) {
                return null;
            }

            foreach (['hice_anio_certificacion', 'hice_numero_certificacion', 'hice_tipo'] as $campo) {
                if (($actual->{$campo} ?? null) !== ($h[$campo] ?? null)) {
                    return null;
                }
            }
        }

        $refrendos = [];

        foreach ($registro['refrendos'] as $r) {
            $id = (int) $r['rece_id_refrendo_certificacion'];

            $actual = DB::table('refrendo_certificado')
                ->where('rece_id_refrendo_certificacion', $id)
                ->where('rece_id_certificado', $certificadoId)
                ->first();

            if (
                !$actual
                || $actual->rece_id_evaluacion !== null
                || (int) $actual->rece_numero_refrendo !== (int) $r['rece_numero_refrendo']
            ) {
                return null;
            }

            $refrendos[$id] = [
                'numero' => (int) $r['rece_numero_refrendo'],
                'anio_original' => (int) $r['rece_anio_refrendo'],
                'anio_operativo' => (int) $actual->rece_anio_refrendo,
                'origen' => 'historico',
                // El histórico no acredita artículo 13 ni 14: no se atribuye ninguno.
                'articulos' => 'Sin información histórica',
            ];
        }

        return [
            'certificado_id' => $certificadoId,
            'folio' => $folioActual,
            'folio_historico' => $folioOriginal,
            'folio_operativo' => $folioActual,
            'persona_id' => (int) $registro['persona_id'],
            'origen' => 'historico',
            'anio_original' => (int) $registro['certificado']['cert_anio'],
            'anio_operativo' => (int) $certificado->cert_anio,
            'refrendos' => $refrendos,
        ];
    }

    /** El folio operativo actual se explica con la cadena de correcciones confirmadas a partir del folio original. */
    private function folioAcreditado(int $id, string $original, string $actual): bool
    {
        $eventos = [];

        foreach ($this->almacen->listar(self::DIRECTORIO_AUDITORIA, $id.'-*.confirmado.json') as $ruta) {
            $datos = $this->almacen->leer($ruta);

            if ($datos === null || (int) ($datos['certificado_id'] ?? 0) !== $id) {
                return false;
            }

            foreach ($datos['cambios'] ?? [] as $c) {
                if (
                    ($c['tabla'] ?? '') === 'certificado'
                    && ($c['campo'] ?? '') === 'cert_folio'
                    && (int) ($c['id'] ?? 0) === $id
                ) {
                    $eventos[] = [
                        'fecha' => (string) ($datos['fecha'] ?? ''),
                        'antes' => (string) $c['antes'],
                        'despues' => (string) $c['despues'],
                    ];
                }
            }
        }

        usort($eventos, fn ($a, $b) => strcmp($a['fecha'], $b['fecha']));

        $folio = $original;

        foreach ($eventos as $e) {
            if ($e['antes'] !== $folio) {
                return false;
            }

            $folio = $e['despues'];
        }

        return $folio === $actual;
    }

    public function resolverFolio(string $folio): array
    {
        $resultado = ['historico' => $folio, 'operativo' => $folio];

        if ($folio === '') {
            return $resultado;
        }

        $contenido = $this->contenido();

        if ($contenido === null) {
            return $resultado;
        }

        $coincidencias = [];

        foreach ($contenido['antecedentes'] ?? [] as $r) {
            $id = (int) ($r['certificado']['cert_id_certificado'] ?? 0);
            $c = DB::table('certificado')->where('cert_id_certificado', $id)->first();

            if (!$c) {
                continue;
            }

            if ((string) $r['folio'] !== $folio && (string) $c->cert_folio !== $folio) {
                continue;
            }

            $origen = $this->consultar($id);

            if (!$origen) {
                // Incluye registros «pendiente»: sin confirmación no hay procedencia acreditada.
                abort(409, 'El certificado requiere revisión.');
            }

            $coincidencias[] = [
                'historico' => $origen['folio_historico'],
                'operativo' => $origen['folio_operativo'],
            ];
        }

        if (count($coincidencias) > 1) {
            abort(409, 'El folio requiere revisión.');
        }

        return $coincidencias[0] ?? $resultado;
    }

    /**
     * Registra la evidencia como «pendiente». Debe llamarse DENTRO de la transacción de PostgreSQL que inserta el
     * certificado: si esto falla, la transacción se revierte. Idempotente por id de certificado.
     */
    public function registrarPendiente(array $registro): void
    {
        $id = (int) ($registro['certificado']['cert_id_certificado'] ?? 0);

        if ($id < 1 || !preg_match('/^[0-9]{1,7}$/D', (string) ($registro['folio'] ?? ''))) {
            throw new RuntimeException('EVIDENCIA DE PROCEDENCIA INVALIDA');
        }

        $this->almacen->bloqueado(self::ARCHIVO, function () use ($registro, $id) {
            $contenido = $this->almacen->leer(self::ARCHIVO) ?? [];
            $base = $this->base();

            if (($contenido['base'] ?? $base) !== $base) {
                throw new RuntimeException('EVIDENCIA DE OTRA BASE DE DATOS');
            }

            $contenido['base'] = $base;
            $lista = $contenido['antecedentes'] ?? [];

            foreach ($lista as $existente) {
                if ((int) ($existente['certificado']['cert_id_certificado'] ?? 0) === $id) {
                    throw new RuntimeException('EVIDENCIA DUPLICADA');
                }
            }

            $registro['estado'] = 'pendiente';
            $registro['origen'] = 'historico_certificado';
            $registro['registrado_en'] = now()->toIso8601String();
            $lista[] = $registro;
            $contenido['antecedentes'] = $lista;

            $this->almacen->escribir(self::ARCHIVO, $contenido);
        });
    }

    /** Confirma la evidencia tras el commit de PostgreSQL. Devuelve false si no pudo confirmarse (queda pendiente). */
    public function confirmar(int $certificadoId): bool
    {
        try {
            return (bool) $this->almacen->bloqueado(self::ARCHIVO, function () use ($certificadoId) {
                $contenido = $this->almacen->leer(self::ARCHIVO);

                if ($contenido === null || ($contenido['base'] ?? null) !== $this->base()) {
                    return false;
                }

                $cambiado = false;

                foreach ($contenido['antecedentes'] as &$r) {
                    if ((int) ($r['certificado']['cert_id_certificado'] ?? 0) === $certificadoId) {
                        if (($r['estado'] ?? 'confirmado') !== 'confirmado') {
                            $r['estado'] = 'confirmado';
                            $r['confirmado_en'] = now()->toIso8601String();
                            $cambiado = true;
                        }
                    }
                }
                unset($r);

                if ($cambiado) {
                    $this->almacen->escribir(self::ARCHIVO, $contenido);
                }

                return true;
            });
        } catch (\Throwable) {
            return false;
        }
    }

    /** Retira un registro «pendiente» cuya transacción se revirtió. Nunca retira registros confirmados. */
    public function descartarPendiente(int $certificadoId): void
    {
        try {
            $this->almacen->bloqueado(self::ARCHIVO, function () use ($certificadoId) {
                $contenido = $this->almacen->leer(self::ARCHIVO);

                if ($contenido === null) {
                    return;
                }

                $contenido['antecedentes'] = array_values(array_filter(
                    $contenido['antecedentes'] ?? [],
                    fn ($r) => !(
                        (int) ($r['certificado']['cert_id_certificado'] ?? 0) === $certificadoId
                        && ($r['estado'] ?? 'confirmado') === 'pendiente'
                    )
                ));

                $this->almacen->escribir(self::ARCHIVO, $contenido);
            });
        } catch (\Throwable) {
            // Un pendiente huérfano no acredita nada; conciliarPendientes() lo retirará.
        }
    }

    /**
     * Recuperación tras una interrupción: confirma los «pendiente» cuyo certificado existe en PostgreSQL y coincide
     * con la evidencia, y descarta los que no existen. Idempotente.
     *
     * @return array{confirmados:int,descartados:int,sin_resolver:int}
     */
    public function conciliarPendientes(): array
    {
        $resumen = ['confirmados' => 0, 'descartados' => 0, 'sin_resolver' => 0];
        $contenido = $this->contenido();

        foreach ($contenido['antecedentes'] ?? [] as $r) {
            if (($r['estado'] ?? 'confirmado') !== 'pendiente') {
                continue;
            }

            $id = (int) ($r['certificado']['cert_id_certificado'] ?? 0);
            $c = DB::table('certificado')->where('cert_id_certificado', $id)->first();

            if (!$c) {
                $this->descartarPendiente($id);
                $resumen['descartados']++;
            } elseif (
                $c->cert_id_evaluacion === null
                && (string) $c->cert_folio === (string) $r['folio']
                && $this->confirmar($id)
            ) {
                $resumen['confirmados']++;
            } else {
                $resumen['sin_resolver']++;
            }
        }

        return $resumen;
    }
}
