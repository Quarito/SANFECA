<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Notifications\EnlaceRecuperacionAdmin;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Recuperación WEB de una cuenta administrativa EXISTENTE (ANFECA 1.1.1 · Escenario C). Sin Artisan, sin SQL y sin archivos instalados a mano: las autorizaciones individuales
 * firmadas por la institución (raíz original) viajan incorporadas en el TAR (`config/anfeca_institucional.php: recuperaciones_cuenta_b64`) y la persona autorizada completa el
 * procedimiento desde el navegador.
 *
 * Cadena de confianza y controles (todos con denegación por defecto):
 *   · firma RSA-SHA256 con la llave pública institucional (en producción, además, huella DER fijada = PoliticaAltaAdmin::RAIZ) · estructura y finalidad exclusiva · origen HTTPS ·
 *     vigencia · revocaciones (autorización y cuenta) · identidad (correo por KDF) · IDENTIDAD REAL de la cuenta al ejecutar (usuario, persona, rol admin, privilegio
 *     `admin_tecnico`, identificador, buzón registrado, persona activa, cuenta habilitada: nunca se asume que un respaldo siga vigente).
 *   · liga de un solo uso (solo su hash; 30 min; 1/min y 5/h), respuesta pública neutra, concurrencia serializada, consumo con testigo de transacción.
 *   · NO sustituye autorizaciones existentes, NO reactiva cuentas inactivas ni revocadas, NO reabre cierres de la activación inicial, NO crea personas, cuentas, roles ni privilegios.
 * Consistencia PostgreSQL ↔ almacén privado: el intento (testigo `pg_current_xact_id`) y el vínculo se escriben dentro de la transacción; un intento abortado se resguarda y no
 * bloquea una recuperación legítima; uno confirmado cuenta como consumido aunque falle la marca posterior.
 */
final class RecuperacionCuentaAdmin
{
    public const DIRECTORIO = 'admin_recuperacion_cuenta';

    private const MAX_POR_HORA = 5;

    private const SEGUNDOS_ENTRE_ENLACES = 60;

    private const MINUTOS_ENLACE = 30;

    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    // ------------------------------------------------------------------------------------------------ autorizaciones incorporadas

    /** @return list<array{doc: array, p: array}> autorizaciones incorporadas, con firma, estructura, origen y vigencia VÁLIDOS. */
    public function autorizaciones(): array
    {
        $pem = AutorizacionTecnica::llavePublica();
        if ($pem === null) {
            return [];
        }
        $produccion = app()->environment('production');
        if ($produccion && !hash_equals(PoliticaAltaAdmin::RAIZ, PoliticaAltaAdmin::huellaPublica($pem) ?? '')) {
            return [];   // en producción solo la raíz institucional original (huella fijada) puede firmar
        }
        $b64 = (string) config('anfeca_institucional.recuperaciones_cuenta_b64');
        if ($b64 === '' && app()->environment(['local', 'testing'])) {
            $b64 = (string) env('ANFECA_RECUPERACIONES_CUENTA_LAB_B64');   // SOLO laboratorio: en cualquier otro ambiente únicamente cuenta lo incorporado en el paquete
        }
        $lista = json_decode((string) base64_decode($b64, true), true, 16);
        if (!is_array($lista) || !array_is_list($lista) || count($lista) > 20) {
            return [];
        }
        $ahora = now()->getTimestamp();
        $r = [];
        foreach ($lista as $doc) {
            $p = is_array($doc) && count($doc) === 2 ? AutorizacionInicialAdmin::payloadFirmado($doc, $pem) : null;
            if ($p === null || !AutorizacionRecuperacionCuenta::valida($p) || !AutorizacionRecuperacionCuenta::vigente($p, $ahora)
                || !AutorizacionInicialAdmin::origenCoincide($p, (string) config('app.url'))
                || ($produccion && ($p['origen'] !== ['hosts' => [PoliticaAltaAdmin::HOST], 'puertos' => [443]] || config('app.url') !== PoliticaAltaAdmin::ORIGEN))) {
                continue;
            }
            $r[$p['id']] = ['doc' => $doc, 'p' => $p];
        }

        return array_values($r);
    }

