<?php

namespace App\Services\Anfeca\Autenticacion;

use App\Models\Cuenta;
use Illuminate\Auth\EloquentUserProvider;

/**
 * Proveedor de cuentas sobre public.usuario. El identificador de acceso se resuelve con ResolucionIdentificador (correo completo para solicitantes; identificador
 * local o correo completo para perfiles administrativos). El SQL oficial no impone unicidad: ante coincidencias múltiples no se elige arbitrariamente.
 * Solo acceden cuentas habilitadas (ACTIVO, o el valor histórico DATOS_AUTORIZADOS) cuya persona no esté inactiva.
 */
final class ProveedorCuentas extends EloquentUserProvider
{
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $identificador = $credentials['email'] ?? null;
        if (!is_string($identificador) || trim($identificador) === '' || array_diff_key($credentials, ['email' => true, 'password' => true])) {
            return null;
        }
        $habilitadas = ResolucionIdentificador::habilitadas(ResolucionIdentificador::candidatas($identificador));
        if ($habilitadas->count() === 1) {
            return $habilitadas->first();
        }
        // Coincidencia múltiple: NUNCA se elige arbitrariamente. Solo si exactamente UNA cuenta habilitada verifica la contraseña se selecciona esa cuenta;
        // con cero o varias, el acceso se rechaza con el mensaje genérico (no se revela que existan cuentas).
        if ($habilitadas->count() > 1 && is_string($credentials['password'] ?? null) && $credentials['password'] !== '') {
            $validas = $habilitadas->filter(fn (Cuenta $c) => $this->validateCredentials($c, ['password' => $credentials['password']]));

            return $validas->count() === 1 ? $validas->first() : null;
        }

        return null;
    }

    /**
     * F17-01: un alta por SQL suele generar el hash con pgcrypto (`crypt(..., gen_salt('bf'))`), que produce el prefijo bcrypt `$2a$`
     * (otras herramientas, `$2b$`). Laravel solo reconoce `$2y$` y lanza una excepción (HTTP 500 sin mensaje) con cualquier otro.
     * Se verifica con `password_verify` (que sí soporta `$2a$`, `$2b$` y `$2y$`) y, al ingresar, el hash se normaliza a `$2y$`
     * (rehash estándar de Laravel). No se aceptan contraseñas en texto plano ni otros algoritmos.
     */
    public function validateCredentials(\Illuminate\Contracts\Auth\Authenticatable $user, #[\SensitiveParameter] array $credentials)
    {
        $plano = $credentials['password'] ?? null;
        $hash = $user->getAuthPassword();
        if (!is_string($plano) || $plano === '' || !is_string($hash) || $hash === '') {
            return false;
        }
        if (self::esBcryptCompatible($hash)) {
            return password_verify($plano, $hash);
        }

        try {
            return parent::validateCredentials($user, $credentials);
        } catch (\RuntimeException) {
            return false;   // hash con algoritmo no admitido: el acceso se rechaza con el mensaje normal (nunca un error 500)
        }
    }

    public function rehashPasswordIfRequired(\Illuminate\Contracts\Auth\Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false)
    {
        $hash = (string) $user->getAuthPassword();
        // Prefijos `$2a$`/`$2b$`: se normalizan a `$2y$` al ingresar con la contraseña correcta; el resto sigue la regla de Laravel.
        if (self::esBcryptCompatible($hash) && !str_starts_with($hash, '$2y$')) {
            $force = true;
        } elseif (!self::esBcryptCompatible($hash)) {
            return;
        }

        parent::rehashPasswordIfRequired($user, $credentials, $force);
    }

    /** `$2a$`, `$2b$` o `$2y$` con costo y 53 caracteres de sal+hash (formato bcrypt válido). */
    public static function esBcryptCompatible(string $hash): bool
    {
        return preg_match('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/D', $hash) === 1;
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
