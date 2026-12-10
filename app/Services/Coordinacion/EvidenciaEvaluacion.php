<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Evidencia Excel de una evaluación (Fase 18 / 18.1 · Bloque C). Sin tablas ni columnas nuevas: archivo y metadatos en el almacén privado, bajo
 * `evaluaciones/solicitud_<id>/evidencias/` (el nombre original NUNCA forma parte de la ruta). `AlmacenPrivado` (H-20, protegido) solo se USA.
 *
 * La evaluación con puntuación y su evidencia son UNA operación funcional: la evaluación solo está CONCLUIDA cuando la evidencia está CONFIRMADA e íntegra.
 *   1. recibir()     valida en servidor y guarda un TEMPORAL (`tmp_<token>.xlsx|json`: usuario de la sesión, solicitud, SHA-256).
 *   2. preparar()    DENTRO de la transacción de la evaluación (solicitud bloqueada FOR UPDATE): revalida el archivo, RESERVA su SHA-256 bajo un bloqueo consultivo de
 *                    PostgreSQL por huella (protege también solicitudes DIFERENTES), copia el binario y escribe el metadato «pendiente» con el testigo de la transacción.
 *   3. confirmar()   tras el COMMIT: verifica la integridad (SHA-256, tamaño), marca «confirmada», finaliza la reserva y retira el temporal. Si falla, la evaluación NO
 *                    se informa como concluida: queda «pendiente de confirmación» y se reintenta con reconciliar().
 *   4. compensar()   si la transacción falla: elimina lo preparado y libera la reserva (el temporal se conserva para reintentar).
 *   5. reconciliar() ÚNICA ruta de recuperación (escritura): pendiente + evaluación existente → completa la confirmación (re-copiando desde el temporal si el definitivo se dañó);
 *                    transacción abortada → purga. Las CONSULTAS (Evaluaciones, Reportes, descargas) son de SOLO LECTURA: nunca reconcilian.
 */
final class EvidenciaEvaluacion
{
    public const MENSAJE_OBLIGATORIA = 'Debes cargar el archivo Excel que respalda la evaluación antes de guardar el puntaje';

    public const CONCLUIDAS = ['registrada', 'historica_sin_evidencia', 'no_aplica'];

    private const VIDA_TEMPORAL = 7200;

    private const INDICE = 'evaluaciones/hashes.json';

    private const CORTE = 'evaluaciones/corte.json';

    /** Gancho de falla SOLO para pruebas (local/testing): 'preparar' | 'metadato' | 'indice' | 'confirmar' | 'confirmar_siempre'. */
    public static ?string $fallaPrueba = null;

    private static function falla(string $punto): void
    {
        if (self::$fallaPrueba === $punto && app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('falla_de_prueba:'.$punto);
        }
    }

    public function __construct(
        private readonly AlmacenPrivado $almacen,
        private readonly ValidadorExcelEvidencia $validador,
        private readonly ConsultaSolicitudes $consulta,
    ) {
    }

    /** ¿Esta modalidad exige evidencia? Solo las que llevan puntuación. Refrendo por artículo 13/14: no. */
    public static function exigida(\App\Services\Anfeca\SolicitudVista $modelo): bool
    {
        return EvaluacionNumerica::requierePuntuacion($modelo);
    }

    private function dir(int $solicitud): string
    {
        return "evaluaciones/solicitud_{$solicitud}/evidencias";
    }

    private function absoluta(string $rel): string
    {
        return $this->almacen->ruta($rel);
    }

    private function asegurar(string $directorio): void
    {
        if (!is_dir($directorio) && !@mkdir($directorio, 0750, true) && !is_dir($directorio)) {
            throw new \RuntimeException('almacen_no_disponible');
        }
    }

    // ---------------------------------------------------------------------------------------------- recepción (temporal)

