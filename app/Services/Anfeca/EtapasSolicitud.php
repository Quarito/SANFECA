<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * H-20 · Evidencia de ETAPAS de captura (RF, FA, DP, CA) en JSON privado, en lugar de eventos con los IDs 1-6 de
 * C_ESTADO_SOLICITUD. Los estados GENERALES (BO, EN, CO) siguen en ESTADO_SOLICITUD con los IDs 7, 8 y 9.
 *
 * ── Consistencia entre PostgreSQL y el sistema de archivos ───────────────────────────────────────────────────────────
 * No comparten transacción. La evidencia se escribe DENTRO de la transacción de negocio como «pendiente», con el
 * identificador de transacción de PostgreSQL (pg_current_xact_id) como TESTIGO. Tras el commit se confirma
 * («confirmada»). Una evidencia pendiente NUNCA vale como autorización: solo se acepta cuando el propio registro de
 * commit de PostgreSQL (pg_xact_status) declara «committed» para ese xid; si declara «aborted» se descarta; si sigue
 * «in progress» se ignora; si no puede determinarse (otra base, xid inexistente o futuro) queda «ambigua» y NO cuenta.
 * Esto distingue commit de rollback incluso cuando la operación no cambia ningún dato relacional (FA, CA), porque el
 * xid se asigna y se confirma/anula con la transacción misma. No se crean tablas, columnas ni campos con otro propósito.
 *
 * Fallos: el JSON se escribe antes del commit; si falla, la operación entera se revierte (nada confirmado). Si el
 * proceso muere tras el commit, la lectura (o `anfeca:etapas-recuperar`) confirma de forma perezosa por el testigo.
 * Lectura de lo histórico: los eventos RF/FA/DP/CA ya existentes en ESTADO_SOLICITUD se reconocen siempre y no se
 * modifican; no se infiere ninguna autorización a partir de datos completos.
 */
final class EtapasSolicitud
{
    public const ETAPAS = ['RF', 'FA', 'DP', 'CA'];

    private const DIRECTORIO = 'etapas';

    /** @var array<string, array> evidencia propia de la transacción en curso (lectura de lo escrito por uno mismo) */
    private static array $propias = [];

    private static ?bool $testigo = null;

    public function __construct(private readonly RepositorioEtapas $repositorio)
    {
    }

    // ------------------------------------------------------------------------------------------------ activación

