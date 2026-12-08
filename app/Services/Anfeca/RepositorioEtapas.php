<?php

namespace App\Services\Anfeca;

/**
 * Persistencia de la evidencia de ETAPAS (RF, FA, DP, CA) por solicitud. Interfaz de sustitución (DT-001): hoy la implementa
 * RepositorioEtapasArchivo (JSON privado); si la institución autoriza una estructura relacional, bastará otra implementación
 * (p. ej. PostgreSQL) sin tocar la lógica de EtapasSolicitud (testigo de commit, idempotencia, recuperación, lectura histórica).
 *
 * Contrato: lecturas y escrituras ATÓMICAS por solicitud; `bloqueado` serializa lectura-modificación-escritura de una solicitud;
 * un registro corrupto LANZA RuntimeException (nunca se interpreta ni se sobrescribe en silencio).
 */
interface RepositorioEtapas
{
    /** @return array|null documento de la solicitud, o null si no existe @throws \RuntimeException si está corrupto o ilegible */
    public function leer(int $solicitud): ?array;

    public function escribir(int $solicitud, array $documento): void;

    /** Ejecuta $accion con exclusión mutua por solicitud. */
    public function bloqueado(int $solicitud, callable $accion): mixed;

    /** @return list<int> identificadores de solicitud con evidencia almacenada */
    public function solicitudes(): array;

    /** Descripción legible de la ubicación (para diagnóstico; nunca datos personales). */
    public function descripcion(): string;
}
