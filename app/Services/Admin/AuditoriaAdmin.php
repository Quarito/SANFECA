<?php

namespace App\Services\Admin;

use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Http\Request;

/**
 * AUDITORÍA OPERATIVA del módulo técnico (acciones de usuarios; Fase 17.2). Distinta de la auditoría técnica de PostgreSQL (anfeca:auditar-*).
 * Evidencia en el ALMACÉN PRIVADO (sin tablas nuevas): `auditoria_admin/AAAA-MM.jsonl`, un registro JSON por línea con CADENA DE HUELLAS (cada registro incluye la huella del anterior):
 * cualquier alteración, eliminación o reordenamiento rompe la cadena y `verificar()` lo detecta. Nunca registra contraseñas, hashes, tokens ni claves.
 *
 * Comportamiento seguro: una operación SENSIBLE exige poder conservar su evidencia; si el almacén no es escribible, `exigirDisponible()` la DENIEGA (503) antes de ejecutarla.
 * Cada operación deja el registro de su resultado (correcta / rechazada / denegada / error), incluidas reautenticaciones, revocaciones y operaciones rechazadas.
 */
final class AuditoriaAdmin
{
    public const DIRECTORIO = 'auditoria_admin';

    private const CAMPOS = ['rol', 'perfil', 'zona', 'operacion', 'estatus_anterior', 'estatus_nuevo', 'motivo', 'codigo', 'operador', 'destinatario', 'serie'];

    private static function archivo(?string $mes = null): string
    {
        return self::DIRECTORIO.'/'.($mes ?? now()->format('Y-m')).'.jsonl';
    }

    /** ¿Puede conservarse evidencia ahora? (directorio escribible). */
    public static function disponible(): bool
    {
        try {
            $ruta = app(AlmacenPrivado::class)->ruta(self::archivo());
            $dir = dirname($ruta);
            if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
                return false;
            }

            return is_writable($dir) && (!is_file($ruta) || is_writable($ruta));
        } catch (\Throwable) {
            return false;
        }
    }

    /** Deniega la operación sensible si no puede conservarse su evidencia. */
    public static function exigirDisponible(): void
    {
        abort_unless(self::disponible(), 503, 'No es posible conservar la evidencia de auditoría obligatoria: la operación no se ejecuta.');
    }

    public static function registrar(Request $r, string $accion, ?int $objetivo, string $resultado, array $extra = []): void
    {
        $base = ['actor' => (int) ($r->user()?->usua_id_usuario ?? 0), 'accion' => $accion, 'objetivo' => $objetivo, 'resultado' => $resultado, 'ip' => $r->ip(), 'momento' => now()->toIso8601String()]
            + array_intersect_key($extra, array_flip(self::CAMPOS));
        $ruta = app(AlmacenPrivado::class)->ruta(self::archivo());
        $dir = dirname($ruta);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('AUDITORIA_NO_DISPONIBLE');
        }
        $f = @fopen($ruta, 'c+');
        if ($f === false || !flock($f, LOCK_EX)) {
            throw new \RuntimeException('AUDITORIA_NO_DISPONIBLE');
        }
        try {
            $contenido = stream_get_contents($f);
            $lineas = array_values(array_filter(explode("\n", (string) $contenido)));
            $previa = $lineas === [] ? self::ultimaHuellaMesAnterior() : (json_decode((string) end($lineas), true)['huella'] ?? '');
            $seq = $lineas === [] ? 1 : ((int) (json_decode((string) end($lineas), true)['seq'] ?? 0)) + 1;
            $registro = ['seq' => $seq] + $base + ['previa' => $previa];
            $registro['huella'] = hash('sha256', ($previa ?? '').'|'.json_encode($registro, JSON_UNESCAPED_UNICODE));
            fseek($f, 0, SEEK_END);
            fwrite($f, json_encode($registro, JSON_UNESCAPED_UNICODE)."\n");
            fflush($f);
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
    }

    private static function ultimaHuellaMesAnterior(): string
    {
        $dir = dirname(app(AlmacenPrivado::class)->ruta(self::archivo()));
        $archivos = glob($dir.'/*.jsonl') ?: [];
        sort($archivos);
        $actual = basename(self::archivo());
        $previos = array_values(array_filter($archivos, fn ($a) => basename($a) < $actual));
        if ($previos === []) {
            return '';
        }
        $l = array_values(array_filter(explode("\n", (string) file_get_contents(end($previos)))));

        return $l === [] ? '' : (string) (json_decode((string) end($l), true)['huella'] ?? '');
    }

    /** @return array{ok: bool, registros: int, archivos: int, error: ?string} verifica la cadena de huellas de TODOS los archivos. */
    public static function verificar(): array
    {
        try {
            $dir = dirname(app(AlmacenPrivado::class)->ruta(self::archivo()));
        } catch (\Throwable) {
            return ['ok' => false, 'registros' => 0, 'archivos' => 0, 'error' => 'almacen_privado_no_disponible'];
        }
        $archivos = glob($dir.'/*.jsonl') ?: [];
        sort($archivos);
        $previa = '';
        $n = 0;
        foreach ($archivos as $a) {
            foreach (array_filter(explode("\n", (string) file_get_contents($a))) as $i => $l) {
                $r = json_decode($l, true);
                if (!is_array($r) || !isset($r['huella'])) {
                    return ['ok' => false, 'registros' => $n, 'archivos' => count($archivos), 'error' => basename($a).': registro ilegible'];
                }
                $h = $r['huella'];
                unset($r['huella']);
                if (($r['previa'] ?? '') !== $previa && !($n === 0 && ($r['previa'] ?? '') === '')) {
                    return ['ok' => false, 'registros' => $n, 'archivos' => count($archivos), 'error' => basename($a).': cadena rota (registro '.$r['seq'].')'];
                }
                if (!hash_equals(hash('sha256', ($r['previa'] ?? '').'|'.json_encode($r, JSON_UNESCAPED_UNICODE)), $h)) {
                    return ['ok' => false, 'registros' => $n, 'archivos' => count($archivos), 'error' => basename($a).': huella inválida (registro '.$r['seq'].')'];
                }
                $previa = $h;
                $n++;
            }
        }

        return ['ok' => true, 'registros' => $n, 'archivos' => count($archivos), 'error' => null];
    }

    /** Últimos registros (más recientes primero) para la sección Auditoría. @return list<array> */
    public static function recientes(int $limite = 30): array
    {
        try {
            $dir = dirname(app(AlmacenPrivado::class)->ruta(self::archivo()));
        } catch (\Throwable) {
            return [];
        }
        $archivos = glob($dir.'/*.jsonl') ?: [];
        rsort($archivos);
        $salida = [];
        foreach ($archivos as $a) {
            foreach (array_reverse(array_filter(explode("\n", (string) file_get_contents($a)))) as $l) {
                $r = json_decode($l, true);
                if (is_array($r)) {
                    unset($r['huella'], $r['previa'], $r['ip']);
                    $salida[] = $r;
                }
                if (count($salida) >= $limite) {
                    return $salida;
                }
            }
        }

        return $salida;
    }
}
