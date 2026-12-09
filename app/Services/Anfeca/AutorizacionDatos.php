<?php

namespace App\Services\Anfeca;

use App\Models\Cuenta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Fase 17 · AUTORIZACIÓN DE DATOS PERSONALES como evidencia funcional INDEPENDIENTE del estatus de la cuenta.
 *
 * USUARIO.USUA_ESTATUS debe expresar solo si la cuenta está habilitada (ACTIVO / INACTIVO). La autorización de datos
 * personales es un hecho de la PERSONA (no de una solicitud: ocurre antes de la primera solicitud y vale para todas las
 * siguientes), por eso se persiste por persona en el almacén privado: `autorizacion_datos/p{persona}.json`, con la misma
 * técnica de H-20 (escritura atómica y bloqueo en AlmacenPrivado; evidencia «pendiente» dentro de la transacción de negocio
 * con el testigo pg_current_xact_id; confirmación tras el commit; resolución perezosa o por comando con pg_xact_status).
 * No se crean tablas, columnas ni campos con otro propósito.
 *
 * Lectura (compatibilidad de transición):
 *   1. usuario.usua_estatus = DATOS_AUTORIZADOS  → autorización HISTÓRICA: siempre reconocida, nunca modificada ni fechada.
 *   2. evidencia JSON confirmada                  → autorización nueva.
 * Escritura: con ANFECA_AUTORIZACION_JSON=false (omisión) se conserva el comportamiento anterior (DATOS_AUTORIZADOS);
 * con la bandera activa y el testigo disponible se escribe SOLO el JSON y el estatus de la cuenta no cambia.
 *
 * Reglas: no se infiere ninguna autorización a partir de datos completos ni se inventan fechas; una evidencia ambigua,
 * corrupta o pendiente NO autoriza pero SÍ mantiene bloqueados los datos (nunca desbloquea); no hay conversión masiva.
 */
final class AutorizacionDatos
{
    public const DIRECTORIO = 'autorizacion_datos';

    /** @var array<int, array> evidencia propia de la transacción en curso, por persona */
    private static array $propias = [];

    private static ?bool $testigo = null;

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    // ------------------------------------------------------------------------------------------------ activación

    public static function activa(): bool
    {
        if (!(bool) config('anfeca_8088.autorizacion_datos_json.activa', false)) {
            return false;
        }

        return self::$testigo ??= self::probarTestigo();
    }

    public static function olvidarSondeo(): void
    {
        self::$testigo = null;
        self::$propias = [];
    }

    private static function probarTestigo(): bool
    {
        try {
            if (DB::getDriverName() !== 'pgsql') {
                return false;
            }
            $fila = DB::selectOne('select pg_xact_status(pg_current_xact_id()) as s');

            return $fila !== null && in_array($fila->s, ['in progress', 'committed'], true);
        } catch (Throwable) {
            return false;
        }
    }

    // ------------------------------------------------------------------------------------------------ utilidades

    public function ruta(int $persona): string
    {
        return self::DIRECTORIO.'/p'.$persona.'.json';
    }

    private static function huella(array $e): string
    {
        return hash('sha256', json_encode([
            $e['persona'] ?? null, $e['usuario'] ?? null, $e['estado'] ?? null, $e['fecha'] ?? null, $e['hora'] ?? null,
            $e['operacion'] ?? null, $e['origen'] ?? null, $e['xid'] ?? null, $e['db_oid'] ?? null,
        ], JSON_UNESCAPED_UNICODE));
    }

    private static function integra(array $e): bool
    {
        return isset($e['huella']) && hash_equals(self::huella($e), (string) $e['huella']);
    }

    private function sellar(array $e): array
    {
        $e['huella'] = self::huella($e);

        return $e;
    }

    private function dbOid(): string
    {
        return (string) DB::selectOne('select oid::text as o from pg_database where datname = current_database()')->o;
    }

    private static function estatusAutorizado(): string
    {
        return (string) config('anfeca_8088.estatus_usuario.AUTORIZADO');
    }

    // ------------------------------------------------------------------------------------------------ lectura

