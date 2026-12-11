<?php

namespace App\Services\Admin;

/**
 * Autorización INDIVIDUAL de recuperación de una cuenta administrativa EXISTENTE (ANFECA 1.1.1 · H-111-02/03). Se firma FUERA DE LÍNEA con la raíz institucional original y viaja
 * incorporada en `config/anfeca_institucional.php` (no la instala quien despliega). Su finalidad es única: restablecer el acceso de ESA cuenta (usuario y persona específicos); no
 * sirve para crear cuentas ni personas, ni para otra cuenta, y una autorización de alta independiente o la inicial no sirven para recuperar.
 *
 * Es el mismo documento «tipo cuenta» que valida AutorizacionTecnica (usuario_id, persona_id, correo_sha256 del identificador de la cuenta, facultades, origen, vence) con los
 * campos adicionales `proposito` y `correo_kdf` (titularidad del buzón por KDF: el correo no está en claro) y, opcionalmente, `persona_kdf` (CURP+RFC por KDF).
 */
final class AutorizacionRecuperacionCuenta
{
    public const PROPOSITO = 'recuperar_cuenta_admin';

    public const MAX_SEGUNDOS = 604800;   // 7 días: el despliegue y la persona usan la liga después de emitirse la autorización

    public static function idValido(mixed $id): bool
    {
        return is_string($id) && preg_match('/^rcuenta-[a-f0-9]{32}$/D', $id) === 1;
    }

    /** Estructura y separación de usos. La firma se verifica aparte (payloadFirmado). */
    public static function valida(array $p): bool
    {
        $k = $p['correo_kdf'] ?? null;
        $emitido = isset($p['emitido']) && is_string($p['emitido']) ? strtotime($p['emitido']) : false;
        $vence = isset($p['vence']) && is_string($p['vence']) ? strtotime($p['vence']) : false;
        $facultades = $p['facultades'] ?? null;

        return ($p['proposito'] ?? null) === self::PROPOSITO
            && ($p['tipo'] ?? null) === 'cuenta'
            && ($p['version'] ?? null) === AutorizacionInicialAdmin::VERSION
            && self::idValido($p['id'] ?? null)
            && is_string($p['ambiente'] ?? null) && preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/D', $p['ambiente']) === 1
            && is_array($p['origen'] ?? null) && !empty($p['origen']['hosts']) && !empty($p['origen']['puertos'])
            && is_array($facultades) && $facultades !== [] && array_is_list($facultades) && array_diff($facultades, AutorizacionInicialAdmin::FACULTADES) === []
            && is_int($p['usuario_id'] ?? null) && $p['usuario_id'] > 0 && is_int($p['persona_id'] ?? null) && $p['persona_id'] > 0
            && is_string($p['correo_sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $p['correo_sha256']) === 1
            && is_array($k) && is_string($k['salt'] ?? null) && strlen((string) base64_decode($k['salt'], true)) >= 16
            && is_int($k['iteraciones'] ?? null) && $k['iteraciones'] >= AutorizacionInicialAdmin::MIN_ITERACIONES
            && is_string($k['hash'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $k['hash']) === 1
            && (!isset($p['persona_kdf']) || (is_string($p['persona_kdf']) && preg_match('/^[a-f0-9]{64}$/D', $p['persona_kdf']) === 1))
            && $emitido !== false && $vence !== false && $vence > $emitido && $vence - $emitido <= self::MAX_SEGUNDOS
            && !array_key_exists('ventana_horas', $p) && !array_key_exists('recuperacion', $p) && !array_key_exists('politica_sha256', $p);
    }

    public static function vigente(array $p, int $ahora): bool
    {
        $e = strtotime((string) ($p['emitido'] ?? ''));
        $v = strtotime((string) ($p['vence'] ?? ''));

        return $e !== false && $v !== false && $e <= $ahora + 300 && $ahora < $v;   // 5 min de tolerancia de reloj en la emisión
    }

    public static function personaKdf(string $curp, string $rfc, string $salt): string
    {
        return AutorizacionAltaIndependiente::personaKdf($curp, $rfc, $salt);
    }
}
