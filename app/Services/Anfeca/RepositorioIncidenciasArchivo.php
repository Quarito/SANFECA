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
            try {
                $dato = $this->almacen->leer($ruta);
            } catch (\RuntimeException $e) {
                // Un archivo corrupto no derriba la bandeja ni se oculta: se registra para su revisión.
                \Illuminate\Support\Facades\Log::warning('ANFECA: incidencia ilegible en el almacén privado', ['archivo' => basename($ruta)]);
                continue;
            }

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

    private function rutaConfirmacion(int $usuario, string $folio): string
    {
        if (!preg_match('/^[0-9]{1,7}$/D', $folio)) {
            throw new \InvalidArgumentException('FOLIO CANONICO INVALIDO');
        }

        return self::CONFIRMACIONES.'/usuario-'.$usuario.'-folio-'.$folio.'.json';
    }

    public function confirmacion(int $usuario, string $folio): ?array
    {
        return $this->almacen->leer($this->rutaConfirmacion($usuario, $folio));
    }

    public function guardarConfirmacion(int $usuario, string $folio, array $confirmacion): void
    {
        $this->almacen->escribir($this->rutaConfirmacion($usuario, $folio), $confirmacion);
    }

    public function foliosConfirmados(int $usuario): array
    {
        $folios = [];

        foreach ($this->almacen->listar(self::CONFIRMACIONES, 'usuario-'.$usuario.'-folio-*.json') as $ruta) {
            if (preg_match('/-folio-([0-9]{1,7})\.json$/', $ruta, $m)) {
                $folios[] = $m[1];
            }
        }

        return $folios;
    }
}
