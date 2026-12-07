<?php

namespace App\Services\Anfeca;

/**
 * Persistencia sustituible de incidencias y confirmaciones de antecedentes.
 *
 * La implementación vigente es PROVISIONAL (RepositorioIncidenciasArchivo, almacenamiento privado). Cuando la institución
 * autorice una estructura definitiva en PostgreSQL bastará con otra implementación de esta interfaz; ningún controlador
 * conoce el medio de almacenamiento.
 */
interface RepositorioIncidencias
{
    /** @return array<string,mixed>|null */
    public function obtener(string $id): ?array;

    /** @return list<array<string,mixed>> todas las incidencias, más antiguas primero */
    public function todas(): array;

    /** Guarda de forma atómica; lanza excepción si no pudo persistir (nunca se informa «registrada» sin persistir). */
    public function guardar(array $incidencia): void;

    /** Serializa una operación de lectura-modificación-escritura por clave (p. ej. «usuario-12», «incidencia-<id>»). */
    public function bloqueado(string $clave, callable $accion): mixed;

    /** Confirmación «Sí» vigente de un antecedente (usuario + folio canónico), o null. */
    public function confirmacion(int $usuario, string $folio): ?array;

    public function guardarConfirmacion(int $usuario, string $folio, array $confirmacion): void;

    /** @return list<string> folios canónicos con confirmación guardada para el usuario */
    public function foliosConfirmados(int $usuario): array;
}
