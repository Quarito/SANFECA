<?php

namespace App\Services\Admin;

final class AutorizacionAltaIndependiente
{
    public const ORIGEN_QA = 'https://anfeca.lab.invalid';
    public const PROPOSITO = 'alta_admin_independiente_qa';
    public const MAX_SEGUNDOS = 86400;

    public static function llaveQa(): ?string
    {
        if (!app()->environment(['local', 'testing'])
            || config('anfeca_admin.alta_independiente_qa') !== true
            || config('app.url') !== self::ORIGEN_QA) {
            return null;
        }
        $pem = base64_decode((string) config('anfeca_admin.llave_alta_independiente_qa_b64'), true);
        $clave = $pem === false ? false : @openssl_pkey_get_public($pem);
        $datos = $clave === false ? [] : openssl_pkey_get_details($clave);
        $privada = $pem !== false && str_contains($pem, 'PRIVATE KEY');
        $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $datos['key'] ?? ''), true);
        if ($privada || ($datos['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($datos['bits'] ?? 0) < 2048
            || !$der || hash_equals('8df24ad93273cf5b59830e46d90a194bdb80e1d119dd46a3b5d5fd1239b819ba', hash('sha256', $der))) {
            return null;
        }

        $institucional = AutorizacionTecnica::llavePublica();
        $otra = $institucional === null ? false : @openssl_pkey_get_public($institucional);
        if ($otra !== false && hash_equals($datos['key'], openssl_pkey_get_details($otra)['key'] ?? '')) {
            return null;
        }

        return $datos['key'];
    }

    /** Comprueba formato y separación de usos. La caducidad rige el alta, no el acceso tras el commit. */
    public static function valida(array $p): bool
    {
        $k = $p['correo_kdf'] ?? null;
        return ($p['proposito'] ?? null) === self::PROPOSITO
            && ($p['version'] ?? null) === AutorizacionInicialAdmin::VERSION
            && ($p['ambiente'] ?? null) === 'alta-independiente-qa'
            && ($p['origen']['hosts'] ?? null) === ['anfeca.lab.invalid']
            && ($p['origen']['puertos'] ?? null) === [443]
            && ($p['facultades'] ?? null) === ['tecnico', 'usuarios']
            && is_string($p['id'] ?? null) && preg_match('/^aindqa-[a-f0-9]{32}$/D', $p['id'])
            && is_int($p['emitida'] ?? null) && is_int($p['vence'] ?? null)
            && $p['vence'] > $p['emitida'] && $p['vence'] - $p['emitida'] <= self::MAX_SEGUNDOS
            && is_array($k) && is_string($k['salt'] ?? null) && strlen((string) base64_decode($k['salt'], true)) === 16
            && ($k['iteraciones'] ?? null) === AutorizacionInicialAdmin::MIN_ITERACIONES
            && is_string($k['hash'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $k['hash'])
            && is_string($p['persona_kdf'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $p['persona_kdf'])
            && !array_key_exists('ventana_horas', $p) && !array_key_exists('recuperacion', $p);
    }

    public static function personaKdf(string $curp, string $rfc, string $salt): string
    {
        return AutorizacionInicialAdmin::kdf('persona:'.trim($curp).':'.trim($rfc), $salt, AutorizacionInicialAdmin::MIN_ITERACIONES);
    }
}
