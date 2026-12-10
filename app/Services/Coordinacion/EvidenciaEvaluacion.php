<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Evidencia Excel de una evaluación (Fase 18 · Bloque C). No hay tablas ni columnas nuevas: el archivo y sus metadatos viven en el almacén privado
 * (fuera de public), bajo `evaluaciones/solicitud_<id>/evidencias/` (el nombre original NUNCA forma parte de la ruta). `AlmacenPrivado` (H-20, protegido) solo
 * se USA (ruta/escribir/leer/bloqueado/listar/eliminar); aquí se manejan los binarios.
 *
 * Consistencia evaluación ↔ evidencia (preparación → confirmación → compensación → reconciliación):
 *   1. recibir()   valida en servidor y guarda un TEMPORAL `tmp_<token>.xlsx` + `.json` (usuario, solicitud, SHA-256). Cancelar/abandonar no afecta a ninguna evaluación.
 *   2. preparar()  DENTRO de la transacción de la evaluación (solicitud bloqueada FOR UPDATE): copia el temporal a `ev_<evaluacion>.xlsx` y escribe el metadato `pendiente`
 *                  con el testigo `pg_current_xact_id()`.
 *   3. confirmar() tras el COMMIT: marca `confirmada`, indexa el SHA-256 y retira el temporal. Los indicadores solo cambian cuando la respuesta exitosa llega al cliente.
 *   4. compensar() si la transacción falla: elimina lo preparado (y el temporal se conserva para reintentar).
 *   5. resolver()  reconciliación perezosa (lectura/descarga/reportes): `pendiente` + evaluación existente → confirmar; evaluación inexistente (transacción abortada) → purgar.
 */
final class EvidenciaEvaluacion
{
    public const MENSAJE_OBLIGATORIA = 'Debes cargar el archivo Excel que respalda la evaluación antes de guardar el puntaje';

    private const VIDA_TEMPORAL = 7200;

    /** Gancho de falla SOLO para pruebas (local/testing): 'preparar' (tras copiar, antes del metadato) | 'metadato' (tras el metadato, dentro de la transacción) | 'confirmar'. */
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