    /**
     * Valida y guarda el archivo como TEMPORAL. @return array{token:string,nombre:string,tamano:int,sha256:string}
     *
     * @throws ValidationException archivo rechazado
     */
    public function recibir(Cuenta $usuario, int $solicitud, UploadedFile $archivo): array
    {
        abort_unless($this->consulta->permite($usuario, $solicitud), 404);
        abort_unless($usuario->puedeConsultarSolicitudes(), 403);
        abort_if(DB::table('evaluacion')->where('eval_id_solicitud', $solicitud)->exists(), 409, 'La solicitud ya cuenta con una evaluación registrada.');
        $modelo = app(\App\Services\Anfeca\Tramites::class)->porId($solicitud);
        abort_if($modelo === null || !self::exigida($modelo), 409, 'Esta modalidad de evaluación no lleva evidencia Excel.');
        if (!$archivo->isValid()) {
            // upload_max_filesize / post_max_size de PHP (y los límites de Apache) mandan sobre el límite configurable de la aplicación; la aplicación NO los modifica.
            $porTamano = in_array($archivo->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

            throw ValidationException::withMessages(['excel' => [$porTamano ? 'El archivo excede el tamaño que permite el servidor ('.ini_get('upload_max_filesize').'). Solicite a la administración técnica revisar los límites de carga.' : 'La carga del archivo no se completó. Inténtalo de nuevo.']]);
        }
        $ruta = (string) $archivo->getRealPath();
        $v = $this->validador->validar($ruta, (string) $archivo->getClientOriginalName());
        if (!$v['ok']) {
            Log::info('evaluacion.evidencia', ['solicitud' => $solicitud, 'resultado' => 'rechazada', 'codigo' => $v['codigo']]);

            throw ValidationException::withMessages(['excel' => [(string) $v['mensaje']]]);
        }
        $sha = hash_file('sha256', $ruta);
        // Aviso temprano (la garantía definitiva es la reserva transaccional de preparar()).
        if (($otro = $this->huellaEnOtroFolio($sha, $solicitud)) !== null) {
            throw ValidationException::withMessages(['excel' => ['El archivo ya respalda la evaluación de otro folio. Cargue el archivo que corresponde a este folio.']]);
        }
        $this->purgarTemporalesVencidos($solicitud);
        $token = bin2hex(random_bytes(16));
        $dir = $this->absoluta($this->dir($solicitud));
        $this->asegurar($dir);
        $destino = "$dir/tmp_$token.xlsx";
        if (!@copy($ruta, $destino)) {
            throw new \RuntimeException('almacen_no_disponible');
        }
        @chmod($destino, 0640);
        $nombre = ValidadorExcelEvidencia::normalizarNombre((string) $archivo->getClientOriginalName());
        $this->almacen->escribir($this->dir($solicitud)."/tmp_$token.json", ['estado' => 'temporal', 'solicitud' => $solicitud, 'usuario_id' => (int) $usuario->usua_id_usuario, 'nombre' => $nombre,
            'tamano' => (int) filesize($destino), 'sha256' => $sha, 'creado' => now()->getTimestamp()]);

        return ['token' => $token, 'nombre' => $nombre, 'tamano' => (int) filesize($destino), 'sha256' => $sha];
    }

    public function cancelar(Cuenta $usuario, int $solicitud, string $token): void
    {
        abort_unless($this->consulta->permite($usuario, $solicitud), 404);
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return;
        }
        // Mismo bloqueo que preparar(): una cancelación simultánea no deja un archivo a medio usar.
        $this->almacen->bloqueado($this->dir($solicitud)."/tmp_$token.json", function () use ($usuario, $solicitud, $token) {
            if (($m = $this->temporal($solicitud, $token)) !== null && (int) $m['usuario_id'] === (int) $usuario->usua_id_usuario && !$this->tokenEnUso($solicitud, $token)) {
                $this->borrarTemporal($solicitud, $token);
            }
        });
    }

    private function tokenEnUso(int $solicitud, string $token): bool
    {
        try {
            foreach ($this->almacen->listar($this->dir($solicitud), 'ev_*.json') as $rel) {
                $m = $this->almacen->leer($rel);
                if (is_array($m) && ($m['token'] ?? null) === $token && ($m['estado'] ?? '') === 'pendiente') {
                    return true;
                }
            }
        } catch (\Throwable) {
        }

        return false;
    }

    private function temporal(int $solicitud, string $token): ?array
    {
        try {
            $m = $this->almacen->leer($this->dir($solicitud)."/tmp_$token.json");
        } catch (\Throwable) {
            return null;
        }

        return is_array($m) && ($m['solicitud'] ?? null) === $solicitud && is_file($this->absoluta($this->dir($solicitud)."/tmp_$token.xlsx")) ? $m : null;
    }

    private function borrarTemporal(int $solicitud, string $token): void
    {
        @unlink($this->absoluta($this->dir($solicitud)."/tmp_$token.xlsx"));
        try {
            $this->almacen->eliminar($this->dir($solicitud)."/tmp_$token.json");
        } catch (\Throwable) {
        }
    }

