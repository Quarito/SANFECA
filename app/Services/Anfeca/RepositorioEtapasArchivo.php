<?php

namespace App\Services\Anfeca;

/** Implementación vigente (excepción arquitectónica controlada ADR-001): un JSON privado por solicitud con AlmacenPrivado. */
final class RepositorioEtapasArchivo implements RepositorioEtapas
{
    public const DIRECTORIO = 'etapas';

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    public function ruta(int $solicitud): string
    {
        return self::DIRECTORIO.'/s'.$solicitud.'.json';
    }

    public function leer(int $solicitud): ?array
    {
        return $this->almacen->leer($this->ruta($solicitud));
    }

    public function escribir(int $solicitud, array $documento): void
    {
        $this->almacen->escribir($this->ruta($solicitud), $documento);
    }

    public function bloqueado(int $solicitud, callable $accion): mixed
    {
        return $this->almacen->bloqueado($this->ruta($solicitud), $accion);
    }

    public function solicitudes(): array
    {
        $ids = [];
        foreach ($this->almacen->listar(self::DIRECTORIO, 's*.json') as $ruta) {
            if (preg_match('#/s([0-9]+)\.json$#', $ruta, $m)) {
                $ids[] = (int) $m[1];
            }
        }
        sort($ids);

        return $ids;
    }

    public function descripcion(): string
    {
        return 'archivo JSON privado: '.$this->almacen->ruta(self::DIRECTORIO);
    }
}
