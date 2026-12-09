<?php

namespace App\Services\Anfeca\Autenticacion;

use App\Models\Cuenta;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resolución del IDENTIFICADOR de acceso (una sola pantalla de autenticación; Fase 17.2).
 *
 *  · Solicitantes: correo electrónico COMPLETO (coincidencia exacta con USUA_NOMBRE).
 *  · Perfiles administrativos (coordinador, superusuario): identificador LOCAL del correo (sin dominio); se conserva el ingreso con el correo completo.
 *    La parte local se compara solo contra cuentas administrativas: el formato del identificador NO decide el rol y nunca alcanza a un solicitante por su parte local.
 *
 * Reglas de coincidencia (sin distinguir mayúsculas):
 *   1. USUA_NOMBRE exacto (cualquier rol).
 *   2. Entrada SIN «@»: cuentas administrativas cuya parte local (antes de «@») sea igual a la entrada.
 *   3. Entrada CON «@» sin coincidencia exacta: cuentas administrativas almacenadas como identificador local (sin «@») igual a la parte local de la entrada.
 * La ambigüedad (varias cuentas) NO se resuelve arbitrariamente: ProveedorCuentas solo elige si exactamente UNA cuenta habilitada verifica la contraseña.
 * El SQL institucional no impone unicidad sobre USUA_NOMBRE ni sobre PERSONA: la unicidad es una política de la aplicación (CuentasAdmin) y aquí se defiende al leer.
 */
final class ResolucionIdentificador
{
    public const PATRON_LOCAL = '/^[A-Za-z0-9][A-Za-z0-9._%+\-]{0,63}$/';

    public static function normalizar(string $identificador): string
    {
        return mb_strtolower(trim($identificador));
    }

    public static function esFormatoValido(string $identificador): bool
    {
        $i = trim($identificador);

        return mb_strlen($i) <= 150 && (filter_var($i, FILTER_VALIDATE_EMAIL) !== false || preg_match(self::PATRON_LOCAL, $i) === 1);
    }

    private static function parteLocal(string $v): string
    {
        return explode('@', $v, 2)[0];
    }

    /** ¿Coincide el USUA_NOMBRE almacenado con el identificador tecleado? (misma lógica que la consulta). */
    public static function coincide(string $usuaNombre, bool $administrativa, string $identificador): bool
    {
        $n = self::normalizar($usuaNombre);
        $i = self::normalizar($identificador);
        if ($n === $i) {
            return true;
        }
        if (!$administrativa) {
            return false;
        }
        if (!str_contains($i, '@')) {
            return self::parteLocal($n) === $i;
        }

        return !str_contains($n, '@') && $n === self::parteLocal($i);
    }

    /** @return Collection<int, Cuenta> TODAS las cuentas (cualquier estatus) que coinciden con el identificador, sin duplicados. */
    public static function candidatas(string $identificador): Collection
    {
        $i = self::normalizar($identificador);
        if ($i === '') {
            return collect();
        }
        $exactas = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$i])->orderBy('usua_id_usuario')->limit(10)->get();
        $admin = DB::table('rol')->whereIn('rol_nombre', [Cuenta::ROL_COORDINADOR_NACIONAL, Cuenta::ROL_COORDINADOR_REGIONAL, Cuenta::ROL_ADMIN])->pluck('rol_id_rol')->all();
        if ($admin === []) {
            return $exactas->values();
        }
        if (!str_contains($i, '@')) {   // regla 2: parte local de cuentas administrativas
            $locales = Cuenta::query()->whereIn('usua_id_rol', $admin)->whereRaw("lower(split_part(usua_nombre, '@', 1)) = ?", [$i])->orderBy('usua_id_usuario')->limit(10)->get();
        } elseif ($exactas->isEmpty()) {   // regla 3: correo completo tecleado para una cuenta administrativa almacenada como identificador local
            $locales = Cuenta::query()->whereIn('usua_id_rol', $admin)->whereRaw("position('@' in usua_nombre) = 0")->whereRaw('lower(usua_nombre) = ?', [self::parteLocal($i)])->orderBy('usua_id_usuario')->limit(10)->get();
        } else {
            $locales = collect();
        }

        return $exactas->concat($locales)->unique('usua_id_usuario')->values();
    }

    /** Solo las cuentas habilitadas con persona activa. */
    public static function habilitadas(Collection $cuentas): Collection
    {
        return $cuentas->filter(fn (Cuenta $c) => $c->cuentaHabilitada() && $c->persona?->pers_activo !== false)->values();
    }
}