    private function purgarTemporalesVencidos(int $solicitud): void
    {
        try {
            foreach ($this->almacen->listar($this->dir($solicitud), 'tmp_*.json') as $rel) {
                $m = $this->almacen->leer($rel);
                if (is_array($m) && ($m['creado'] ?? 0) < now()->getTimestamp() - self::VIDA_TEMPORAL && preg_match('/tmp_([a-f0-9]{32})\.json$/', $rel, $x) && !$this->tokenEnUso($solicitud, $x[1])) {
                    $this->borrarTemporal($solicitud, $x[1]);
                }
            }
        } catch (\Throwable) {
        }
    }

    // ---------------------------------------------------------------------------------------------- reserva de huella (SHA-256)

    /** @return ?int folio que ya respalda ese archivo con una reserva/confirmación VIGENTE (evaluación existente); null si está libre o la reserva está abandonada. */
    private function huellaEnOtroFolio(string $sha, int $solicitud): ?int
    {
        $i = $this->almacen->leer(self::INDICE) ?? [];
        $e = $i[$sha] ?? null;
        if ($e === null) {
            return null;
        }
        $sol = is_array($e) ? (int) ($e['solicitud'] ?? 0) : (int) $e;
        if ($sol === $solicitud || $sol === 0) {
            return null;
        }
        $eval = is_array($e) ? (int) ($e['evaluacion'] ?? 0) : 0;
        if ($eval > 0 && !DB::table('evaluacion')->where('eval_id_evaluacion', $eval)->exists()) {
            return null;   // reserva ABANDONADA (transacción abortada): no bloquea un archivo legítimo
        }

        return $sol;
    }

    private function reservar(string $sha, int $solicitud, int $evaluacionId): void
    {
        // Bloqueo consultivo transaccional por huella: serializa a TODAS las solicitudes que usen el mismo archivo hasta su COMMIT/ROLLBACK.
        DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:evidencia-sha:'||?))", [$sha]);
        if ($this->huellaEnOtroFolio($sha, $solicitud) !== null) {
            throw ValidationException::withMessages(['excel' => ['El archivo ya respalda la evaluación de otro folio. Cargue el archivo que corresponde a este folio.']]);
        }
        self::falla('indice');
        $this->almacen->bloqueado(self::INDICE, function () use ($sha, $solicitud, $evaluacionId) {
            $i = $this->almacen->leer(self::INDICE) ?? [];
            $i[$sha] = ['solicitud' => $solicitud, 'evaluacion' => $evaluacionId, 'estado' => 'reservada', 'ts' => now()->getTimestamp()];
            $this->almacen->escribir(self::INDICE, $i);
        });
    }

    private function liberarReserva(string $sha, int $evaluacionId): void
    {
        try {
            $this->almacen->bloqueado(self::INDICE, function () use ($sha, $evaluacionId) {
                $i = $this->almacen->leer(self::INDICE) ?? [];
                if (is_array($i[$sha] ?? null) && (int) ($i[$sha]['evaluacion'] ?? 0) === $evaluacionId) {
                    unset($i[$sha]);
                    $this->almacen->escribir(self::INDICE, $i);
                }
            });
        } catch (\Throwable) {
        }
    }

