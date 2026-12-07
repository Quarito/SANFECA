<?php

namespace App\Services\Anfeca;

use Throwable;

/**
 * Transferencia AUTOMÁTICA, individual y TRANSPARENTE de antecedentes históricos hacia las tablas operativas
 * (certificado y refrendo_certificado) una vez autorizado con éxito el trámite de refrendo (autorización de la
 * formación académica de una solicitud de refrendo).
 *
 * Garantías:
 *  - independiente de la consulta operativa y de la confirmación (banderas propias): `transferencia_automatica_antecedentes`;
 *  - transacción PROPIA (PersistenciaAntecedentes): un fallo no invalida la autorización ya confirmada, no lanza
 *    excepciones al solicitante y no altera pantallas, avisos ni validaciones;
 *  - solo el folio del titular autorizado (nunca masiva); idempotente y con bloqueos; no sobrescribe correcciones
 *    operativas; no modifica historico_certificado ni la estructura; sin evaluaciones ficticias;
 *  - si la estructura real de PostgreSQL no admite la transferencia, se OMITE de forma segura y queda trazada;
 *  - los pendientes técnicos se registran en el almacén privado auxiliar (sin datos personales) y pueden reintentarse con
 *    seguridad (reintentarPendientes / anfeca:reintentar-transferencias).
 */
final class TransferenciaTransparente
{
    private const DIRECTORIO = 'transferencias-pendientes';

    public function __construct(
        private readonly PersistenciaAntecedentes $persistencia,
        private readonly AlmacenPrivado $almacen
    ) {
    }

    public static function activa(): bool
    {
        return (bool) config('anfeca_8088.transferencia_automatica_antecedentes', false);
    }

    private function ruta(int $usuario, string $folio): string
    {
        return self::DIRECTORIO.'/u'.$usuario.'-f'.ltrim($folio, '0').'.json';
    }

    /**
     * Punto de enganche posterior a la autorización. NUNCA lanza: cualquier problema se registra como pendiente.
     *
     * @return string estado resumido (para pruebas y trazabilidad interna)
     */
    public function despuesDeAutorizacion(int $usuario, ?string $folio): string
    {
        if (!self::activa() || $folio === null || !preg_match('/^[0-9]{1,7}$/D', trim($folio)) || ltrim($folio, '0') === '') {
            return 'no_aplica';
        }

        return $this->intentar($usuario, trim($folio));
    }

    private function intentar(int $usuario, string $folio): string
    {
        try {
            $r = $this->persistencia->transferirFolioDeTitular($usuario, $folio);
            $estado = (string) ($r['estado'] ?? 'desconocido');
        } catch (Throwable $e) {
            report($e);
            $estado = 'error_inesperado';
        }

        $resuelto = in_array($estado, ['transferido', 'existente_no_modificado'], true);

        try {
            if ($resuelto) {
                $this->marcarResuelto($usuario, $folio, $estado);
            } elseif ($estado === 'no_autorizado') {
                // No es un pendiente técnico: la identidad/folio no corresponden a un titular autorizado.
                return $estado;
            } else {
                $this->registrarPendiente($usuario, $folio, $estado);
            }
        } catch (Throwable $e) {
            report($e);   // la traza no puede afectar al solicitante
        }

        return $estado;
    }

    private function registrarPendiente(int $usuario, string $folio, string $motivo): void
    {
        $ruta = $this->ruta($usuario, $folio);

        $this->almacen->bloqueado($ruta, function () use ($ruta, $usuario, $folio, $motivo) {
            $actual = $this->almacen->leer($ruta) ?? [];
            $estructura = $motivo === 'impedimento_estructural';

            $this->almacen->escribir($ruta, [
                'usuario_id' => $usuario,
                'folio' => ltrim($folio, '0'),
                'estado' => $estructura ? 'omitida_estructura' : 'pendiente',
                'ultimo_motivo' => $motivo,
                'intentos' => (int) ($actual['intentos'] ?? 0) + 1,
                'creada_en' => $actual['creada_en'] ?? now()->toIso8601String(),
                'ultimo_intento_en' => now()->toIso8601String(),
            ]);
        });
    }

    private function marcarResuelto(int $usuario, string $folio, string $estado): void
    {
        $ruta = $this->ruta($usuario, $folio);

        if (!$this->almacen->existe($ruta)) {
            return;
        }

        $this->almacen->bloqueado($ruta, function () use ($ruta, $estado) {
            $actual = $this->almacen->leer($ruta);

            if ($actual && ($actual['estado'] ?? '') !== 'resuelta') {
                $actual['estado'] = 'resuelta';
                $actual['resultado'] = $estado;
                $actual['resuelta_en'] = now()->toIso8601String();
                $this->almacen->escribir($ruta, $actual);
            }
        });
    }

    /**
     * Reintento seguro (idempotente) de los pendientes técnicos. Las «omitidas por estructura» solo se reintentan si la
     * estructura ya lo admite. No modifica nada que no sea transferible.
     *
     * @return array{reintentadas:int,resueltas:int,siguen_pendientes:int}
     */
    public function reintentarPendientes(bool $aplicar = true): array
    {
        $r = ['reintentadas' => 0, 'resueltas' => 0, 'siguen_pendientes' => 0];

        if (!self::activa()) {
            return $r;
        }

        foreach ($this->almacen->listar(self::DIRECTORIO, '*.json') as $ruta) {
            try {
                $p = $this->almacen->leer($ruta);
            } catch (Throwable) {
                continue;   // archivo ilegible: no se interpreta ni se modifica
            }

            if (!$p || ($p['estado'] ?? '') === 'resuelta') {
                continue;
            }

            if (($p['estado'] ?? '') === 'omitida_estructura' && !$this->persistencia->estructuraAptaParaTransferencia()['apta']) {
                $r['siguen_pendientes']++;
                continue;
            }

            $r['reintentadas']++;

            if (!$aplicar) {
                continue;
            }

            $estado = $this->intentar((int) $p['usuario_id'], (string) $p['folio']);
            in_array($estado, ['transferido', 'existente_no_modificado'], true) ? $r['resueltas']++ : $r['siguen_pendientes']++;
        }

        return $r;
    }
}
