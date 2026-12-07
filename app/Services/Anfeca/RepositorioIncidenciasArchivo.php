<?php

namespace App\Services\Anfeca;

/** Implementación provisional sobre AlmacenPrivado: un archivo JSON por incidencia y uno por confirmación. */
final class RepositorioIncidenciasArchivo implements RepositorioIncidencias
{
    private const DIRECTORIO = 'incidencias';
    private const CONFIRMACIONES = 'confirmaciones';

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    private function ruta(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new \InvalidArgumentException('IDENTIFICADOR DE INCIDENCIA INVALIDO');
        }

        return self::DIRECTORIO.'/'.$id.'.json';
    }

    public function obtener(string $id): ?array
    {
        return preg_match('/^[a-f0-9]{32}$/D', $id) ? $this->almacen->leer($this->ruta($id)) : null;
    }

    public function todas(): array
    {
        $lista = [];

        foreach ($this->almacen->listar(self::DIRECTORIO, '*.json') as $ruta) {
            $dato = $this->almacen->leer($ruta);

            if (is_array($dato) && isset($dato['id'])) {
                $lista[] = $dato;
            }
        }

        usort($lista, fn ($a, $b) => strcmp((string) $a['creada_en'], (string) $b['creada_en']) ?: strcmp($a['id'], $b['id']));

        return $lista;
    }

    public function guardar(array $incidencia): void
    {
        $this->almacen->escribir($this->ruta((string) $incidencia['id']), $incidencia);
    }

    public function bloqueado(string $clave, callable $accion): mixed
    {
        if (!preg_match('/^[a-z0-9-]{1,60}$/D', $clave)) {
            throw new \InvalidArgumentException('CLAVE DE BLOQUEO INVALIDA');
        }

        return $this->almacen->bloqueado('bloqueos/'.$clave, $accion);
    }

    public function confirmacion(int $usuario): ?array
    {
        return $this->almacen->leer(self::CONFIRMACIONES.'/usuario-'.$usuario.'.json');
    }

    public function guardarConfirmacion(int $usuario, array $confirmacion): void
    {
        $this->almacen->escribir(self::CONFIRMACIONES.'/usuario-'.$usuario.'.json', $confirmacion);
    }
}