    /** ¿Esta modalidad exige evidencia? Solo las que llevan puntuación (primera vez y refrendo numérico). Refrendo por artículo 13/14: no. */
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
     * @throws ValidationException archivo rechazado (código estable en `errors.archivo`)
     */
    public function recibir(Cuenta $usuario, int $solicitud, UploadedFile $archivo): array
    {
        abort_unless($this->consulta->permite($usuario, $solicitud), 404);
        abort_unless($usuario->puedeConsultarSolicitudes(), 403);
        abort_if(DB::table('evaluacion')->where('eval_id_solicitud', $solicitud)->exists(), 409, 'La solicitud ya cuenta con una evaluación registrada.');
        $modelo = app(\App\Services\Anfeca\Tramites::class)->porId($solicitud);
        abort_if($modelo === null || !self::exigida($modelo), 409, 'Esta modalidad de evaluación no lleva evidencia Excel.');
        if (!$archivo->isValid()) {
            throw ValidationException::withMessages(['excel' => ['La carga del archivo no se completó. Inténtalo de nuevo.']]);
        }
        $ruta = (string) $archivo->getRealPath();
        $v = $this->validador->validar($ruta, (string) $archivo->getClientOriginalName());
        if (!$v['ok']) {
            Log::info('evaluacion.evidencia', ['solicitud' => $solicitud, 'resultado' => 'rechazada', 'codigo' => $v['codigo']]);

            throw ValidationException::withMessages(['excel' => [(string) $v['mensaje']]]);
        }
        $sha = hash_file('sha256', $ruta);
        $indice = $this->almacen->leer('evaluaciones/hashes.json') ?? [];
        if (isset($indice[$sha]) && (int) $indice[$sha] !== $solicitud) {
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
        if (preg_match('/^[a-f0-9]{32}$/', $token) && ($m = $this->temporal($solicitud, $token)) !== null && (int) $m['usuario_id'] === (int) $usuario->usua_id_usuario) {
            $this->borrarTemporal($solicitud, $token);
        }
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
                if (is_array($m) && ($m['creado'] ?? 0) < now()->getTimestamp() - self::VIDA_TEMPORAL && preg_match('/tmp_([a-f0-9]{32})\.json$/', $rel, $x)) {
                    $this->borrarTemporal($solicitud, $x[1]);
                }
            }
        } catch (\Throwable) {
        }
    }

    // ---------------------------------------------------------------------------------------------- preparación / confirmación / compensación

    /**
     * Dentro de la transacción de la evaluación. Exige un temporal válido de ESTA solicitud y de ESTA persona usuaria.
     *
     * @return array{token:string, evaluacion:int}
     */
    public function preparar(Cuenta $usuario, int $solicitud, int $evaluacionId, int $puntuacion, ?string $token): array
    {
        $m = is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token) ? $this->temporal($solicitud, $token) : null;
        if ($m === null || (int) $m['usuario_id'] !== (int) $usuario->usua_id_usuario) {
            throw ValidationException::withMessages(['evidencia' => [self::MENSAJE_OBLIGATORIA]]);
        }
        $origen = $this->absoluta($this->dir($solicitud)."/tmp_$token.xlsx");
        if (hash_file('sha256', $origen) !== $m['sha256']) {
            throw ValidationException::withMessages(['evidencia' => ['El archivo cargado cambió o está dañado. Cárguelo de nuevo.']]);
        }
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
    }

    /** Tras el COMMIT: confirma la evidencia, indexa el SHA-256 y retira el temporal. Idempotente. */
    public function confirmar(int $solicitud, int $evaluacionId): void
    {
        $rel = $this->dir($solicitud)."/ev_$evaluacionId";
        $m = $this->almacen->leer("$rel.json");
        if (!is_array($m)) {
            return;
        }
        if (($m['estado'] ?? '') !== 'confirmada') {
            self::falla('confirmar');
            $m['estado'] = 'confirmada';
            $m['confirmado'] = now()->toIso8601String();
            $token = (string) ($m['token'] ?? '');
            unset($m['token']);
            $this->almacen->escribir("$rel.json", $m);
            $this->almacen->bloqueado('evaluaciones/hashes.json', function () use ($m, $solicitud) {
                $i = $this->almacen->leer('evaluaciones/hashes.json') ?? [];
                $i[(string) $m['sha256']] = $solicitud;
                $this->almacen->escribir('evaluaciones/hashes.json', $i);
            });
            if (preg_match('/^[a-f0-9]{32}$/', $token)) {
                $this->borrarTemporal($solicitud, $token);
            }
        }
    }

    /** Compensación: la transacción falló; se elimina lo preparado para esa evaluación (el temporal se conserva para reintentar). */
    public function compensar(int $solicitud, ?int $evaluacionId): void
    {
        if ($evaluacionId === null) {
            return;
        }
        if (DB::table('evaluacion')->where('eval_id_evaluacion', $evaluacionId)->exists()) {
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
        @unlink($this->absoluta("$rel.xlsx"));   // también cuando solo se alcanzó a copiar el binario (sin metadato)
        try {
            $this->almacen->eliminar("$rel.json");
        } catch (\Throwable) {
        }
    }

    /** Reconciliación perezosa de la evidencia de una solicitud. */
    public function resolver(int $solicitud): void
    {
        try {
            foreach ($this->almacen->listar($this->dir($solicitud), 'ev_*.json') as $rel) {
                $m = $this->almacen->leer($rel);
                if (!is_array($m) || ($m['estado'] ?? '') !== 'pendiente') {
                    continue;
                }
                $id = (int) ($m['evaluacion'] ?? 0);
                if (DB::table('evaluacion')->where('eval_id_evaluacion', $id)->where('eval_id_solicitud', $solicitud)->exists()) {
                    $this->confirmar($solicitud, $id);
                } elseif (($est = DB::selectOne('select pg_xact_status(?::xid8) as e', [(string) ($m['xid'] ?? '0')])->e ?? null) !== 'in progress') {
                    Log::warning('evaluacion.evidencia', ['solicitud' => $solicitud, 'accion' => 'reconciliar', 'resultado' => 'purga', 'xid' => $est]);
                    $this->compensar($solicitud, $id);
                }
            }
        } catch (\Throwable) {
            // Sin almacén no se afirma nada: la evidencia se informa como no disponible.
        }
    }

    // ---------------------------------------------------------------------------------------------- consulta y descarga

    /**
     * @return array{estado:string, etiqueta:string, nombre:?string, tamano:?int, sha256:?string, cargado:?string}
     *   estado: registrada | pendiente | historica_sin_evidencia | no_aplica
     */
    public function situacion(int $solicitud, bool $requiere, ?int $evaluacionId): array
    {
        $v = fn (string $e, string $t, ?array $m = null) => ['estado' => $e, 'etiqueta' => $t, 'nombre' => $m['nombre'] ?? null, 'tamano' => $m['tamano'] ?? null, 'sha256' => $m['sha256'] ?? null, 'cargado' => $m['cargado'] ?? null];
        if (!$requiere) {
            return $v('no_aplica', 'No aplica');
        }
        if ($evaluacionId === null) {
            return $v('pendiente', 'Pendiente');
        }
        $m = $this->metadatos($solicitud, $evaluacionId);

        return $m !== null ? $v('registrada', 'Evidencia registrada', $m) : $v('historica_sin_evidencia', 'Evaluación histórica sin evidencia Excel');
    }

    /** Metadatos de la evidencia CONFIRMADA de una evaluación (null si no existe). */
    public function metadatos(int $solicitud, int $evaluacionId): ?array
    {
        $this->resolver($solicitud);
        try {
            $m = $this->almacen->leer($this->dir($solicitud)."/ev_$evaluacionId.json");
        } catch (\Throwable) {
            return null;
        }

        return is_array($m) && ($m['estado'] ?? '') === 'confirmada' && is_file($this->absoluta($this->dir($solicitud)."/ev_$evaluacionId.xlsx")) ? $m : null;
    }

    /** @return array{ruta:string, nombre:string}|null ruta absoluta SOLO para la descarga autenticada y autorizada. */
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