    private function corte(): ?int
    {
        try {
            $c = $this->almacen->leer(self::CORTE);

            return is_array($c) && isset($c['primera_evaluacion']) ? (int) $c['primera_evaluacion'] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Marca (una sola vez) a partir de qué evaluación existe el requisito: las anteriores son HISTÓRICAS y no se tocan. */
    private function fijarCorte(int $evaluacionId): void
    {
        $this->almacen->bloqueado(self::CORTE, function () use ($evaluacionId) {
            $c = $this->almacen->leer(self::CORTE);
            if (!is_array($c) || !isset($c['primera_evaluacion'])) {
                $this->almacen->escribir(self::CORTE, ['primera_evaluacion' => $evaluacionId, 'fijado' => now()->toIso8601String()]);
            }
        });
    }

    // ---------------------------------------------------------------------------------------------- preparación / confirmación / compensación

    /** Dentro de la transacción de la evaluación. @return array{token:string, evaluacion:int} */
    public function preparar(Cuenta $usuario, int $solicitud, int $evaluacionId, int $puntuacion, ?string $token): array
    {
        $rutaTemp = is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token) ? $this->dir($solicitud)."/tmp_$token.json" : null;
        if ($rutaTemp === null) {
            throw ValidationException::withMessages(['evidencia' => [self::MENSAJE_OBLIGATORIA]]);
        }

        return $this->almacen->bloqueado($rutaTemp, function () use ($usuario, $solicitud, $evaluacionId, $puntuacion, $token) {
            $m = $this->temporal($solicitud, $token);
            if ($m === null || (int) $m['usuario_id'] !== (int) $usuario->usua_id_usuario) {
                throw ValidationException::withMessages(['evidencia' => [self::MENSAJE_OBLIGATORIA]]);
            }
            if (($m['creado'] ?? 0) < now()->getTimestamp() - self::VIDA_TEMPORAL) {
                throw ValidationException::withMessages(['evidencia' => ['El archivo cargado venció. Cárguelo de nuevo.']]);
            }
            $origen = $this->absoluta($this->dir($solicitud)."/tmp_$token.xlsx");
            // Revalidación AL GUARDAR (no solo al cargar): integridad y estructura del archivo que realmente se va a conservar.
            if (hash_file('sha256', $origen) !== $m['sha256'] || !$this->validador->validar($origen, (string) $m['nombre'])['ok']) {
                throw ValidationException::withMessages(['evidencia' => ['El archivo cargado cambió o está dañado. Cárguelo de nuevo.']]);
            }
            $this->fijarCorte($evaluacionId);
            $this->reservar((string) $m['sha256'], $solicitud, $evaluacionId);
            $rel = $this->dir($solicitud)."/ev_$evaluacionId";
            if (!@copy($origen, $this->absoluta("$rel.xlsx"))) {
                throw new \RuntimeException('almacen_no_disponible');
            }
            @chmod($this->absoluta("$rel.xlsx"), 0640);
            self::falla('preparar');
            $xid = (string) (DB::selectOne('select pg_current_xact_id()::text as x')->x ?? '');
            $this->almacen->escribir("$rel.json", ['estado' => 'pendiente', 'version' => 1, 'solicitud' => $solicitud, 'evaluacion' => $evaluacionId, 'xid' => $xid, 'nombre' => $m['nombre'],
                'tamano' => $m['tamano'], 'sha256' => $m['sha256'], 'usuario_id' => (int) $usuario->usua_id_usuario, 'puntuacion' => $puntuacion, 'cargado' => now()->toIso8601String(), 'token' => $token]);
            self::falla('metadato');

            return ['token' => $token, 'evaluacion' => $evaluacionId];
        });
    }

    /**
     * Tras el COMMIT. Completa la confirmación o LANZA (la evaluación queda «pendiente de confirmación»: no concluida). Idempotente.
     *
     * @throws \RuntimeException si la evidencia no puede confirmarse (el definitivo falta o se dañó y no hay temporal íntegro, o falla la escritura)
     */
    public function confirmar(int $solicitud, int $evaluacionId): void
    {
        $rel = $this->dir($solicitud)."/ev_$evaluacionId";
        $m = $this->almacen->leer("$rel.json");
        if (!is_array($m)) {
            throw new \RuntimeException('evidencia_sin_metadatos');
        }
        if (($m['estado'] ?? '') === 'confirmada') {
            return;
        }
        self::falla('confirmar');
        if (self::$fallaPrueba === 'muerte' && app()->environment(['local', 'testing']) && function_exists('posix_kill')) {
            posix_kill(getmypid(), 9);   // SOLO pruebas: simula la interrupción inesperada de PHP tras el COMMIT
        }
        if (self::$fallaPrueba === 'confirmar_siempre' && app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('falla_de_prueba:confirmar_siempre');
        }
        $def = $this->absoluta("$rel.xlsx");
        if (!is_file($def) || hash_file('sha256', $def) !== $m['sha256']) {
            // el definitivo falta o se dañó: se RE-COPIA desde el temporal solo si este conserva el SHA-256 correcto
            $token = (string) ($m['token'] ?? '');
            $tmp = preg_match('/^[a-f0-9]{32}$/', $token) ? $this->absoluta($this->dir($solicitud)."/tmp_$token.xlsx") : '';
            if ($tmp === '' || !is_file($tmp) || hash_file('sha256', $tmp) !== $m['sha256'] || !@copy($tmp, $def)) {
                throw new \RuntimeException('evidencia_no_recuperable');
            }
            @chmod($def, 0640);
        }
        if ((int) filesize($def) !== (int) $m['tamano']) {
            throw new \RuntimeException('evidencia_tamano_distinto');
        }
        $token = (string) ($m['token'] ?? '');
        $m['estado'] = 'confirmada';
        $m['confirmado'] = now()->toIso8601String();
        unset($m['token']);
        $this->almacen->bloqueado(self::INDICE, function () use ($m, $solicitud, $evaluacionId) {
            $i = $this->almacen->leer(self::INDICE) ?? [];
            $i[(string) $m['sha256']] = ['solicitud' => $solicitud, 'evaluacion' => $evaluacionId, 'estado' => 'confirmada', 'ts' => now()->getTimestamp()];
            $this->almacen->escribir(self::INDICE, $i);
        });
        $this->almacen->escribir("$rel.json", $m);   // el metadato «confirmada» es lo ÚLTIMO: solo entonces la evaluación se considera concluida
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            $this->borrarTemporal($solicitud, $token);
        }
    }