    /** ¿Se persisten las etapas nuevas como evidencia JSON? Requiere la bandera y un testigo de commit disponible. */
    public static function activa(): bool
    {
        if (!(bool) config('anfeca_8088.etapas_json.activa', false)) {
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

    private static function huella(array $e): string
    {
        return hash('sha256', json_encode([
            $e['solicitud'] ?? null, $e['etapa'] ?? null, $e['estado'] ?? null, $e['fecha'] ?? null, $e['hora'] ?? null,
            $e['operacion'] ?? null, $e['origen'] ?? null, $e['xid'] ?? null, $e['db_oid'] ?? null,
        ], JSON_UNESCAPED_UNICODE));
    }

    private function sellar(array $e): array
    {
        $e['huella'] = self::huella($e);

        return $e;
    }

    private static function integra(array $e): bool
    {
        return isset($e['huella']) && hash_equals(self::huella($e), (string) $e['huella']);
    }

    private function dbOid(): string
    {
        return (string) DB::selectOne('select oid::text as o from pg_database where datname = current_database()')->o;
    }

    /** @return array{estado:string,etapas:array}|null */
    private function leerArchivo(int $solicitud): ?array
    {
        return $this->repositorio->leer($solicitud);
    }

    private function momento(?string $fecha, ?string $hora): ?Carbon
    {
        return $fecha && $hora ? Carbon::parse($fecha.' '.$hora, Tramites::ZONA) : null;
    }

    // ------------------------------------------------------------------------------------------------ lectura

    /**
     * Estado de una etapa para una solicitud.
     *
     * @return array{estado:string,fecha:?string,hora:?string,origen:?string}
     *   estado: confirmada | ausente | ambigua | corrupta | en_curso
     */
    public function estado(int $solicitud, string $etapa): array
    {
        $this->validarEtapa($etapa);

        $clave = $solicitud.':'.$etapa;
        if (isset(self::$propias[$clave]) && DB::transactionLevel() > 0) {
            $p = self::$propias[$clave];

            return ['estado' => 'confirmada', 'fecha' => $p['fecha'], 'hora' => $p['hora'], 'origen' => 'nueva'];
        }
        unset(self::$propias[$clave]);

        // 1) Evidencia histórica de PostgreSQL (siempre reconocida; nunca modificada).
        $h = DB::table('estado_solicitud')->where('esso_id_solicitud', $solicitud)->where('esso_siglas', $etapa)
            ->orderBy('esso_fecha')->orderBy('esso_hora')->first(['esso_fecha', 'esso_hora']);
        if ($h !== null) {
            return ['estado' => 'confirmada', 'fecha' => (string) $h->esso_fecha, 'hora' => (string) $h->esso_hora, 'origen' => 'historica'];
        }

        // 2) Evidencia JSON nueva.
        try {
            $archivo = $this->leerArchivo($solicitud);
        } catch (RuntimeException) {
            return ['estado' => 'corrupta', 'fecha' => null, 'hora' => null, 'origen' => null];
        }
        $e = $archivo['etapas'][$etapa] ?? null;
        if ($e === null) {
            return ['estado' => 'ausente', 'fecha' => null, 'hora' => null, 'origen' => null];
        }
        if (!self::integra($e) || (int) ($e['solicitud'] ?? 0) !== $solicitud || ($e['etapa'] ?? null) !== $etapa) {
            return ['estado' => 'corrupta', 'fecha' => null, 'hora' => null, 'origen' => null];
        }
        $estado = (string) $e['estado'];
        if ($estado === 'pendiente') {
            $estado = $this->resolver($solicitud, $etapa, $e);
        }
        if ($estado === 'confirmada') {
            $e = $this->leerArchivo($solicitud)['etapas'][$etapa] ?? $e;

            return ['estado' => 'confirmada', 'fecha' => $e['fecha'], 'hora' => $e['hora'], 'origen' => 'nueva'];
        }

        return ['estado' => in_array($estado, ['en_curso', 'ambigua'], true) ? $estado : 'ausente', 'fecha' => null, 'hora' => null, 'origen' => null];
    }

    /**
     * ¿La evidencia de la solicitud es inconsistente (archivo corrupto, entrada alterada, evidencia ambigua)? Nunca se «arregla»
     * ni se reconstruye: bloquea (fail-closed) cualquier nueva autorización hasta una revisión administrativa.
     */
    public function inconsistente(int $solicitud): bool
    {
        try {
            $archivo = $this->repositorio->leer($solicitud);
        } catch (RuntimeException) {
            return true;
        }
        if ($archivo === null) {
            return false;
        }
        if ((int) ($archivo['solicitud_id'] ?? 0) !== $solicitud) {
            return true;
        }
        foreach (($archivo['etapas'] ?? []) as $etapa => $e) {
            if (!is_array($e) || !self::integra($e) || ($e['estado'] ?? '') === 'ambigua' || (int) ($e['solicitud'] ?? 0) !== $solicitud) {
                return true;
            }
        }

        return false;
    }

    /** @throws \Illuminate\Validation\ValidationException */
    public function exigirSinInconsistencias(int $solicitud): void
    {
        if ($this->inconsistente($solicitud)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['solicitud' =>
                'La evidencia de avance de esta solicitud requiere revisión administrativa. Comuníquese con la Coordinación; no se modificará su avance.']);
        }
    }

    public function tiene(int $solicitud, string $etapa): bool
    {
        return $this->estado($solicitud, $etapa)['estado'] === 'confirmada';
    }

    public function momentoDe(int $solicitud, string $etapa): ?Carbon
    {
        $e = $this->estado($solicitud, $etapa);

        return $e['estado'] === 'confirmada' ? $this->momento($e['fecha'], $e['hora']) : null;
    }

    /** @return list<string> etapas confirmadas (históricas o nuevas) */
    public function confirmadas(int $solicitud): array
    {
        return array_values(array_filter(self::ETAPAS, fn ($e) => $this->tiene($solicitud, $e)));
    }

    private function validarEtapa(string $etapa): void
    {
        if (!in_array($etapa, self::ETAPAS, true)) {
            throw new RuntimeException('ETAPA NO ADMITIDA: '.$etapa);
        }
    }

    // ------------------------------------------------------------------------------------------------ escritura

    /**
     * Registra la autorización de una etapa dentro de la transacción de negocio. Idempotente: si ya existe (histórica,
     * nueva confirmada o nueva en la misma transacción) no hace nada. Si el JSON no puede escribirse LANZA la excepción
     * y la transacción completa se revierte.
     */
    public function registrar(int $solicitud, string $etapa): void
    {
        $this->validarEtapa($etapa);

        if (DB::transactionLevel() < 1) {
            DB::transaction(fn () => $this->registrar($solicitud, $etapa));

            return;
        }

        // Serializa por solicitud (la fila queda bloqueada hasta el commit).
        $fila = DB::table('solicitud')->where('soli_id_solicitud', $solicitud)->lockForUpdate()->first(['soli_id_persona']);
        if ($fila === null) {
            throw new RuntimeException('SOLICITUD INEXISTENTE');
        }

        if ($this->estado($solicitud, $etapa)['estado'] === 'confirmada') {
            return;
        }

        // FAIL-CLOSED: una evidencia ambigua o corrupta NO se sustituye por una autorización nueva (desbloquearía el expediente).
        $this->exigirSinInconsistencias($solicitud);

        $ahora = now(Tramites::ZONA);
        $xid = (string) DB::selectOne('select pg_current_xact_id()::text as x')->x;
        $operacion = bin2hex(random_bytes(8));
        $entrada = $this->sellar([
            'solicitud' => $solicitud, 'etapa' => $etapa, 'estado' => 'pendiente',
            'fecha' => $ahora->toDateString(), 'hora' => $ahora->format('H:i:s'),
            'origen' => 'nueva', 'operacion' => $operacion, 'xid' => $xid, 'db_oid' => $this->dbOid(),
            'creada_en' => $ahora->toIso8601String(),
        ]);

        $this->repositorio->bloqueado($solicitud, function () use ($solicitud, $etapa, $entrada, $fila) {
            $archivo = $this->repositorio->leer($solicitud) ?? ['version' => 1, 'solicitud_id' => $solicitud, 'persona_id' => (int) $fila->soli_id_persona, 'etapas' => []];
            $previa = $archivo['etapas'][$etapa] ?? null;
            if ($previa !== null && self::integra($previa) && ($previa['estado'] ?? '') === 'descartada') {
                $archivo['descartes'][] = ['etapa' => $etapa, 'operacion' => $previa['operacion'] ?? null];
            }
            $archivo['etapas'][$etapa] = $entrada;
            $this->repositorio->escribir($solicitud, $archivo);
        });

        self::$propias[$solicitud.':'.$etapa] = $entrada;
        DB::afterCommit(function () use ($solicitud, $etapa, $operacion) {
            unset(self::$propias[$solicitud.':'.$etapa]);
            try {
                $this->transitar($solicitud, $etapa, $operacion, 'confirmada');
            } catch (Throwable $e) {
                // El commit ya ocurrió: la evidencia queda pendiente y se confirma por el testigo en la siguiente lectura.
                report($e);
            }
        });
    }

    /** pendiente → confirmada | descartada (solo si la operación coincide y el estado sigue pendiente). */
    private function transitar(int $solicitud, string $etapa, string $operacion, string $nuevo): bool
    {
        return (bool) $this->repositorio->bloqueado($solicitud, function () use ($solicitud, $etapa, $operacion, $nuevo) {
            $archivo = $this->repositorio->leer($solicitud);
            $e = $archivo['etapas'][$etapa] ?? null;
            if ($e === null || ($e['operacion'] ?? null) !== $operacion || ($e['estado'] ?? '') !== 'pendiente' || !self::integra($e)) {
                return false;
            }
            $e['estado'] = $nuevo;
            $e[$nuevo === 'confirmada' ? 'confirmada_en' : 'descartada_en'] = now(Tramites::ZONA)->toIso8601String();
            $archivo['etapas'][$etapa] = $this->sellar($e);
            $this->repositorio->escribir($solicitud, $archivo);

            return true;
        });
    }

    // ------------------------------------------------------------------------------------------------ recuperación

    /** Resuelve una evidencia pendiente por el testigo de commit de PostgreSQL. @return string confirmada|descartada|en_curso|ambigua */
    private function resolver(int $solicitud, string $etapa, array $e): string
    {
        try {
            if ((string) ($e['db_oid'] ?? '') !== $this->dbOid()) {
                return 'ambigua';   // evidencia de otra base (restauración no coordinada): no se interpreta
            }
            $s = DB::selectOne('select pg_xact_status(?::xid8) as s', [(string) $e['xid']])?->s;
        } catch (Throwable) {
            return 'ambigua';       // xid futuro/ilegible (p. ej. base restaurada): no se interpreta
        }

        return match ($s) {
            'committed' => $this->transitar($solicitud, $etapa, (string) $e['operacion'], 'confirmada') || $this->confirmadaYa($solicitud, $etapa, (string) $e['operacion']) ? 'confirmada' : 'ambigua',
            'aborted' => $this->transitar($solicitud, $etapa, (string) $e['operacion'], 'descartada') ? 'descartada' : 'ambigua',
            'in progress' => 'en_curso',
            default => 'ambigua',
        };
    }

    private function confirmadaYa(int $solicitud, string $etapa, string $operacion): bool
    {
        $e = $this->leerArchivo($solicitud)['etapas'][$etapa] ?? null;

        return $e !== null && ($e['operacion'] ?? null) === $operacion && ($e['estado'] ?? '') === 'confirmada' && self::integra($e);
    }

    /**
     * Recorre las evidencias y resuelve las pendientes. No borra nada.
     *
     * @return array{revisadas:int,confirmadas:int,descartadas:int,en_curso:int,ambiguas:int,corruptas:int,huerfanas:int}
     */
    public function recuperar(bool $aplicar = true): array
    {
        $r = ['revisadas' => 0, 'confirmadas' => 0, 'descartadas' => 0, 'en_curso' => 0, 'ambiguas' => 0, 'corruptas' => 0, 'huerfanas' => 0];
        foreach ($this->repositorio->solicitudes() as $solicitud) {
            $r['revisadas']++;
            try {
                $archivo = $this->repositorio->leer($solicitud);
            } catch (RuntimeException) {
                $r['corruptas']++;
                continue;
            }
            if ((int) ($archivo['solicitud_id'] ?? 0) !== $solicitud) {
                $r['corruptas']++;   // el contenido no corresponde al archivo
                continue;
            }
            if ( !DB::table('solicitud')->where('soli_id_solicitud', $solicitud)->exists()) {
                $r['huerfanas']++;   // evidencia sin solicitud (p. ej. base restaurada a un punto anterior)
                continue;
            }
            foreach (($archivo['etapas'] ?? []) as $etapa => $e) {
                if (!in_array($etapa, self::ETAPAS, true) || !is_array($e)) {
                    continue;
                }
                if (!self::integra($e)) {
                    $r['corruptas']++;
                    continue;
                }
                if (($e['estado'] ?? '') !== 'pendiente') {
                    continue;
                }
                if (!$aplicar) {
                    $r['en_curso']++;
                    continue;
                }
                match ($this->resolver($solicitud, $etapa, $e)) {
                    'confirmada' => $r['confirmadas']++,
                    'descartada' => $r['descartadas']++,
                    'en_curso' => $r['en_curso']++,
                    default => $r['ambiguas']++,
                };
            }
        }

        return $r;
    }

    /** @return list<array{solicitud:int,etapa:string,fecha:string,hora:string}> evidencia JSON confirmada (para exportar a eventos en una reversión). */
    public function confirmadasNuevas(): array
    {
        $salida = [];
        foreach ($this->repositorio->solicitudes() as $solicitud) {
            try {
                $archivo = $this->repositorio->leer($solicitud);
            } catch (RuntimeException) {
                continue;
            }
            foreach (($archivo['etapas'] ?? []) as $etapa => $e) {
                if (is_array($e) && self::integra($e) && ($e['estado'] ?? '') === 'confirmada') {
                    $salida[] = ['solicitud' => (int) $e['solicitud'], 'etapa' => (string) $etapa, 'fecha' => (string) $e['fecha'], 'hora' => (string) $e['hora']];
                }
            }
        }

        return $salida;
    }

    /** Tras restaurar una copia de seguridad: toda evidencia PENDIENTE pasa a «ambigua» (el testigo de commit ya no es fiable). */
    public function marcarPendientesAmbiguas(bool $aplicar = true): int
    {
        $n = 0;
        foreach ($this->repositorio->solicitudes() as $solicitud) {
            try {
                $archivo = $this->repositorio->leer($solicitud);
            } catch (RuntimeException) {
                continue;
            }
            foreach (($archivo['etapas'] ?? []) as $etapa => $e) {
                if (is_array($e) && self::integra($e) && ($e['estado'] ?? '') === 'pendiente') {
                    $n++;
                    if ($aplicar) {
                        $this->repositorio->bloqueado($solicitud, function () use ($solicitud, $etapa, $e) {
                            $archivo = $this->repositorio->leer($solicitud);
                            if (($archivo['etapas'][$etapa]['operacion'] ?? null) === $e['operacion'] && ($archivo['etapas'][$etapa]['estado'] ?? '') === 'pendiente') {
                                $e['estado'] = 'ambigua';
                                $archivo['etapas'][$etapa] = $this->sellar($e);
                                $this->repositorio->escribir($solicitud, $archivo);
                            }
                        });
                    }
                }
            }
        }

        return $n;
    }

    /**
     * REVERSIÓN a la 1.0.7: escribe en ESTADO_SOLICITUD (IDs 1-6, como la versión anterior) las etapas confirmadas solo en JSON,
     * con su fecha y hora ORIGINALES. Solo inserta lo que falta; no modifica ni borra nada.
     *
     * @return array{candidatas:int,insertadas:int,existentes:int,sin_solicitud:int}
     */
    public function exportarAEventos(bool $aplicar = false): array
    {
        $r = ['candidatas' => 0, 'insertadas' => 0, 'existentes' => 0, 'sin_solicitud' => 0];
        foreach ($this->confirmadasNuevas() as $c) {
            $r['candidatas']++;
            if (!DB::table('solicitud')->where('soli_id_solicitud', $c['solicitud'])->exists()) {
                $r['sin_solicitud']++;
                continue;
            }
            if (DB::table('estado_solicitud')->where('esso_id_solicitud', $c['solicitud'])->where('esso_siglas', $c['etapa'])->exists()) {
                $r['existentes']++;
                continue;
            }
            if ($aplicar) {
                $descripcion = (string) config('anfeca_8088.estados_solicitud.'.$c['etapa']);
                $id = DB::table('c_estado_solicitud')->where('ceso_estado_solicitud', $descripcion)->value('ceso_id_c_estado_solicitud');
                if ($id === null) {
                    throw new RuntimeException('El catálogo histórico no contiene «'.$descripcion.'»: no se crea.');
                }
                DB::table('estado_solicitud')->insert([
                    'esso_id_c_estado_solicitud' => $id, 'esso_id_solicitud' => $c['solicitud'], 'esso_descripcion' => mb_substr($descripcion, 0, 55),
                    'esso_siglas' => $c['etapa'], 'esso_fecha' => $c['fecha'], 'esso_hora' => $c['hora'],
                ]);
            }
            $r['insertadas']++;
        }

        return $r;
    }

    /**
     * Diagnóstico de solo lectura del almacenamiento y de la consistencia de la evidencia. NO modifica ni reconstruye nada.
     *
     * @return array{graves:list<string>,avisos:list<string>,resumen:array<string,int>,ubicacion:string}
     */
    public function diagnosticar(int $minutosPendienteViejo = 15): array
    {
        $graves = []; $avisos = [];
        $r = ['archivos' => 0, 'corruptos' => 0, 'huerfanos' => 0, 'pendientes' => 0, 'pendientes_viejas' => 0, 'ambiguas' => 0,
            'descartadas' => 0, 'confirmadas' => 0, 'inconsistentes_relacionales' => 0, 'envios_sin_evidencia' => 0];

        $base = (string) config('anfeca_8088.almacen_privado');
        $real = $base !== '' ? realpath($base) : false;
        if ($real === false) {
            $graves[] = 'El almacén privado no existe o no es accesible: '.$base;
        } else {
            if (!is_writable($real)) {
                $graves[] = 'El almacén privado no es escribible por el usuario de la aplicación.';
            }
            $publico = realpath(public_path());
            if ($publico !== false && str_starts_with($real.'/', rtrim($publico, '/').'/')) {
                $graves[] = 'El almacén privado está dentro de public/: los archivos podrían exponerse.';
            }
            $codigo = realpath(base_path());
            if ($codigo !== false && str_starts_with($real.'/', rtrim($codigo, '/').'/') && !is_link($base) && !is_link(dirname($base))
                && !is_link(storage_path()) && !is_link(storage_path('app'))) {
                $avisos[] = 'El almacén está dentro del directorio de la versión del código y no es un enlace a un volumen compartido: una actualización que sustituya el directorio podría eliminarlo (ver POLITICA_PERSISTENCIA).';
            }
            foreach ([$real, $real.'/etapas'] as $dir) {
                if (is_dir($dir) && (fileperms($dir) & 0007) !== 0) {
                    $graves[] = 'Permisos demasiado abiertos (acceso a «otros») en '.$dir.'; use 0750.';
                }
            }
        }

        foreach ($this->repositorio->solicitudes() as $solicitud) {
            $r['archivos']++;
            try {
                $archivo = $this->repositorio->leer($solicitud);
            } catch (RuntimeException) {
                $r['corruptos']++;
                $graves[] = "Archivo de la solicitud {$solicitud}: corrupto o ilegible (no se interpreta ni se reconstruye).";
                continue;
            }
            if ((int) ($archivo['solicitud_id'] ?? 0) !== $solicitud) {
                $r['corruptos']++;
                $graves[] = "Archivo de la solicitud {$solicitud}: el contenido no corresponde a la solicitud.";
                continue;
            }
            $fila = DB::table('solicitud')->where('soli_id_solicitud', $solicitud)->first(['soli_numero_certificado']);
            if ($fila === null) {
                $r['huerfanos']++;
                $graves[] = "Evidencia de la solicitud {$solicitud} sin solicitud en PostgreSQL (restauración desalineada o pérdida de la base).";
                continue;
            }
            foreach (($archivo['etapas'] ?? []) as $etapa => $e) {
                if (!is_array($e) || !self::integra($e) || (int) ($e['solicitud'] ?? 0) !== $solicitud) {
                    $r['corruptos']++;
                    $graves[] = "Solicitud {$solicitud}, etapa {$etapa}: entrada alterada (huella no coincide).";
                    continue;
                }
                $estado = (string) ($e['estado'] ?? '');
                if ($estado === 'pendiente') {
                    $r['pendientes']++;
                    $antes = Carbon::parse((string) ($e['creada_en'] ?? 'now'));
                    if ($antes->lt(now()->subMinutes($minutosPendienteViejo))) {
                        $r['pendientes_viejas']++;
                        $avisos[] = "Solicitud {$solicitud}, etapa {$etapa}: pendiente desde hace más de {$minutosPendienteViejo} min (ejecute anfeca:etapas recuperar).";
                    }
                } elseif ($estado === 'ambigua') {
                    $r['ambiguas']++;
                    $graves[] = "Solicitud {$solicitud}, etapa {$etapa}: evidencia ambigua (requiere revisión administrativa; bloquea nuevas autorizaciones).";
                } elseif ($estado === 'descartada') {
                    $r['descartadas']++;
                } elseif ($estado === 'confirmada') {
                    $r['confirmadas']++;
                    if ($etapa === 'RF' && blank($fila->soli_numero_certificado)) {
                        $r['inconsistentes_relacionales']++;
                        $graves[] = "Solicitud {$solicitud}: RF confirmada en una solicitud de primera vez.";
                    }
                }
            }
        }

        // Pérdida probable: solicitud ENVIADA creada con la 1.0.8 (BO con el estado 7) sin evidencia de una etapa obligatoria.
        $enviadas = DB::table('solicitud as s')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as b')->whereColumn('b.esso_id_solicitud', 's.soli_id_solicitud')->where('b.esso_siglas', 'BO')->where('b.esso_id_c_estado_solicitud', 7))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as n')->whereColumn('n.esso_id_solicitud', 's.soli_id_solicitud')->where('n.esso_siglas', 'EN'))
            ->get(['s.soli_id_solicitud', 's.soli_numero_certificado']);
        foreach ($enviadas as $f) {
            $faltan = [];
            foreach (array_merge(['FA', 'DP', 'CA'], blank($f->soli_numero_certificado) ? [] : ['RF']) as $etapa) {
                if (!$this->tiene((int) $f->soli_id_solicitud, $etapa)) {
                    $faltan[] = $etapa;
                }
            }
            if ($faltan !== []) {
                $r['envios_sin_evidencia']++;
                $graves[] = 'Solicitud '.$f->soli_id_solicitud.' ENVIADA sin evidencia de '.implode(', ', $faltan).' (pérdida probable de archivos). No se reconstruye ninguna autorización ni fecha.';
            }
        }

        return ['graves' => $graves, 'avisos' => $avisos, 'resumen' => $r, 'ubicacion' => $this->repositorio->descripcion()];
    }
}
