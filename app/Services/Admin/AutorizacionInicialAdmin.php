<?php

namespace App\Services\Admin;

/**
 * Autorización inicial del Admin técnico, FIRMADA por la institución e incluida en el paquete (sin .env, SQL ni Artisan para quien despliega).
 * Sin dependencias del framework (la usa también la herramienta de emisión fuera de línea).
 *
 * Archivos (directorio `autorizacion_admin/` de la aplicación; los produce la institución al empaquetar, NO están en el repositorio):
 *   llave_publica.pem   llave PÚBLICA RSA de la institución (no es un secreto). La privada nunca sale de la institución.
 *   autorizacion.json   {"payload": {...}, "firma": "<base64 RSA-SHA256 del payload canónico>"}
 * Payload: version, id (identifica la autorización), ambiente (etiqueta: pruebas-8097 / produccion…), origen {puertos[], hosts[]} (se compara con
 * APP_URL: una autorización de pruebas no abre producción), correo_kdf {salt, iteraciones, hash} (la identidad NO está en claro: PBKDF2-SHA256),
 * ventana_horas (≤ 24), no_despues (límite absoluto opcional), catalogo {autoriza, sha256} (autorización EXPRESA, y solo para las cinco filas exactas), emitido.
 * La coincidencia de correo por sí sola no concede nada: solo habilita el envío del enlace de titularidad del buzón.
 */
final class AutorizacionInicialAdmin
{
    public const VERSION = 1;

    public const MAX_HORAS = 24;

    public const MIN_ITERACIONES = 200000;

    public function __construct(private readonly string $directorio)
    {
    }

    /** Serialización canónica (claves ordenadas recursivamente) sobre la que se firma y verifica. */
    public static function canonico(array $datos): string
    {
        $orden = function (array $a) use (&$orden): array {
            foreach ($a as $k => $v) {
                if (is_array($v)) {
                    $a[$k] = $orden($v);
                }
            }
            if (!array_is_list($a)) {
                ksort($a);
            }

            return $a;
        };

        return (string) json_encode($orden($datos), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function normalizarCorreo(string $correo): string
    {
        return mb_strtolower(trim($correo));
    }

    public static function kdf(string $correo, string $saltBinario, int $iteraciones): string
    {
        return hash_pbkdf2('sha256', self::normalizarCorreo($correo), $saltBinario, $iteraciones, 0, false);
    }

    /** @return array{ok: bool, motivo: ?string, payload: ?array} */
    public function cargar(): array
    {
        $archivo = rtrim($this->directorio, '/').'/autorizacion.json';
        $llave = rtrim($this->directorio, '/').'/llave_publica.pem';
        if (!is_file($archivo) || !is_file($llave)) {
            return ['ok' => false, 'motivo' => 'sin_autorizacion_en_el_paquete', 'payload' => null];
        }
        $doc = json_decode((string) @file_get_contents($archivo), true);
        $pem = (string) @file_get_contents($llave);
        if (!is_array($doc) || !is_array($doc['payload'] ?? null) || !is_string($doc['firma'] ?? null) || $pem === '') {
            return ['ok' => false, 'motivo' => 'autorizacion_invalida', 'payload' => null];
        }
        $clave = @openssl_pkey_get_public($pem);
        $firma = base64_decode($doc['firma'], true);
        if ($clave === false || $firma === false || @openssl_verify(self::canonico($doc['payload']), $firma, $clave, OPENSSL_ALGO_SHA256) !== 1) {
            return ['ok' => false, 'motivo' => 'autorizacion_invalida', 'payload' => null];
        }

        return ($m = $this->estructura($doc['payload'])) === null ? ['ok' => true, 'motivo' => null, 'payload' => $doc['payload']]
            : ['ok' => false, 'motivo' => 'autorizacion_invalida', 'payload' => null];
    }

    /** @return ?string motivo del rechazo de la estructura (null = válida) */
    private function estructura(array $p): ?string
    {
        $kdf = $p['correo_kdf'] ?? null;
        $horas = $p['ventana_horas'] ?? null;
        $ok = ($p['version'] ?? null) === self::VERSION
            && is_string($p['id'] ?? null) && preg_match('/^[a-z0-9][a-z0-9._-]{5,59}$/', $p['id'])
            && is_string($p['ambiente'] ?? null) && preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/', $p['ambiente'])
            && is_array($kdf) && is_string($kdf['salt'] ?? null) && strlen((string) base64_decode($kdf['salt'], true)) >= 16
            && is_int($kdf['iteraciones'] ?? null) && $kdf['iteraciones'] >= self::MIN_ITERACIONES && is_string($kdf['hash'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $kdf['hash'])
            && is_int($horas) && $horas >= 1 && $horas <= self::MAX_HORAS
            && is_array($p['origen'] ?? null) && (!empty($p['origen']['puertos']) || !empty($p['origen']['hosts']))
            && is_array($p['catalogo'] ?? null) && is_bool($p['catalogo']['autoriza'] ?? null);

        return $ok ? null : 'estructura';
    }

    /** El origen firmado debe coincidir con APP_URL (host y/o puerto): evita que una autorización de pruebas abra otro ambiente. */
    public static function origenCoincide(array $payload, string $appUrl): bool
    {
        $host = mb_strtolower((string) parse_url($appUrl, PHP_URL_HOST));
        $esquema = (string) parse_url($appUrl, PHP_URL_SCHEME);
        $puerto = (int) (parse_url($appUrl, PHP_URL_PORT) ?: ($esquema === 'https' ? 443 : 80));
        $puertos = array_map('intval', (array) ($payload['origen']['puertos'] ?? []));
        $hosts = array_map('mb_strtolower', (array) ($payload['origen']['hosts'] ?? []));

        return ($puertos === [] || in_array($puerto, $puertos, true)) && ($hosts === [] || in_array($host, $hosts, true));
    }

    public static function identidadCoincide(array $payload, string $correo): bool
    {
        $k = $payload['correo_kdf'];
        $salt = base64_decode((string) $k['salt'], true);

        return $salt !== false && hash_equals((string) $k['hash'], self::kdf($correo, $salt, (int) $k['iteraciones']));
    }
}
