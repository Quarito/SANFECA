<?php

namespace App\Services\Catalogos;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Aplica las equivalencias de certificación a una licenciatura existente. */
class TituloOrigen
{
    public function __construct(private readonly CatalogoLicenciaturas $catalogo)
    {
    }

    public function usaCatalogo(object $solicitud, ?object $formacion): bool
    {
        return $solicitud->tipo_tramite !== 'refrendo' || blank($formacion?->nivel_origen);
    }

    public function reglas(object $solicitud, ?object $formacion): array
    {
        return [
            'titulo_origen' => ['prohibited'],
            'titulo_origen_otro' => ['prohibited'],
            'titulo_origen_manual' => ['prohibited'],
            'modo_titulo_origen' => ['nullable', Rule::in(['catalogo'])],
            'clave_licenciatura_catalogo' => $this->usaCatalogo($solicitud, $formacion)
                ? ['required', 'string', 'regex:'.CatalogoLicenciaturas::PATRON_CLAVE]
                : ['prohibited'],
        ];
    }

    public function mensajes(): array
    {
        return [
            'clave_licenciatura_catalogo.required' => 'Seleccione su licenciatura de los estudios profesionales registrados. Si no aparece, consulte a Coordinación.',
            'clave_licenciatura_catalogo.regex' => 'El título de licenciatura seleccionado no es válido.',
            'titulo_origen_manual.prohibited' => 'Seleccione una licenciatura existente. Si falta su título, consulte a Coordinación.',
        ];
    }

    public function validar(array $datos, object $solicitud, ?object $formacion): void
    {
        if (!$this->usaCatalogo($solicitud, $formacion)) {
            return;
        }

        $estudio = $this->catalogo->porClave($datos['clave_licenciatura_catalogo'] ?? null);
        if ($estudio === null) {
            throw ValidationException::withMessages([
                'clave_licenciatura_catalogo' => 'La licenciatura seleccionada no está disponible. Seleccione un estudio activo o consulte a Coordinación.',
            ]);
        }

        $admitidas = (array) config('anfeca_equivalencias.areas.'.$solicitud->area_certificacion, []);
        $categoria = $estudio['area'] ?? (count($admitidas) === 1 ? $admitidas[0] : null);
        if ($categoria === null || !in_array($categoria, $admitidas, true)) {
            throw ValidationException::withMessages([
                'clave_licenciatura_catalogo' => 'El área del estudio seleccionado no permite confirmar esta certificación. Revise su selección o consulte a Coordinación.',
            ]);
        }
    }

    public static function presentar(mixed $f): string
    {
        $v = fn ($k) => is_array($f) ? ($f[$k] ?? null) : ($f?->{$k} ?? null);
        if (filled($v('titulo_origen_especifico'))) {
            return (string) $v('titulo_origen_especifico');
        }
        if ($v('titulo_origen') === 'Otro' && filled($v('titulo_origen_otro'))) {
            return (string) $v('titulo_origen_otro');
        }

        return (string) ($v('titulo_origen') ?: '—');
    }
}
