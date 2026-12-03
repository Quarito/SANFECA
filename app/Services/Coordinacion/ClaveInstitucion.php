<?php

namespace App\Services\Coordinacion;

use App\Services\Anfeca\Instituciones;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Traduce la CLAVE de una institución (número de afiliación, texto con ceros iniciales) a su identificador, con el mismo
 * criterio que el módulo de solicitantes: exactamente una coincidencia en INSTITUCION (Instituciones::porAfiliacion).
 * Lo reutilizan la corrección de Formación académica y el registro/administración de coordinadores (OBS-106-007/017);
 * no duplica catálogos ni consultas.
 */
final class ClaveInstitucion
{
    public function __construct(private readonly Instituciones $instituciones)
    {
    }

    public function idPorClave(mixed $clave, string $campo = 'numero_afiliacion'): int
    {
        if (!is_string($clave) || trim($clave) === '' || mb_strlen(trim($clave)) > 7) {
            throw ValidationException::withMessages([$campo => 'Capture el número de afiliación de la institución (máximo 7 caracteres, tal como aparece, con ceros iniciales).']);
        }
        $ids = $this->instituciones->porAfiliacion(trim($clave));
        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([$campo => 'No se encontró una institución con ese número de afiliación. Verifique la clave capturada.']);
        }
        if ($ids->count() > 1) {
            throw ValidationException::withMessages([$campo => 'El número de afiliación coincide con más de una institución. No se aplicó el cambio; solicite revisar el catálogo.']);
        }

        return (int) $ids->first();
    }

    /** Si la petición trae la clave, la sustituye por el identificador en $destino (el resto de la validación no cambia). */
    public function fusionar(Request $request, string $destino = 'institucion', ?string $bolsa = null): void
    {
        $clave = $request->input('numero_afiliacion');
        if ($clave === null || $clave === '') {
            return;
        }
        try {
            $id = $this->idPorClave($clave);
        } catch (ValidationException $e) {
            throw $bolsa ? $e->errorBag($bolsa) : $e;
        }
        $request->merge([$destino => $id]);
    }
}
