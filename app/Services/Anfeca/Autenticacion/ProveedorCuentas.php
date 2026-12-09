<?php

namespace App\Services\Anfeca\Autenticacion;

use App\Models\Cuenta;
use Illuminate\Auth\EloquentUserProvider;

/**
 * Proveedor de cuentas sobre public.usuario. El correo de acceso es USUA_NOMBRE (sin distinguir mayúsculas).
 * El SQL oficial no impone unicidad: ante dos cuentas con el mismo correo se rechaza el acceso.
 * Solo acceden cuentas habilitadas (ACTIVO, o el valor histórico DATOS_AUTORIZADOS) cuya persona no esté inactiva.
 */
final class ProveedorCuentas extends EloquentUserProvider
{
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $correo = $credentials['email'] ?? null;
        if (!is_string($correo) || trim($correo) === '' || array_diff_key($credentials, ['email' => true, 'password' => true])) {
            return null;
        }
        $coincidencias = $this->newModelQuery()->whereRaw('lower(usua_nombre) = lower(?)', [trim($correo)])->limit(2)->get();

        return $this->activa($coincidencias->count() === 1 ? $coincidencias->first() : null);
    }

    public function retrieveById($identifier)
    {
        return $this->activa(parent::retrieveById($identifier));
    }

    private function activa(?Cuenta $cuenta): ?Cuenta
    {
        // Solo importa que la cuenta esté habilitada; la autorización de datos personales NO interviene en el acceso.
        return $cuenta && $cuenta->cuentaHabilitada() && $cuenta->persona?->pers_activo !== false ? $cuenta : null;
    }
}
