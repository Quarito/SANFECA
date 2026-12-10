<?php

namespace App\Services\Admin;

/**
 * Autorización inicial del Admin técnico, FIRMADA por la institución e incluida en el paquete (sin .env, SQL ni Artisan para quien despliega).
 * Sin dependencias del framework (la usa también la herramienta de emisión fuera de línea).
 *
 * Archivos (directorio `autorizacion_admin/` de la aplicación; los produce la institución al empaquetar, NO están en el repositorio):
 *   (la llave PÚBLICA institucional vive en config/institucional/llave_publica_admin.pem, en el árbol de código; la privada nunca sale de la institución)
 *   autorizacion.json   {"payload": {...}, "firma": "<base64 RSA-SHA256 del payload canónico>"}
 * Payload (versión 2): id, ambiente, origen {puertos[], hosts[]} (se compara con APP_URL), correo_kdf {salt, iteraciones, hash} (PBKDF2-SHA256; la identidad no está
 * en claro), ventana_horas (≤ 24), no_despues (opcional), facultades (subconjunto de tecnico|usuarios: autorización EXPLÍCITA y diferenciada), emitido.
 * Ya NO existe autorización de catálogo: la aplicación no inserta roles, privilegios ni asignaciones (el rol `admin` es institucional).
 * La coincidencia de correo por sí sola no concede nada: solo habilita el envío del enlace de titularidad del buzón.
 */
final class AutorizacionInicialAdmin
{
    public const VERSION = 2;

    public const FACULTADES = ['tecnico', 'usuarios'];

    public const MAX_HORAS = 24;

    public const MIN_ITERACIONES = 200000;

    public function __construct(private readonly string $directorio, private readonly ?string $llavePublicaPem = null)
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

    /**
     * Documento firmado disponible: PRIMERO el incorporado en `config/anfeca_institucional.php` (viaja con el código y sobrevive a un despliegue que no conserva
     * directorios adicionales en la raíz); como respaldo, `autorizacion.json` del directorio configurado (laboratorio / instalaciones previas).
     *
     * @return ?array documento {payload, firma} (sin verificar) o null si no hay ninguno
     */
    public function documento(): ?array
    {
        $b64 = function_exists('config') ? config('anfeca_institucional.autorizacion_inicial_b64') : null;
        if (is_string($b64) && $b64 !== '') {
            $doc = json_decode((string) base64_decode($b64, true), true);

            return is_array($doc) ? $doc : ['invalido' => true];
        }
        $archivo = rtrim($this->directorio, '/').'/autorizacion.json';
        if (!is_file($archivo)) {
            return null;
        }
        $doc = json_decode((string) @file_get_contents($archivo), true);

        return is_array($doc) ? $doc : ['invalido' => true];
    }

    /** @return array{ok: bool, motivo: ?string, payload: ?array} */
    public function cargar(): array
    {
        $doc = $this->documento();
        if ($doc === null) {
            return ['ok' => false, 'motivo' => 'sin_autorizacion_en_el_paquete', 'payload' => null];
        }
        // La confianza la da la llave pública INSTITUCIONAL (incorporada en la configuración o en config/institucional), NO una llave junto a la autorización.
        if ($this->llavePublicaPem === null || $this->llavePublicaPem === '') {
            return ['ok' => false, 'motivo' => 'sin_llave_publica_institucional', 'payload' => null];
        }
        $pem = $this->llavePublicaPem;
        if (!is_array($doc['payload'] ?? null) || !is_string($doc['firma'] ?? null) || $pem === '') {
            return ['ok' => false, 'motivo' => 'autorizacion_invalida', 'payload' => null];
        }
        if (self::payloadFirmado($doc, $pem) === null) {
            return ['ok' => false, 'motivo' => 'autorizacion_invalida', 'payload' => null];
        }

        return self::estructura($doc['payload']) === null ? ['ok' => true, 'motivo' => null, 'payload' => $doc['payload']]
            : ['ok' => false, 'motivo' => 'autorizacion_invalida', 'payload' => null];
    }

    /** Verifica SOLO la firma RSA-SHA256 de un documento {payload, firma} con la llave pública indicada. @return ?array payload si la firma es válida */
    public static function payloadFirmado(array $doc, string $pem): ?array
    {
        if (!is_array($doc['payload'] ?? null) || !is_string($doc['firma'] ?? null) || $pem === '') {
            return null;
        }
        $clave = @openssl_pkey_get_public($pem);
        $firma = base64_decode($doc['firma'], true);

        return $clave !== false && (openssl_pkey_get_details($clave)['type'] ?? null) === OPENSSL_KEYTYPE_RSA
            && $firma !== false && @openssl_verify(self::canonico($doc['payload']), $firma, $clave, OPENSSL_ALGO_SHA256) === 1 ? $doc['payload'] : null;
    }

    /** @return ?string motivo del rechazo de la estructura (null = válida) */
    public static function estructura(array $p): ?string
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
            && is_array($p['facultades'] ?? null) && $p['facultades'] !== [] && array_diff($p['facultades'], self::FACULTADES) === [];

        if (!$ok || (array_key_exists('diagnostico_sha256', $p) && (!is_string($p['diagnostico_sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $p['diagnostico_sha256'])))
            || (array_key_exists('recuperacion', $p) && !self::directivaRecuperacionValida($p))) {
            return 'estructura';
        }

        return null;
    }

    /** Una directiva vive dentro del payload RSA de la autorización renovada. */
    private static function directivaRecuperacionValida(array $payload): bool
    {
        $d = $payload['recuperacion'];
        return is_array($d)
            && ($d['proposito'] ?? null) === 'recuperar_activacion_historica'
            && ($d['autorizacion_nueva'] ?? null) === $payload['id']
            && is_string($d['autorizacion_original'] ?? null)
            && preg_match('/^[a-z0-9][a-z0-9._-]{5,59}$/D', $d['autorizacion_original'])
            && $d['autorizacion_original'] !== $payload['id']
            && is_string($d['sha256_vinculo'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $d['sha256_vinculo'])
            && is_string($d['origen'] ?? null) && $d['origen'] !== ''
            && is_int($d['caduca'] ?? null) && $d['caduca'] > 0;
    }

    public static function recuperacionCoincide(array $nueva, array $original, string $huella, string $origen, int $ahora, ?string $correo): bool
    {
        $d = $nueva['recuperacion'] ?? null;
        return is_array($d) && self::directivaRecuperacionValida($nueva)
            && $d['autorizacion_original'] === $original['id']
            && $d['origen'] === $origen && $ahora < $d['caduca']
            && hash_equals($d['sha256_vinculo'], $huella)
            && ($nueva['ambiente'] ?? null) === ($original['ambiente'] ?? null)
            && ($correo === null || (self::identidadCoincide($nueva, $correo) && self::identidadCoincide($original, $correo)));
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