    /**
     * @return array{estado:string,fecha:?string,hora:?string,origen:?string}
     *   estado: historica | confirmada | ausente | en_curso | ambigua | corrupta
     */
    public function estado(Cuenta $cuenta): array
    {
        $persona = (int) $cuenta->usua_id_persona;

        // 1) Autorización histórica: se reconoce siempre; no tiene fecha (no se inventa).
        if ((string) $cuenta->usua_estatus === self::estatusAutorizado()) {
            return ['estado' => 'historica', 'fecha' => null, 'hora' => null, 'origen' => 'historica'];
        }

        if (isset(self::$propias[$persona]) && DB::transactionLevel() > 0) {
            $p = self::$propias[$persona];

            return ['estado' => 'confirmada', 'fecha' => $p['fecha'], 'hora' => $p['hora'], 'origen' => 'nueva'];
        }
        unset(self::$propias[$persona]);

        // 2) Evidencia JSON nueva.
        try {
            $archivo = $this->almacen->leer($this->ruta($persona));
        } catch (RuntimeException) {
            return ['estado' => 'corrupta', 'fecha' => null, 'hora' => null, 'origen' => null];
        }
        $e = $archivo['autorizacion'] ?? null;
        if ($e === null) {
            return ['estado' => 'ausente', 'fecha' => null, 'hora' => null, 'origen' => null];
        }
        if (!is_array($e) || !self::integra($e) || (int) ($e['persona'] ?? 0) !== $persona) {
            return ['estado' => 'corrupta', 'fecha' => null, 'hora' => null, 'origen' => null];
        }
        $estado = (string) ($e['estado'] ?? '');
        if ($estado === 'pendiente') {
            $estado = $this->resolver($persona, $e);
        }
        if ($estado === 'confirmada') {
            $e = $this->almacen->leer($this->ruta($persona))['autorizacion'] ?? $e;

            return ['estado' => 'confirmada', 'fecha' => $e['fecha'] ?? null, 'hora' => $e['hora'] ?? null, 'origen' => 'nueva'];
        }

        return ['estado' => in_array($estado, ['en_curso', 'ambigua'], true) ? $estado : 'ausente', 'fecha' => null, 'hora' => null, 'origen' => null];
    }

    /** ¿La persona tiene autorizados sus datos (histórica o nueva confirmada)? */
    public function vigente(Cuenta $cuenta): bool
    {
        return in_array($this->estado($cuenta)['estado'], ['historica', 'confirmada'], true);
    }

    /**
     * ¿Los datos personales deben permanecer BLOQUEADOS? Sí si están autorizados, o si hay evidencia ambigua, corrupta o en curso,
     * o si la persona ya tiene solicitudes (la autorización es requisito para crearlas). Bloquear no autoriza: solo evita desbloquear.
     */
    public function datosBloqueados(Cuenta $cuenta): bool
    {
        $estado = $this->estado($cuenta)['estado'];
        if ($estado !== 'ausente') {
            return true;
        }

        return DB::table('solicitud')->where('soli_id_persona', (int) $cuenta->usua_id_persona)->exists();
    }

    /** Evidencia inconsistente (ambigua/corrupta) o solicitudes sin ninguna evidencia: requiere revisión administrativa. */
    public function inconsistente(Cuenta $cuenta): bool
    {
        $estado = $this->estado($cuenta)['estado'];
        if (in_array($estado, ['ambigua', 'corrupta'], true)) {
            return true;
        }

        return $estado === 'ausente' && DB::table('solicitud')->where('soli_id_persona', (int) $cuenta->usua_id_persona)->exists();
    }

    // ------------------------------------------------------------------------------------------------ escritura