    /** Compensación: la transacción falló; se elimina lo preparado y se libera la reserva (el temporal se conserva para reintentar). */
    public function compensar(int $solicitud, ?int $evaluacionId): void
    {
        if ($evaluacionId === null || DB::table('evaluacion')->where('eval_id_evaluacion', $evaluacionId)->exists()) {
            return;   // la evaluación SÍ se confirmó: su evidencia nunca se toca aquí
        }
        $rel = $this->dir($solicitud)."/ev_$evaluacionId";
        $m = null;
        try {
            $m = $this->almacen->leer("$rel.json");
        } catch (\Throwable) {
        }
        if (is_array($m) && ($m['estado'] ?? '') === 'confirmada') {
            return;
        }
        @unlink($this->absoluta("$rel.xlsx"));
        try {
            $this->almacen->eliminar("$rel.json");
        } catch (\Throwable) {
        }
        $i = null;
        try {
            $i = $this->almacen->leer(self::INDICE) ?? [];
        } catch (\Throwable) {
        }
        foreach ((array) $i as $sha => $e) {
            if (is_array($e) && (int) ($e['evaluacion'] ?? 0) === $evaluacionId && ($e['estado'] ?? '') === 'reservada') {
                $this->liberarReserva((string) $sha, $evaluacionId);
            }
        }
    }

    /**
     * RECONCILIACIÓN (escritura; única vía de recuperación). @return string estado resultante: registrada | pendiente | inconsistente | purgada | sin_evidencia
     */
    public function reconciliar(int $solicitud): string
    {
        $resultado = 'sin_evidencia';
        try {
            foreach ($this->almacen->listar($this->dir($solicitud), 'ev_*.json') as $rel) {
                $m = $this->almacen->leer($rel);
                if (!is_array($m) || ($m['estado'] ?? '') !== 'pendiente') {
                    continue;
                }
                $id = (int) ($m['evaluacion'] ?? 0);
                if (DB::table('evaluacion')->where('eval_id_evaluacion', $id)->where('eval_id_solicitud', $solicitud)->exists()) {
                    try {
                        $this->confirmar($solicitud, $id);
                        $resultado = 'registrada';
                    } catch (\Throwable $e) {
                        Log::warning('evaluacion.evidencia', ['solicitud' => $solicitud, 'accion' => 'reconciliar', 'resultado' => 'inconsistente', 'motivo' => $e->getMessage()]);
                        $resultado = 'inconsistente';
                    }
                } else {
                    $est = DB::selectOne('select pg_xact_status(?::xid8) as e', [(string) ($m['xid'] ?? '0')])->e ?? null;
                    if ($est === 'aborted') {   // solo un ROLLBACK inequívoco autoriza la purga (en curso, confirmada o desconocida: no se toca)
                        Log::warning('evaluacion.evidencia', ['solicitud' => $solicitud, 'accion' => 'reconciliar', 'resultado' => 'purga', 'xid' => $est]);
                        $this->compensar($solicitud, $id);
                        $resultado = 'purgada';
                    } else {
                        $resultado = 'pendiente';
                    }
                }
            }
        } catch (\Throwable) {
            return 'inconsistente';
        }

        return $resultado;
    }

    // ---------------------------------------------------------------------------------------------- consulta (SOLO LECTURA)