    /** ¿La pantalla está realmente habilitada? (al menos una autorización válida incorporada). No revela identidades. */
    public function habilitada(): bool
    {
        return $this->autorizaciones() !== [];
    }

    private function huella(array $p): string
    {
        return hash('sha256', AutorizacionInicialAdmin::canonico($p));
    }

    private function ruta(array $p, string $archivo): string
    {
        return self::DIRECTORIO.'/'.$p['id'].'/'.$archivo;
    }

    /** @return ?array{doc: array, p: array} autorización incorporada cuya identidad (KDF del correo) coincide. */
    private function autorizacionDe(string $correo): ?array
    {
        $c = [];
        foreach ($this->autorizaciones() as $a) {
            if (AutorizacionInicialAdmin::identidadCoincide($a['p'], $correo)) {
                $c[] = $a;
            }
        }

        return count($c) === 1 ? $c[0] : null;   // ambigüedad → no se elige
    }

    /** ¿La autorización de este correo exige confirmar CURP y RFC? (solo se consulta con una liga vigente). */
    public function requierePersona(string $correo): bool
    {
        $a = $this->autorizacionDe(AutorizacionInicialAdmin::normalizarCorreo($correo));

        return $a !== null && isset($a['p']['persona_kdf']);
    }

    // ------------------------------------------------------------------------------------------------ identidad real de la cuenta