    /**
     * Registra la autorización de datos de la cuenta dentro de una transacción. Idempotente. Una cuenta INACTIVA no puede autorizar.
     *
     * @throws ValidationException si la cuenta no está habilitada o la evidencia es inconsistente (fail-closed)
     */
    public function autorizar(Cuenta $cuenta): void
    {
        if (DB::transactionLevel() < 1) {
            DB::transaction(fn () => $this->autorizar($cuenta));

            return;
        }

        $usuario = DB::table('usuario')->where('usua_id_usuario', $cuenta->usua_id_usuario)->lockForUpdate()->first();
        if ($usuario === null) {
            throw new RuntimeException('USUARIO INEXISTENTE');
        }
        if (!in_array((string) $usuario->usua_estatus, [(string) config('anfeca_8088.estatus_usuario.ACTIVO'), self::estatusAutorizado()], true)) {
            throw ValidationException::withMessages(['datos' => 'La cuenta no está habilitada.']);
        }

        $cuenta->usua_estatus = $usuario->usua_estatus;   // estado real bajo bloqueo
        $actual = $this->estado($cuenta)['estado'];
        if (in_array($actual, ['historica', 'confirmada'], true)) {
            return;
        }
        if ($this->inconsistente($cuenta) || $actual === 'en_curso') {
            throw ValidationException::withMessages(['datos' => 'La evidencia de autorización requiere revisión administrativa; no se autoriza de nuevo.']);
        }

        if (!self::activa()) {
            // Comportamiento anterior (bandera apagada): el estatus de la cuenta se actualiza.
            DB::table('usuario')->where('usua_id_usuario', $cuenta->usua_id_usuario)->update(['usua_estatus' => self::estatusAutorizado()]);
            $cuenta->usua_estatus = self::estatusAutorizado();

            return;
        }

        $persona = (int) $usuario->usua_id_persona;
        $ahora = now(Tramites::ZONA);
        $operacion = bin2hex(random_bytes(8));
        $entrada = $this->sellar([
            'persona' => $persona, 'usuario' => (int) $usuario->usua_id_usuario, 'estado' => 'pendiente',
            'fecha' => $ahora->toDateString(), 'hora' => $ahora->format('H:i:s'), 'origen' => 'nueva', 'operacion' => $operacion,
            'xid' => (string) DB::selectOne('select pg_current_xact_id()::text as x')->x, 'db_oid' => $this->dbOid(),
            'creada_en' => $ahora->toIso8601String(),
        ]);

        $this->almacen->bloqueado($this->ruta($persona), function () use ($persona, $entrada) {
            $archivo = $this->almacen->leer($this->ruta($persona)) ?? ['version' => 1, 'persona_id' => $persona];
            $previa = $archivo['autorizacion'] ?? null;
            if (is_array($previa) && self::integra($previa) && ($previa['estado'] ?? '') === 'descartada') {
                $archivo['descartes'][] = ['operacion' => $previa['operacion'] ?? null];
            }
            $archivo['autorizacion'] = $entrada;
            $this->almacen->escribir($this->ruta($persona), $archivo);
        });

        self::$propias[$persona] = $entrada;
        DB::afterCommit(function () use ($persona, $operacion) {
            unset(self::$propias[$persona]);
            try {
                $this->transitar($persona, $operacion, 'confirmada');
            } catch (Throwable $e) {
                report($e);   // el commit ya ocurrió: queda pendiente y se confirma por el testigo en la siguiente lectura
            }
        });
    }

    private function transitar(int $persona, string $operacion, string $nuevo): bool
    {
        return (bool) $this->almacen->bloqueado($this->ruta($persona), function () use ($persona, $operacion, $nuevo) {
            $archivo = $this->almacen->leer($this->ruta($persona));
            $e = $archivo['autorizacion'] ?? null;
            if (!is_array($e) || ($e['operacion'] ?? null) !== $operacion || ($e['estado'] ?? '') !== 'pendiente' || !self::integra($e)) {
                return false;
            }
            $e['estado'] = $nuevo;
            $e[$nuevo === 'confirmada' ? 'confirmada_en' : 'descartada_en'] = now(Tramites::ZONA)->toIso8601String();
            $archivo['autorizacion'] = $this->sellar($e);
            $this->almacen->escribir($this->ruta($persona), $archivo);

            return true;
        });
    }

    /** pendiente → confirmada | descartada | en_curso | ambigua, por el registro de commit de PostgreSQL. */
    private function resolver(int $persona, array $e): string
    {
        try {
            if ((string) ($e['db_oid'] ?? '') !== $this->dbOid()) {
                return 'ambigua';
            }
            $s = DB::selectOne('select pg_xact_status(?::xid8) as s', [(string) $e['xid']])?->s;
        } catch (Throwable) {
            return 'ambigua';
        }

        return match ($s) {
            'committed' => $this->transitar($persona, (string) $e['operacion'], 'confirmada') || $this->confirmadaYa($persona, (string) $e['operacion']) ? 'confirmada' : 'ambigua',
            'aborted' => $this->transitar($persona, (string) $e['operacion'], 'descartada') ? 'descartada' : 'ambigua',
            'in progress' => 'en_curso',
            default => 'ambigua',
        };
    }

    private function confirmadaYa(int $persona, string $operacion): bool
    {
        $e = $this->almacen->leer($this->ruta($persona))['autorizacion'] ?? null;

        return is_array($e) && ($e['operacion'] ?? null) === $operacion && ($e['estado'] ?? '') === 'confirmada' && self::integra($e);
    }

    // ------------------------------------------------------------------------------------------------ operación

