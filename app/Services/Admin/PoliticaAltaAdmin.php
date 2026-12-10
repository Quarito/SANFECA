<?php

namespace App\Services\Admin;

final class PoliticaAltaAdmin
{
    public const HOST = 'certificacion.anfeca.unam.mx';
    public const ORIGEN = 'https://'.self::HOST;
    public const RAIZ = '8df24ad93273cf5b59830e46d90a194bdb80e1d119dd46a3b5d5fd1239b819ba';
    public const POLITICA = 'politica_alta_admin_independiente';
    public const ALTA = 'alta_admin_independiente_produccion';

    public static function huellaPublica(string $pem): ?string
    {
        $clave = preg_match('/\A-----BEGIN PUBLIC KEY-----\r?\n[A-Za-z0-9+\/=\r\n]+-----END PUBLIC KEY-----[\r\n]*\z/D', $pem)
            ? @openssl_pkey_get_public($pem) : false;
        $datos = $clave === false ? [] : openssl_pkey_get_details($clave);
        if (($datos['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($datos['bits'] ?? 0) < 2048) {
            return null;
        }
        $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $datos['key']), true);

        return $der ? hash('sha256', $der) : null;
    }

    public static function huella(array $payload): string
    {
        return hash('sha256', AutorizacionInicialAdmin::canonico($payload));
    }

    private static function hex(mixed $valor): bool
    {
        return is_string($valor) && preg_match('/^[a-f0-9]{64}$/D', $valor) === 1;
    }

    public static function vigente(array $p, int $ahora): bool
    {
        return is_int($p['emitida'] ?? null) && is_int($p['vence'] ?? null)
            && $p['emitida'] > 0 && $p['emitida'] <= $ahora && $ahora < $p['vence'];
    }

    public static function verificarPolitica(array $doc, string $raiz, string $pin, int $ahora): ?array
    {
        if (!hash_equals($pin, self::huellaPublica($raiz) ?? '')) {
            return null;
        }
        $p = AutorizacionInicialAdmin::payloadFirmado($doc, $raiz);
        $firmante = $p['firmante'] ?? null;
        $ids = $p['altas'] ?? null;
        if (count($doc) !== 2 || count($p ?? []) !== 11
            || ($p['proposito'] ?? null) !== self::POLITICA || ($p['version'] ?? null) !== 1
            || ($p['ambiente'] ?? null) !== 'produccion' || ($p['origen'] ?? null) !== self::ORIGEN
            || !is_string($p['base'] ?? null) || !preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $p['base'])
            || str_ends_with($p['base'], '_qa') || !self::hex($p['resolucion_sha256'] ?? null)
            || !self::vigente($p, $ahora) || !is_string($firmante)
            || !self::hex($p['firmante_sha256'] ?? null)
            || !hash_equals($p['firmante_sha256'], self::huellaPublica($firmante) ?? '')
            || !is_array($ids) || !array_is_list($ids) || count($ids) !== 2
            || !self::idAlta($ids[0]) || !self::idAlta($ids[1]) || $ids[0] === $ids[1]) {
            return null;
        }

        return $p;
    }

    public static function idAlta(mixed $id): bool
    {
        return is_string($id) && preg_match('/^aindprod-[a-f0-9]{32}$/D', $id) === 1;
    }

    public static function verificarAlta(array $doc, array $politica, int $ahora): ?array
    {
        $p = AutorizacionInicialAdmin::payloadFirmado($doc, $politica['firmante']);
        $k = $p['correo_kdf'] ?? null;
        $facultades = $p['facultades'] ?? null;
        if (($p['proposito'] ?? null) !== self::ALTA || ($p['version'] ?? null) !== AutorizacionInicialAdmin::VERSION
            || ($p['ambiente'] ?? null) !== 'produccion'
            || ($p['politica_sha256'] ?? null) !== self::huella($politica)
            || ($p['origen'] ?? null) !== ['hosts' => [self::HOST], 'puertos' => [443]]
            || !in_array($p['id'] ?? null, $politica['altas'], true)
            || !self::vigente($politica, $ahora) || !self::vigente($p, $ahora)
            || $p['emitida'] < $politica['emitida'] || $p['vence'] > $politica['vence']
            || $p['vence'] - $p['emitida'] > 86400 || !is_array($k)
            || !is_string($k['salt'] ?? null) || strlen((string) base64_decode($k['salt'], true)) !== 16
            || ($k['iteraciones'] ?? null) !== AutorizacionInicialAdmin::MIN_ITERACIONES
            || !self::hex($k['hash'] ?? null) || !self::hex($p['persona_kdf'] ?? null)
            || !in_array($facultades, [['tecnico'], ['tecnico', 'usuarios']], true)
            || array_key_exists('ventana_horas', $p) || array_key_exists('recuperacion', $p)) {
            return null;
        }

        return $p;
    }

    public static function raizConfigurada(): string
    {
        return (string) base64_decode((string) config('anfeca_institucional.llave_publica_b64'), true);
    }

    /** La política para nuevas altas solo llega por la configuración incorporada al paquete. */
    public static function activa(): ?array
    {
        if (!app()->environment('production') || config('app.url') !== self::ORIGEN) {
            return null;
        }
        $doc = json_decode((string) base64_decode((string) config('anfeca_institucional.politica_alta_b64'), true), true, 16);
        $p = is_array($doc) ? self::verificarPolitica($doc, self::raizConfigurada(), self::RAIZ, now()->getTimestamp()) : null;

        return $p === null ? null : [$doc, $p];
    }

    public static function revocada(array $rev, array $p): bool
    {
        return isset($rev['autorizaciones'][$p['id']])
            || isset($rev['politicas_alta'][$p['politica_sha256']]);
    }
}
