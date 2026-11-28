<?php

namespace App\Services\Catalogos;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Valida la selección del posgrado por su clave, nivel y área. */
class TituloUltimoGrado
{
    public function __construct(private readonly CatalogoPosgrados $catalogo)
    {
    }

    public function reglas(): array
    {
        return [
            'nivel_ultimo_grado' => ['required', Rule::in(CatalogoPosgrados::NIVELES)],
            'titulo_ultimo_grado_otro' => ['prohibited'],
            'titulo_ultimo_grado_manual' => ['prohibited'],
            'modo_titulo_ultimo_grado' => ['nullable', Rule::in(['catalogo'])],
            'clave_posgrado_catalogo' => ['required', 'string', 'regex:'.CatalogoLicenciaturas::PATRON_CLAVE],
        ];
    }

    public function mensajes(): array
    {
        return [
            'clave_posgrado_catalogo.required' => 'Seleccione un posgrado registrado. Si no aparece, consulte a Coordinación.',
            'clave_posgrado_catalogo.regex' => 'El título seleccionado no es válido.',
            'titulo_ultimo_grado_manual.prohibited' => 'Seleccione un posgrado existente. Si falta su título, consulte a Coordinación.',
        ];
    }

    public function validar(array $datos): void
    {
        $estudio = $this->catalogo->validar($datos['clave_posgrado_catalogo'], $datos['nivel_ultimo_grado'], $datos['titulo_ultimo_grado']);
        if ($estudio === null) {
            throw ValidationException::withMessages([
                'clave_posgrado_catalogo' => 'El título debe estar activo y corresponder al nivel y área seleccionados.',
            ]);
        }
    }

    public static function presentar(mixed $f): string
    {
        $v = fn ($k) => is_array($f) ? ($f[$k] ?? null) : ($f?->{$k} ?? null);
        if (filled($v('titulo_ultimo_grado_especifico'))) {
            return (string) $v('titulo_ultimo_grado_especifico');
        }
        if ($v('titulo_ultimo_grado') === 'Otro' && filled($v('titulo_ultimo_grado_otro'))) {
            return (string) $v('titulo_ultimo_grado_otro');
        }

        return (string) ($v('titulo_ultimo_grado') ?: '—');
    }
}