    /** @return list<int> personas con archivo de autorización */
    public function personas(): array
    {
        $ids = [];
        foreach ($this->almacen->listar(self::DIRECTORIO, 'p*.json') as $ruta) {
            if (preg_match('#/p([0-9]+)\.json$#', $ruta, $m)) {
                $ids[] = (int) $m[1];
            }
        }
        sort($ids);

        return $ids;
    }

    /** Resuelve las evidencias pendientes por el testigo de commit. No borra nada. */
    public function recuperar(bool $aplicar = true): array
    {
        $r = ['revisadas' => 0, 'confirmadas' => 0, 'descartadas' => 0, 'en_curso' => 0, 'ambiguas' => 0, 'corruptas' => 0];
        foreach ($this->personas() as $persona) {
            $r['revisadas']++;
            try {
                $e = $this->almacen->leer($this->ruta($persona))['autorizacion'] ?? null;
            } catch (RuntimeException) {
                $r['corruptas']++;
                continue;
            }
            if (!is_array($e) || !self::integra($e) || ($e['estado'] ?? '') !== 'pendiente') {
                continue;
            }
            if (!$aplicar) {
                $r['en_curso']++;
                continue;
            }
            match ($this->resolver($persona, $e)) {
                'confirmada' => $r['confirmadas']++,
                'descartada' => $r['descartadas']++,
                'en_curso' => $r['en_curso']++,
                default => $r['ambiguas']++,
            };
        }

        return $r;
    }

    /** Tras restaurar una copia: toda evidencia pendiente pasa a «ambigua» (no se interpreta). */
    public function marcarPendientesAmbiguas(bool $aplicar = true): int
    {
        $n = 0;
        foreach ($this->personas() as $persona) {
            try {
                $e = $this->almacen->leer($this->ruta($persona))['autorizacion'] ?? null;
            } catch (RuntimeException) {
                continue;
            }
            if (!is_array($e) || ($e['estado'] ?? '') !== 'pendiente' || !self::integra($e)) {
                continue;
            }
            $n++;
            if ($aplicar) {
                $this->almacen->bloqueado($this->ruta($persona), function () use ($persona, $e) {
                    $archivo = $this->almacen->leer($this->ruta($persona));
                    if (($archivo['autorizacion']['operacion'] ?? null) === ($e['operacion'] ?? null) && ($archivo['autorizacion']['estado'] ?? '') === 'pendiente') {
                        $x = $archivo['autorizacion'];
                        $x['estado'] = 'ambigua';
                        $archivo['autorizacion'] = $this->sellar($x);
                        $this->almacen->escribir($this->ruta($persona), $archivo);
                    }
                });
            }
        }

        return $n;
    }

    /**
     * REVERSIÓN hacia el comportamiento anterior: marca DATOS_AUTORIZADOS en las cuentas ACTIVAS cuya autorización existe
     * solo como evidencia JSON confirmada. Simula por omisión. No toca cuentas INACTIVAS ni evidencia dudosa.
     *
     * @return array{candidatas:list<int>,aplicadas:int,omitidas:array}
     */
    public function exportarALegado(bool $aplicar = false): array
    {
        $candidatas = []; $omitidas = []; $aplicadas = 0;
        foreach ($this->personas() as $persona) {
            $cuenta = Cuenta::where('usua_id_persona', $persona)->first();
            if ($cuenta === null) {
                $omitidas[] = ['persona' => $persona, 'motivo' => 'sin cuenta'];
                continue;
            }
            if ((string) $cuenta->usua_estatus !== (string) config('anfeca_8088.estatus_usuario.ACTIVO')) {
                $omitidas[] = ['persona' => $persona, 'motivo' => 'cuenta no ACTIVA o ya DATOS_AUTORIZADOS'];
                continue;
            }
            if ($this->estado($cuenta)['estado'] !== 'confirmada') {
                $omitidas[] = ['persona' => $persona, 'motivo' => 'evidencia no confirmada'];
                continue;
            }
            $candidatas[] = $persona;
            if ($aplicar) {
                $aplicadas += DB::table('usuario')->where('usua_id_usuario', $cuenta->usua_id_usuario)
                    ->where('usua_estatus', config('anfeca_8088.estatus_usuario.ACTIVO'))
                    ->update(['usua_estatus' => self::estatusAutorizado()]);
            }
        }

        return ['candidatas' => $candidatas, 'aplicadas' => $aplicadas, 'omitidas' => $omitidas];
    }