    /**
     * Situación de la evidencia SIN efectos secundarios (nunca reconcilia ni borra).
     *
     * @return array{estado:string, etiqueta:string, nombre:?string, tamano:?int, sha256:?string, cargado:?string, concluida:bool}
     *   estado: registrada | pendiente (sin evaluación) | pendiente_confirmacion | inconsistente | no_disponible | historica_sin_evidencia | no_aplica
     */
    public function situacion(int $solicitud, bool $requiere, ?int $evaluacionId): array
    {
        $v = fn (string $e, string $t, ?array $m = null) => ['estado' => $e, 'etiqueta' => $t, 'nombre' => $m['nombre'] ?? null, 'tamano' => $m['tamano'] ?? null, 'sha256' => $m['sha256'] ?? null,
            'cargado' => $m['cargado'] ?? null, 'concluida' => in_array($e, self::CONCLUIDAS, true)];
        if (!$requiere) {
            return $v('no_aplica', 'No aplica');
        }
        if ($evaluacionId === null) {
            return $v('pendiente', 'Pendiente');
        }
        try {
            $m = $this->almacen->leer($this->dir($solicitud)."/ev_$evaluacionId.json");
        } catch (\Throwable) {
            return $v('no_disponible', 'Evidencia no disponible');
        }
        if (is_array($m)) {
            if (($m['estado'] ?? '') === 'pendiente') {
                return $v('pendiente_confirmacion', 'Evidencia pendiente de confirmación', $m);
            }
            $f = $this->absoluta($this->dir($solicitud)."/ev_$evaluacionId.xlsx");

            return is_file($f) && (int) filesize($f) === (int) ($m['tamano'] ?? -1) ? $v('registrada', 'Evidencia registrada', $m) : $v('inconsistente', 'Evidencia inconsistente', $m);
        }
        $corte = $this->corte();

        return $corte === null || $evaluacionId < $corte ? $v('historica_sin_evidencia', 'Evaluación histórica sin evidencia Excel') : $v('no_disponible', 'Evidencia no disponible');
    }

    /**
     * Evaluaciones NUEVAS (con puntuación) cuya evidencia aún no está confirmada e íntegra: evaluación => estado. Es la base común de Evaluaciones, indicadores y Reportes para NO mostrar
     * como concluida una evaluación con evidencia pendiente, inconsistente o no disponible. Solo lectura.
     *
     * @return array<int,string> clave = eval_id_evaluacion
     */
    public function noConcluidas(): array
    {
        $corte = $this->corte();
        if ($corte === null) {
            return [];
        }
        $r = [];
        foreach (DB::table('evaluacion')->where('eval_id_evaluacion', '>=', $corte)->whereNotNull('eval_puntuacion')->get(['eval_id_evaluacion as id', 'eval_id_solicitud as s']) as $e) {
            $s = $this->situacion((int) $e->s, true, (int) $e->id);
            if (!$s['concluida']) {
                $r[(int) $e->id] = $s['estado'];
            }
        }

        return $r;
    }

    /** Metadatos de la evidencia CONFIRMADA de una evaluación (null si no existe). SOLO LECTURA. */
    public function metadatos(int $solicitud, int $evaluacionId): ?array
    {
        try {
            $m = $this->almacen->leer($this->dir($solicitud)."/ev_$evaluacionId.json");
        } catch (\Throwable) {
            return null;
        }

        return is_array($m) && ($m['estado'] ?? '') === 'confirmada' && is_file($this->absoluta($this->dir($solicitud)."/ev_$evaluacionId.xlsx")) ? $m : null;
    }

    /** @return array{ruta:string, nombre:string}|null ruta absoluta SOLO para la descarga autenticada y autorizada; verifica la integridad antes. */
    public function paraDescarga(Cuenta $usuario, int $solicitud): ?array
    {
        abort_unless($this->consulta->permite($usuario, $solicitud) && $usuario->puedeConsultarExpedientes(), 404);
        $e = DB::table('evaluacion')->where('eval_id_solicitud', $solicitud)->orderBy('eval_id_evaluacion')->value('eval_id_evaluacion');
        $m = $e === null ? null : $this->metadatos($solicitud, (int) $e);
        if ($m === null) {
            return null;
        }
        $ruta = $this->absoluta($this->dir($solicitud).'/ev_'.(int) $e.'.xlsx');

        return hash_file('sha256', $ruta) === $m['sha256'] ? ['ruta' => $ruta, 'nombre' => (string) $m['nombre']] : null;
    }
}