    /** @return Cuenta|string la cuenta REAL verificada o el motivo (para diagnóstico en registro; nunca se muestra con datos personales). */
    private function cuentaReal(array $p, string $correo): Cuenta|string
    {
        $fila = DB::table('usuario')->where('usua_id_usuario', $p['usuario_id'])->first();
        if (!$fila) {
            return 'cuenta_inexistente';
        }
        if ((int) $fila->usua_id_persona !== $p['persona_id']) {
            return 'persona_distinta';
        }
        $cuenta = Cuenta::find((int) $fila->usua_id_usuario);
        if (!$cuenta || $cuenta->rol !== Cuenta::ROL_ADMIN) {
            return 'rol_no_admin';
        }
        if (!InicializacionAdmin::rolAdminConPrivilegio()) {
            return 'rol_admin_sin_privilegio';
        }
        if (!hash_equals($p['correo_sha256'], hash('sha256', AutorizacionInicialAdmin::normalizarCorreo((string) $fila->usua_nombre)))) {
            return 'identificador_distinto';
        }
        if (!DB::table('persona')->where('pers_id_persona', $p['persona_id'])->where('pers_activo', true)->exists()) {
            return 'persona_inactiva';
        }
        if (!$cuenta->cuentaHabilitada()) {
            return 'cuenta_no_habilitada';   // no se reactiva: la reactivación es una decisión institucional distinta
        }
        $registrado = DB::table('comunicacion')->where('comu_id_persona', $p['persona_id'])->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))
            ->whereRaw('lower(comu_valor) = ?', [$correo])->exists();
        if (!$registrado) {
            return 'correo_no_registrado_en_la_persona';
        }

        return $cuenta;
    }

    /** Estado de la autorización técnica ya registrada de la cuenta (no se sustituye). @return string ausente|vigente_misma|existente_distinta|revocada */
    private function registroPrevio(Cuenta $c, array $p, ?array $rev): string
    {
        if (isset($rev['cuentas'][(string) $c->usua_id_usuario]) || isset($rev['autorizaciones'][$p['id']])) {
            return 'revocada';
        }
        if (!$this->almacen->existe(AutorizacionTecnica::archivoCuenta((int) $c->usua_id_usuario))) {
            return 'ausente';
        }
        AutorizacionTecnica::olvidar();
        $ev = AutorizacionTecnica::evaluar($c);

        return $ev['ok'] && $ev['id'] === $p['id'] ? 'vigente_misma' : 'existente_distinta';
    }

    private function revocaciones(): ?array
    {
        $rev = $this->almacen->leer(AutorizacionTecnica::REVOCACIONES);
        if ($rev === null && $this->almacen->existe(AutorizacionTecnica::REVOCACIONES)) {
            throw new \DomainException('revocaciones_ilegibles');   // no se puede descartar una revocación: se deniega
        }

        return $rev;
    }

    // ------------------------------------------------------------------------------------------------ solicitud de liga

    /** Respuesta pública SIEMPRE idéntica (no revela si el correo corresponde a una cuenta autorizada). */
    public function solicitar(string $correo): void
    {
        $correo = AutorizacionInicialAdmin::normalizarCorreo($correo);
        try {
            $a = $this->autorizacionDe($correo);
            if ($a === null) {
                return;
            }
            $token = DB::transaction(function () use ($a, $correo) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:recuperacion-cuenta:'||?))", [$a['p']['id']]);
                $cuenta = $this->cuentaReal($a['p'], $correo);
                if (!$cuenta instanceof Cuenta) {
                    $this->evento('solicitud_denegada', $a['p'], $cuenta);

                    return null;
                }
                if ($this->almacen->existe($this->ruta($a['p'], 'consumida.json')) || $this->resolverIntento($a['p'], false) === 'consumida') {
                    return null;
                }
                if (!in_array($this->registroPrevio($cuenta, $a['p'], $this->revocaciones()), ['ausente', 'vigente_misma'], true)) {
                    $this->evento('solicitud_denegada', $a['p'], 'autorizacion_previa_no_sustituible');

                    return null;
                }

                return $this->emitirEnlace($a['p']);
            });
            if ($token !== null) {
                $enlace = route('admin.recuperar-cuenta.completar').'#'.http_build_query(['t' => $token, 'e' => $correo], '', '&', PHP_QUERY_RFC3986);
                \Illuminate\Support\defer(function () use ($correo, $enlace, $a) {
                    try {
                        Notification::route('mail', $correo)->notify(new EnlaceRecuperacionAdmin($enlace, self::MINUTOS_ENLACE));
                    } catch (\Throwable $e) {
                        Log::warning('admin.recuperacion_cuenta', ['accion' => 'envio', 'resultado' => 'fallo', 'tipo' => class_basename($e)]);
                        $this->liberarFrecuencia($a['p']);
                        $this->evento('fallo_correo', $a['p'], class_basename($e));
                    }
                });
            }
        } catch (\DomainException) {
            // respuesta idéntica
        } catch (\Throwable $e) {
            Log::warning('admin.recuperacion_cuenta', ['accion' => 'solicitud', 'resultado' => 'fallo', 'tipo' => class_basename($e)]);
        }
    }

    private function emitirEnlace(array $p): ?string
    {
        $ruta = $this->ruta($p, 'enlace.json');
        $ahora = now()->getTimestamp();
        $previo = $this->almacen->leer($ruta) ?? [];
        $h = $this->huella($p);
        if (($previo['huella'] ?? $h) !== $h) {
            $previo = [];   // enlaces de otra versión del documento no condicionan
        }
        $recientes = array_values(array_filter((array) ($previo['solicitudes'] ?? []), fn ($t) => $t > $ahora - 3600));
        if (count($recientes) >= self::MAX_POR_HORA || ($recientes !== [] && $ahora - max($recientes) < self::SEGUNDOS_ENTRE_ENLACES)) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $recientes[] = $ahora;
        $anteriores = array_values(array_filter((array) ($previo['anteriores'] ?? []), fn ($x) => is_array($x) && ($x['emitido'] ?? 0) > $ahora - 3600));
        if (isset($previo['hash'], $previo['vence'])) {
            $anteriores[] = ['hash' => $previo['hash'], 'emitido' => (int) ($previo['emitido'] ?? $ahora), 'vence' => (int) $previo['vence']];
        }
        $this->almacen->escribir($ruta, ['hash' => hash('sha256', $token), 'huella' => $h, 'emitido' => $ahora,
            'vence' => min($ahora + self::MINUTOS_ENLACE * 60, (int) strtotime($p['vence'])), 'solicitudes' => $recientes, 'anteriores' => array_slice($anteriores, -10)]);

        return $token;
    }

    private function liberarFrecuencia(array $p): void
    {
        try {
            $this->almacen->bloqueado($this->ruta($p, 'enlace.json'), function () use ($p) {
                $m = $this->almacen->leer($this->ruta($p, 'enlace.json'));
                if (is_array($m) && ($m['solicitudes'] ?? []) !== []) {
                    array_pop($m['solicitudes']);
                    $this->almacen->escribir($this->ruta($p, 'enlace.json'), $m);
                }
            });
        } catch (\Throwable) {
        }
    }

    // ------------------------------------------------------------------------------------------------ estado de la liga (UI)

    /** @return array{estado: string, ahora: int, expira: ?int, restante: ?int} vigente|vencido|sustituido|invalido|consumida|autorizacion_vencida|almacen */
    public function estadoEnlace(#[\SensitiveParameter] string $token, string $correo): array
    {
        $ahora = now()->getTimestamp();
        $r = fn (string $e, ?int $x = null) => ['estado' => $e, 'ahora' => $ahora, 'expira' => $x, 'restante' => $x !== null ? max(0, $x - $ahora) : null];
        $correo = AutorizacionInicialAdmin::normalizarCorreo($correo);
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return $r('invalido');
        }
        $a = $this->autorizacionDe($correo);
        if ($a === null) {
            return $r('invalido');   // idéntico para correo ajeno, autorización vencida, firma inválida, etc.
        }
        try {
            if ($this->almacen->existe($this->ruta($a['p'], 'consumida.json'))) {
                return $r('consumida');
            }
            $m = $this->almacen->leer($this->ruta($a['p'], 'enlace.json'));
        } catch (\Throwable) {
            return $r('almacen');
        }
        $hash = hash('sha256', $token);
        if (is_array($m) && isset($m['hash'], $m['vence']) && hash_equals((string) $m['hash'], $hash)) {
            return (int) $m['vence'] > $ahora ? $r('vigente', (int) $m['vence']) : $r('vencido', (int) $m['vence']);
        }
        foreach ((array) ($m['anteriores'] ?? []) as $x) {
            if (is_array($x) && isset($x['hash']) && hash_equals((string) $x['hash'], $hash)) {
                return $r('sustituido', (int) ($x['vence'] ?? 0));
            }
        }

        return $r('invalido');
    }

    // ------------------------------------------------------------------------------------------------ consistencia del intento

    private function autenticadorIntento(array $intento): string
    {
        $clave = (string) config('app.key');
        if ($clave === '') {
            throw new \RuntimeException('clave_no_disponible');
        }
        unset($intento['hmac']);

        return hash_hmac('sha256', 'anfeca:recuperacion-cuenta-intento:'.AutorizacionInicialAdmin::canonico($intento), $clave);
    }

    /**
     * Resuelve un intento anterior por su testigo de transacción. @return string ninguno | consumida (confirmado; se completa la marca) | resguardado (abortado; el vínculo escrito se
     * resguardó y se puede reintentar). Lanza DomainException si no es verificable (en curso, desconocido o alterado): se deniega sin tocar nada.
     */
    private function resolverIntento(array $p, bool $escribir = true): string
    {
        $ruta = $this->ruta($p, 'intento.json');
        $i = $this->almacen->leer($ruta);
        if ($i === null && !$this->almacen->existe($ruta)) {
            return 'ninguno';
        }
        $h = $this->huella($p);
        if (($i['huella'] ?? null) !== $h || !is_int($i['usuario'] ?? null) || !is_string($i['xid'] ?? null) || !preg_match('/^[1-9][0-9]{0,19}$/D', $i['xid'])
            || !is_string($i['hmac'] ?? null) || !hash_equals($this->autenticadorIntento($i), $i['hmac'])) {
            throw new \DomainException('intento_no_verificable');
        }
        $estado = DB::selectOne('select pg_xact_status(?::xid8) as e', [$i['xid']])->e ?? null;
        if ($estado === 'committed') {
            if ($escribir && !$this->almacen->existe($this->ruta($p, 'consumida.json'))) {
                $this->almacen->escribir($this->ruta($p, 'consumida.json'), ['momento' => now()->toIso8601String(), 'huella' => $h, 'origen' => 'reconciliacion']);
            }

            return 'consumida';
        }
        if ($estado !== 'aborted') {
            throw new \DomainException('intento_no_verificable');
        }
        if (!$escribir) {
            return 'resguardado';
        }
        $vinculo = AutorizacionTecnica::archivoCuenta($i['usuario']);
        if ($this->almacen->existe($vinculo)) {
            $reg = $this->almacen->leer($vinculo) ?? [];
            if (($reg['xid'] ?? null) !== $i['xid'] || ($reg['usuario_id'] ?? null) !== $i['usuario']
                || hash('sha256', AutorizacionInicialAdmin::canonico((array) ($reg['autorizacion']['payload'] ?? []))) !== $h) {
                throw new \DomainException('intento_no_verificable');   // no es el vínculo de este intento: no se toca
            }
            $this->almacen->renombrar($vinculo, $this->ruta($p, 'aborto-'.$i['xid'].'.json'));   // se RESGUARDA, no se borra
            AutorizacionTecnica::olvidar();
        }
        $this->almacen->eliminar($ruta);

        return 'resguardado';
    }

    private function evento(string $tipo, array $p, string $motivo): void
    {
        Log::notice('admin.recuperacion_cuenta', ['evento' => $tipo, 'autorizacion' => $p['id'], 'motivo' => $motivo]);   // sin datos personales ni secretos
    }

    // ------------------------------------------------------------------------------------------------ completar

    /**
     * Completa la recuperación: establece la contraseña PROPIA de la cuenta y registra su autorización técnica. Devuelve null si se completó o el código del rechazo (sin datos
     * personales). Un rechazo no consume la autorización ni la liga.
     */
    public function completar(#[\SensitiveParameter] string $token, string $correo, #[\SensitiveParameter] array $d): ?string
    {
        $correo = AutorizacionInicialAdmin::normalizarCorreo($correo);
        $a = $this->autorizacionDe($correo);
        if ($a === null || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return 'enlace_invalido';
        }
        $p = $a['p'];
        try {
            DB::transaction(function () use ($token, $correo, $d, $a, $p) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:recuperacion-cuenta:'||?))", [$p['id']]);
                $a2 = $this->autorizacionDe($correo);   // se revalida TODO ya con el bloqueo
                if ($a2 === null || $a2['p']['id'] !== $p['id']) {
                    throw new \DomainException('autorizacion_no_vigente');
                }
                DB::table('usuario')->where('usua_id_usuario', $p['usuario_id'])->lockForUpdate()->first();
                $cuenta = $this->cuentaReal($p, $correo);
                if (!$cuenta instanceof Cuenta) {
                    $this->evento('alta_denegada', $p, $cuenta);

                    throw new \DomainException('cuenta_no_verificable');
                }
                $rev = $this->revocaciones();
                // Primero se reconcilia un intento anterior (resguarda el vínculo de una transacción abortada) y SOLO DESPUÉS se evalúa el registro previo de la cuenta.
                $resolucion = $this->resolverIntento($p);
                if ($resolucion === 'consumida' || $this->almacen->existe($this->ruta($p, 'consumida.json'))) {
                    throw new \DomainException('autorizacion_ya_utilizada');
                }
                $previo = $this->registroPrevio($cuenta, $p, $rev);
                if (in_array($previo, ['revocada', 'existente_distinta'], true)) {
                    throw new \DomainException($previo === 'revocada' ? 'autorizacion_revocada' : 'autorizacion_previa_no_sustituible');
                }
                $e = $this->almacen->leer($this->ruta($p, 'enlace.json'));
                if (($e['huella'] ?? null) !== $this->huella($p) || (int) ($e['vence'] ?? 0) <= now()->getTimestamp() || !hash_equals((string) ($e['hash'] ?? ''), hash('sha256', $token))) {
                    throw new \DomainException('enlace_invalido');
                }
                if (isset($p['persona_kdf']) && !hash_equals($p['persona_kdf'], AutorizacionRecuperacionCuenta::personaKdf((string) ($d['curp'] ?? ''), (string) ($d['rfc'] ?? ''), (string) base64_decode($p['correo_kdf']['salt'], true)))) {
                    throw new \DomainException('identidad_no_coincide');
                }
                $xid = (string) (DB::selectOne('select pg_current_xact_id()::text as x')->x ?? '');
                if (!preg_match('/^[1-9][0-9]{0,19}$/D', $xid)) {
                    throw new \RuntimeException('testigo_no_disponible');
                }
                $intento = ['huella' => $this->huella($p), 'xid' => $xid, 'usuario' => (int) $cuenta->usua_id_usuario];
                $this->almacen->escribir($this->ruta($p, 'intento.json'), $intento + ['hmac' => $this->autenticadorIntento($intento)]);
                DB::table('usuario')->where('usua_id_usuario', $cuenta->usua_id_usuario)->update(['usua_contrasenia' => Hash::make((string) $d['password'])]);   // hash compatible con el proveedor de cuentas
                if ($previo === 'ausente') {
                    AutorizacionTecnica::vincularCuenta((int) $cuenta->usua_id_usuario, (int) $cuenta->usua_id_persona, $a['doc'], $xid);
                }
                AutorizacionTecnica::olvidar();
                $c = Cuenta::query()->where('usua_id_usuario', $cuenta->usua_id_usuario)->first();
                if (!$c || !(new ProveedorCuentas(app('hash'), Cuenta::class))->validateCredentials($c, ['password' => (string) $d['password']]) || !AutorizacionAdmin::puedeAcceder($c)) {
                    throw new \RuntimeException('acceso_no_verificado');
                }
                self::falla('antes_commit');
                DB::afterCommit(function () use ($p) {
                    try {
                        $this->almacen->escribir($this->ruta($p, 'consumida.json'), ['momento' => now()->toIso8601String(), 'huella' => $this->huella($p)]);
                        $this->almacen->eliminar($this->ruta($p, 'enlace.json'));
                    } catch (\Throwable) {
                        // El intento confirmado (testigo) ya impide la reutilización y se completa la marca en la siguiente consulta.
                    }
                    Log::info('admin.recuperacion_cuenta', ['evento' => 'recuperacion_confirmada', 'autorizacion' => $p['id']]);
                });
            });
        } catch (\DomainException $e) {
            return $e->getMessage();
        } catch (\Throwable $e) {
            Log::warning('admin.recuperacion_cuenta', ['accion' => 'completar', 'resultado' => 'fallo', 'tipo' => class_basename($e)]);
            $this->compensar($p);

            return 'error_de_activacion';
        }

        return null;
    }

    /** Tras un fallo: si el intento quedó abortado se resguarda el vínculo escrito (nunca se borra); si no es verificable no se toca nada. */
    private function compensar(array $p): void
    {
        try {
            DB::transaction(function () use ($p) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:recuperacion-cuenta:'||?))", [$p['id']]);
                $this->resolverIntento($p);
            });
        } catch (\Throwable) {
            // la reconciliación se repite en la siguiente solicitud o intento
        }
    }

    /** Gancho de falla SOLO para pruebas (local/testing): 'antes_commit'. */
    public static ?string $fallaPrueba = null;

    private static function falla(string $punto): void
    {
        if (self::$fallaPrueba === $punto && app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('falla_de_prueba:'.$punto);
        }
    }
}