    /** Solo lectura. */
    public function diagnosticar(int $minutosPendienteViejo = 15): array
    {
        $graves = []; $avisos = [];
        $r = ['archivos' => 0, 'corruptos' => 0, 'huerfanos' => 0, 'pendientes' => 0, 'pendientes_viejas' => 0, 'ambiguas' => 0,
            'descartadas' => 0, 'confirmadas' => 0, 'confirmadas_con_cuenta_inactiva' => 0, 'confirmadas_y_estatus_historico' => 0];
        $base = (string) config('anfeca_8088.almacen_privado');
        $real = $base !== '' ? realpath($base) : false;
        if ($real === false) {
            $graves[] = 'El almacén privado no existe o no es accesible: '.$base;
        } else {
            if (!is_writable($real)) {
                $graves[] = 'El almacén privado no es escribible por el usuario de la aplicación.';
            }
            foreach ([$real, $real.'/'.self::DIRECTORIO] as $dir) {
                if (is_dir($dir) && (fileperms($dir) & 0007) !== 0) {
                    $graves[] = 'Permisos demasiado abiertos (acceso a «otros») en '.$dir.'; use 0750.';
                }
            }
        }
        foreach ($this->personas() as $persona) {
            $r['archivos']++;
            try {
                $archivo = $this->almacen->leer($this->ruta($persona));
            } catch (RuntimeException) {
                $r['corruptos']++;
                $graves[] = "Archivo de la persona {$persona}: corrupto o ilegible (no se interpreta ni se reconstruye).";
                continue;
            }
            $cuenta = Cuenta::where('usua_id_persona', $persona)->first();
            if ($cuenta === null || (int) ($archivo['persona_id'] ?? 0) !== $persona) {
                $r['huerfanos']++;
                $graves[] = "Evidencia de la persona {$persona} sin cuenta en PostgreSQL o con contenido que no le corresponde (restauración desalineada).";
                continue;
            }
            $e = $archivo['autorizacion'] ?? null;
            if (!is_array($e) || !self::integra($e) || (int) ($e['persona'] ?? 0) !== $persona) {
                $r['corruptos']++;
                $graves[] = "Persona {$persona}: entrada alterada (huella no coincide).";
                continue;
            }
            switch ((string) ($e['estado'] ?? '')) {
                case 'pendiente':
                    $r['pendientes']++;
                    if (Carbon::parse((string) ($e['creada_en'] ?? 'now'))->lt(now()->subMinutes($minutosPendienteViejo))) {
                        $r['pendientes_viejas']++;
                        $avisos[] = "Persona {$persona}: pendiente desde hace más de {$minutosPendienteViejo} min (ejecute anfeca:autorizacion recuperar).";
                    }
                    break;
                case 'ambigua':
                    $r['ambiguas']++;
                    $graves[] = "Persona {$persona}: evidencia ambigua (requiere revisión administrativa; bloquea nuevas autorizaciones).";
                    break;
                case 'descartada':
                    $r['descartadas']++;
                    break;
                case 'confirmada':
                    $r['confirmadas']++;
                    if ((string) $cuenta->usua_estatus === (string) config('anfeca_8088.estatus_usuario.INACTIVO')) {
                        $r['confirmadas_con_cuenta_inactiva']++;
                    }
                    if ((string) $cuenta->usua_estatus === self::estatusAutorizado()) {
                        $r['confirmadas_y_estatus_historico']++;
                    }
                    break;
            }
        }

        // Personas con solicitudes pero SIN ninguna evidencia (ni histórica ni JSON): pérdida probable o anomalía; no se reconstruye nada.
        $sinEvidencia = 0;
        $filas = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', Cuenta::ROL_SOLICITANTE)
            ->where('u.usua_estatus', '<>', self::estatusAutorizado())
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('solicitud as s')->whereColumn('s.soli_id_persona', 'u.usua_id_persona'))
            ->pluck('u.usua_id_persona');
        $conArchivo = array_flip($this->personas());
        foreach ($filas as $p) {
            if (!isset($conArchivo[(int) $p])) {
                $sinEvidencia++;
                $graves[] = "Persona {$p}: tiene solicitudes pero ninguna evidencia de autorización de datos (no se reconstruye ni se infiere).";
            }
        }
        $r['con_solicitud_sin_evidencia'] = $sinEvidencia;

        return ['graves' => $graves, 'avisos' => $avisos, 'resumen' => $r, 'ubicacion' => 'archivo JSON privado: '.$this->almacen->ruta(self::DIRECTORIO)];
    }
}
