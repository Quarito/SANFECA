<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Notifications\InvitacionAdministrativa;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use App\Services\Anfeca\Catalogo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * ANFECA 1.1.1 · Plan D · INVITACIONES ADMINISTRATIVAS DESDE EL NAVEGADOR (sin firmas, mandatos, llaves ni scripts externos).
 *
 * Quién autoriza: la FACULTAD INSTITUCIONAL DE EMISIÓN (FacultadEmision), verificada en backend en cada operación, más reautenticación con la contraseña del operador. El operador captura
 * correo, alias y vigencia; ANFECA envía el enlace; el destinatario confirma su correo, sus datos y establece su contraseña. Dos operaciones DIFERENCIADAS:
 *   · alta       — cuenta de Administración técnica nueva (persona nueva o persona existente, p. ej. solicitante: se reutiliza la persona y se preserva su cuenta y expediente).
 *   · recuperar  — recuperación EXPLÍCITA de una cuenta administrativa EXISTENTE sin vínculo técnico (nunca modifica en silencio: el operador la elige y el destinatario confirma identidad).
 * El superusuario no adquiere facultades técnicas: el vínculo técnico se crea para la cuenta del destinatario (rol admin + privilegio admin_tecnico existentes).
 *
 * Estado de cada invitación: almacén privado (`admin_invitaciones/<id>.json`, MAC con APP_KEY, token solo como SHA-256, correo cifrado). Consumo efectivo solo tras COMMIT:
 * testigo `pg_current_xact_id()` y conciliación con `pg_xact_status()`. Vínculo técnico interno (`admin_tecnico/cuenta_<id>.json`, tipo «vinculo», testigo + HMAC) verificado
 * por AutorizacionTecnica; no usa RSA. Los vínculos históricos de los planes A, B y C no se tocan.
 */
final class InvitacionesAdmin
{
    public const FIN = 'invitacion_admin_interna_v1';

    private const DIR = 'admin_invitaciones';

    /** Cerradura única del almacén para invitaciones Y facultad de emisión (ver el orden de bloqueos en FacultadEmision::cambiar). */
    public const CERROJO = 'admin_invitaciones/cerrojo';

    private const ESPERA = 60;

    public const MAX_HORAS = 168;

    /** Gancho de falla SOLO para pruebas (local/testing): 'escritura' | 'despues_vinculo' | 'antes_commit' | 'despues_commit'. */
    public static ?string $fallaPrueba = null;

    private static function falla(string $punto): void
    {
        if (self::$fallaPrueba === $punto && app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('falla_de_prueba:'.$punto);
        }
    }

    public function __construct(private readonly AlmacenPrivado $archivos)
    {
    }

    // ------------------------------------------------------------------------------------------------ almacenamiento

    private static function ruta(string $id): string
    {
        return self::DIR.'/'.$id.'.json';
    }

    private static function idValido(string $id): bool
    {
        return preg_match('/^inv-[a-f0-9]{32}$/D', $id) === 1;
    }

    private static function mac(array $s): string
    {
        unset($s['mac']);
        $clave = (string) config('app.key');
        if ($clave === '') {
            throw new \DomainException('sin_clave');
        }

        return hash_hmac('sha256', 'anfeca:plan-d:invitacion:'.AutorizacionInicialAdmin::canonico($s), $clave);
    }

    private function guardar(array $s): void
    {
        $s['mac'] = self::mac($s);
        $this->archivos->escribir(self::ruta($s['id']), $s);
    }

    private function leer(string $id): array
    {
        if (!self::idValido($id) || !$this->archivos->existe(self::ruta($id))) {
            throw new \DomainException('invitacion');
        }
        $s = $this->archivos->leer(self::ruta($id));
        if (!is_array($s) || ($s['id'] ?? null) !== $id || !hash_equals(self::mac($s), (string) ($s['mac'] ?? ''))) {
            throw new \DomainException('integridad');
        }

        return $s;
    }

    private function revocaciones(): array
    {
        $r = $this->archivos->leer(AutorizacionTecnica::REVOCACIONES);
        if ($r === null && $this->archivos->existe(AutorizacionTecnica::REVOCACIONES)) {
            throw new \DomainException('revocaciones');
        }

        return $r ?? [];
    }

    private function estadoXid(string $xid): string
    {
        return DB::selectOne('select pg_xact_status(?::xid8) as estado', [$xid], false)->estado ?? 'desconocido';
    }

    /** @return list<array> todas las invitaciones legibles (las ilegibles se señalan con estado «integridad») */
    private function todas(): array
    {
        $r = [];
        foreach ($this->archivos->listar(self::DIR, 'inv-*.json') as $ruta) {
            $id = basename($ruta, '.json');
            try {
                $r[] = $this->leer($id);
            } catch (\Throwable) {
                $r[] = ['id' => $id, 'estado' => 'integridad'];
            }
        }

        return $r;
    }

    // ------------------------------------------------------------------------------------------------ vínculo técnico interno

    /** El acceso técnico requiere vínculo auténtico Y COMMIT de la operación, incluso tras una caída antes de sellar el estado. */
    public function confirmado(array $p, array $reg): bool
    {
        try {
            $s = $this->leer((string) ($p['id'] ?? ''));
        } catch (\Throwable) {
            return false;
        }

        return ($s['xid'] ?? null) === ($reg['xid'] ?? '') && ($s['objetivo'] ?? null) === ($reg['usuario_id'] ?? 0)
            && ($s['estado'] === 'completada' || ($s['estado'] === 'confirmando' && $this->estadoXid((string) $s['xid']) === 'committed'));
    }

    // ------------------------------------------------------------------------------------------------ controles comunes

    private static function clave(Cuenta $c, #[\SensitiveParameter] string $clave): void
    {
        $h = (string) $c->getAuthPassword();
        if ($clave === '' || !ProveedorCuentas::esBcryptCompatible($h) || !password_verify($clave, $h)) {
            throw new \DomainException('reautenticacion');
        }
    }

    /**
     * OBS-E01: el enlace de una invitación solo vale mientras su EMISOR conserve la facultad Y la generación de esa facultad sea la misma con la que se emitió el enlace. Retirar la facultad
     * (retiro por administrador o renuncia) cambia la generación: rehabilitar después NO reactiva enlaces anteriores. Se aplica en la validación del enlace y en la conclusión del alta.
     */
    private function emisorVigente(array $s): bool
    {
        try {
            $emisor = Cuenta::find((int) ($s['operador'] ?? 0));

            return FacultadEmision::tiene($emisor) && (int) ($s['emisor_gen'] ?? -1) === FacultadEmision::generacion((int) $s['operador']);
        } catch (\Throwable) {
            return false;   // falla cerrado
        }
    }

    private function exigirOperador(Cuenta $c): void
    {
        if (!FacultadEmision::tiene($c) || !InicializacionAdmin::rolAdminConPrivilegio()) {
            throw new \DomainException('sin_facultad');
        }
    }

    private function auditar(string $accion, string $resultado, array $s, ?int $objetivo = null): void
    {
        AuditoriaAdmin::registrar(request(), 'plan_d_'.$accion, $objetivo ?? ($s['objetivo'] ?? ($s['usuario'] ?? null)) ?: null, $resultado, [
            'operacion' => $s['operacion'] ?? null, 'codigo' => $s['id'] ?? null, 'operador' => $s['operador'] ?? null,
            'destinatario' => isset($s['correo_h']) ? substr($s['correo_h'], 0, 16) : null, 'serie' => $s['serie'] ?? 0]);
    }

    /** Operación del operador: bloqueo global (archivo + advisory), transacción PostgreSQL, facultad y reautenticación. */
    private function operar(string $accion, Cuenta $actor, string $clave, callable $fn, string $id = 'nueva'): mixed
    {
        AuditoriaAdmin::exigirDisponible();
        $s = ['id' => $id, 'operador' => (int) $actor->id];
        try {
            $r = $this->archivos->bloqueado(self::CERROJO, fn () => DB::transaction(function () use ($actor, $clave, $fn, &$s) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:invitaciones'))");
                $op = Cuenta::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                $this->exigirOperador($op);
                self::clave($op, $clave);

                return $fn($op, $s);
            }));
            $this->auditar($accion, ($r['enviado'] ?? true) === false ? 'creada_sin_envio' : 'correcta', $r['_s'] ?? $s);
            unset($r['_s']);

            return $r;
        } catch (\Throwable $e) {
            $this->auditar($accion, $e instanceof \DomainException && preg_match('/^[a-z_]{1,40}$/D', $e->getMessage()) ? $e->getMessage() : 'fallo', $s);
            throw $e;
        }
    }

    // ------------------------------------------------------------------------------------------------ consultas del operador

    public function puedeEmitir(?Cuenta $c): bool
    {
        return FacultadEmision::tiene($c);
    }

    private function estadoVisible(array $s): string
    {
        $e = $s['estado'];
        if ($e === 'confirmando') {
            return match ($this->estadoXid((string) $s['xid'])) {
                'committed' => 'completada',
                'aborted' => ($s['vence'] ?? 0) <= now()->timestamp ? 'vencida' : 'pendiente',
                default => 'confirmando',
            };
        }
        if ($e === 'pendiente') {
            if (($s['vence'] ?? 0) <= now()->timestamp) {
                return 'vencida';
            }

            if (($s['token'] ?? null) === null) {
                return 'sin_enlace';
            }

            return $this->emisorVigente($s) ? 'pendiente' : 'invalidada';   // «invalidada»: su emisor perdió la facultad; solo una renovación autorizada la revive
        }

        return $e;
    }

    public function listar(Cuenta $actor): array
    {
        $this->exigirOperador($actor);
        $filas = [];
        foreach ($this->todas() as $s) {
            if (($s['estado'] ?? '') === 'integridad') {
                $filas[] = ['id' => $s['id'], 'estado' => 'integridad'];

                continue;
            }
            try {
                $correo = Crypt::decryptString($s['correo_c']);
            } catch (\Throwable) {
                $correo = '(no disponible)';
            }
            $filas[] = ['id' => $s['id'], 'referencia' => substr($s['id'], -8), 'operacion' => $s['operacion'], 'alias' => $s['alias'], 'correo' => $correo,
                'estado' => $this->estadoVisible($s), 'vence' => date('d/m/Y H:i', $s['vence']), 'creada' => date('d/m/Y H:i', $s['creada']), 'serie' => $s['serie'],
                'facultades' => $s['facultades'], 'envio' => $s['envio'] ?? 'pendiente'];
        }
        usort($filas, fn ($a, $b) => strcmp($b['id'], $a['id']));

        return $filas;
    }

    /** Cuentas administrativas existentes que pueden recibir una RECUPERACIÓN controlada (sin vínculo técnico, habilitadas, persona activa). */
    public function candidatos(Cuenta $actor): array
    {
        $this->exigirOperador($actor);
        $rev = $this->revocaciones();
        $rol = DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->value('rol_id_rol');
        $r = [];
        foreach (Cuenta::query()->where('usua_id_rol', $rol)->orderBy('usua_id_usuario')->get() as $c) {
            if (!$c->cuentaHabilitada() || !$c->personaActiva() || AutorizacionTecnica::registrada($c) || isset($rev['cuentas'][(string) $c->id])
                || (int) $c->usua_id_persona === (int) $actor->usua_id_persona) {
                continue;
            }
            $p = DB::table('persona')->where('pers_id_persona', $c->usua_id_persona)->first();
            $r[] = ['id' => (int) $c->id, 'identificador' => $c->usua_nombre, 'nombre' => trim(($p->pers_nombre ?? '').' '.($p->pers_apellido_paterno ?? ''))];
        }

        return $r;
    }

    // ------------------------------------------------------------------------------------------------ crear / emitir enlace / renovar / revocar

    /** @return array{id: string, enviado: bool} */
    public function crear(Cuenta $actor, #[\SensitiveParameter] array $d): array
    {
        return $this->operar('crear', $actor, (string) $d['password'], function (Cuenta $op, array &$s) use ($d) {
            $operacion = $d['operacion'];
            $correo = AutorizacionInicialAdmin::normalizarCorreo((string) $d['email']);
            $horas = max(1, min(self::MAX_HORAS, (int) ($d['horas'] ?? 72)));
            $facultades = ($d['facultades'] ?? 'tecnico_usuarios') === 'tecnico' ? ['tecnico'] : ['tecnico', 'usuarios'];
            if (!in_array($operacion, ['alta', 'recuperar'], true) || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                throw new \DomainException('datos');
            }
            $personas = DB::table('comunicacion')->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))->whereRaw('lower(comu_valor) = ?', [$correo])
                ->distinct()->pluck('comu_id_persona')->map(fn ($x) => (int) $x)->all();
            if (count($personas) > 1) {
                throw new \DomainException('correo_ambiguo');
            }
            $usuario = 0;
            $persona = $personas[0] ?? 0;
            if ($operacion === 'alta') {
                $alias = filled($d['alias'] ?? null) ? CuentasAdmin::aliasLibre((string) $d['alias'])
                    : (CuentasAdmin::identificadorLibre($correo) ?? CuentasAdmin::identificadorLibre(substr(explode('@', $correo, 2)[0], 0, 58).'.admin@alias.invalid'));
                if ($alias === null) {
                    throw new \DomainException('alias_no_disponible');
                }
                if ($persona) {
                    $p = DB::table('persona')->where('pers_id_persona', $persona)->first();
                    if (!$p || !$p->pers_activo) {
                        throw new \DomainException('persona');
                    }
                    if (DB::table('usuario')->where('usua_id_persona', $persona)->whereIn('usua_id_rol', DB::table('rol')->select('rol_id_rol')->where('rol_nombre', Cuenta::ROL_ADMIN))->exists()) {
                        throw new \DomainException('cuenta_admin_existente');   // para una cuenta existente corresponde «recuperar», no «alta»
                    }
                } elseif (DB::table('usuario')->whereRaw('lower(usua_nombre) = ?', [$correo])->exists()) {
                    throw new \DomainException('buzon_ocupado');
                }
            } else {
                $c = Cuenta::query()->whereKey((int) ($d['usuario'] ?? 0))->first();
                if (!$c || $c->rol !== Cuenta::ROL_ADMIN || !$c->cuentaHabilitada() || !$c->personaActiva() || AutorizacionTecnica::registrada($c)
                    || isset($this->revocaciones()['cuentas'][(string) $c->id])) {
                    throw new \DomainException('cuenta_no_recuperable');
                }
                if ($persona !== (int) $c->usua_id_persona) {
                    throw new \DomainException('correo_no_registrado');   // el buzón debe ser el registrado para esa persona
                }
                $usuario = (int) $c->id;
                $alias = $c->usua_nombre;
            }
            if ($persona && $persona === (int) $op->usua_id_persona) {
                throw new \DomainException('autoinvitacion');   // nadie se otorga acceso técnico a sí mismo
            }
            foreach ($this->todas() as $x) {
                if (in_array($x['estado'] ?? '', ['completada', 'revocada'], true)) {
                    continue;
                }
                if (($x['estado'] ?? '') === 'integridad' || ($x['correo_h'] ?? '') === hash('sha256', $correo) || ($usuario && ($x['usuario'] ?? 0) === $usuario)
                    || ($operacion === 'alta' && ($x['operacion'] ?? '') === 'alta' && ($x['alias'] ?? '') === $alias)) {
                    throw new \DomainException('duplicada');
                }
            }
            $s = ['id' => 'inv-'.bin2hex(random_bytes(16)), 'operacion' => $operacion, 'operador' => (int) $op->id, 'usuario' => $usuario, 'persona' => $persona, 'alias' => $alias,
                'correo_c' => Crypt::encryptString($correo), 'correo_h' => hash('sha256', $correo), 'facultades' => $facultades, 'creada' => now()->timestamp, 'vence' => now()->timestamp + $horas * 3600,
                'serie' => 0, 'token' => null, 'emitida' => null, 'estado' => 'pendiente', 'envio' => 'pendiente'];
            $this->guardar($s);
            try {
                $s = $this->emitir($s, $correo, null);
                $enviado = true;
            } catch (\DomainException $e) {
                if ($e->getMessage() !== 'correo') {
                    throw $e;
                }
                $enviado = false;
            }

            return ['id' => $s['id'], 'enviado' => $enviado, '_s' => $s];
        });
    }

    /** Genera un enlace NUEVO (invalida el anterior) y lo envía. Si el correo falla, el enlace vigente anterior se conserva y se registra el fallo. */
    private function emitir(array $s, string $correo, ?int $horas): array
    {
        $ahora = now()->timestamp;
        if (($s['envio'] ?? '') === 'ok' && ($s['emitida'] ?? 0) > $ahora - self::ESPERA) {
            throw new \DomainException('espera');
        }
        $vence = $horas ? $ahora + $horas * 3600 : $s['vence'];
        if ($vence <= $ahora) {
            throw new \DomainException('vencida');
        }
        $token = bin2hex(random_bytes(32));
        $nuevo = array_replace($s, ['serie' => $s['serie'] + 1, 'token' => hash('sha256', $token), 'emitida' => $ahora, 'vence' => $vence, 'envio' => 'ok',
            'emisor_gen' => FacultadEmision::generacion((int) $s['operador'])]);
        // El estado nuevo se guarda ANTES de enviar: quien reciba el correo encontrará siempre la invitación vigente. Si el envío falla se restituye el estado anterior (su enlace vigente se conserva).
        $this->guardar($nuevo);
        try {
            Notification::route('mail', $correo)->notify(new InvitacionAdministrativa(route('invitacion.admin').'#'.$s['id'].'.'.$token, $vence, $s['operacion']));
        } catch (\Throwable) {
            $this->guardar(array_replace($s, ['envio' => 'fallido']));
            throw new \DomainException('correo');
        }

        return $nuevo;
    }

    private function editable(string $id): array
    {
        $s = $this->conciliar($this->leer($id));
        if (!in_array($s['estado'], ['pendiente'], true)) {
            throw new \DomainException('estado');
        }

        return $s;
    }

    /** Reenvía el enlace (misma vigencia) o, con $horas, RENUEVA la invitación vencida o vigente. */
    public function reenviar(Cuenta $actor, string $id, #[\SensitiveParameter] string $clave, ?int $horas = null): array
    {
        return $this->operar($horas ? 'renovar' : 'reenviar', $actor, $clave, function (Cuenta $op, array &$s) use ($id, $horas) {
            $s = $this->editable($id);
            $correo = Crypt::decryptString($s['correo_c']);
            $s['operador'] = (int) $op->id;   // el último emisor responde del enlace vigente
            $s = $this->emitir($s, $correo, $horas ? max(1, min(self::MAX_HORAS, $horas)) : null);

            return ['id' => $id, 'enviado' => true, '_s' => $s];
        }, $id);
    }

    public function revocar(Cuenta $actor, string $id, #[\SensitiveParameter] string $clave): array
    {
        return $this->operar('revocar', $actor, $clave, function (Cuenta $op, array &$s) use ($id) {
            $s = $this->editable($id);
            $s['estado'] = 'revocada';
            $s['token'] = null;
            $s['revocada'] = now()->timestamp;
            $this->guardar($s);

            return ['id' => $id, 'enviado' => true, '_s' => $s];
        }, $id);
    }

    // ------------------------------------------------------------------------------------------------ conciliación tras interrupciones

    /** Un intento «confirmando» se resuelve con el testigo de PostgreSQL: confirmado → completada; abortado → se resguarda el vínculo huérfano y la invitación sigue pendiente. */
    private function conciliar(array $s): array
    {
        if ($s['estado'] !== 'confirmando') {
            return $s;
        }
        $estado = $this->estadoXid((string) $s['xid']);
        if ($estado === 'committed') {
            $s['estado'] = 'completada';
            $s['finalizada'] = now()->timestamp;
            $s['token'] = null;
        } elseif ($estado === 'aborted') {
            $ruta = AutorizacionTecnica::archivoCuenta((int) $s['objetivo']);
            if ($this->archivos->existe($ruta)) {
                $reg = $this->archivos->leer($ruta);
                if (($reg['xid'] ?? null) !== $s['xid'] || ($reg['usuario_id'] ?? null) !== (int) $s['objetivo'] || (($reg['autorizacion']['payload']['id'] ?? null) !== $s['id'])) {
                    throw new \DomainException('vinculo_distinto');   // no es el vínculo de este intento: no se toca
                }
                $this->archivos->renombrar($ruta, self::DIR.'/aborto-'.$s['xid'].'.json');
            }
            $s['estado'] = 'pendiente';
            unset($s['xid'], $s['objetivo']);
        } else {
            throw new \DomainException('transaccion_no_verificable');
        }
        $this->guardar($s);
        AutorizacionTecnica::olvidar();

        return $s;
    }

    // ------------------------------------------------------------------------------------------------ destinatario

    /** Comprobación neutra del enlace para la pantalla pública (sin identidades). */
    public function validarEnlace(string $id, #[\SensitiveParameter] string $token): array
    {
        try {
            $s = $this->leer($id);
            $e = $this->estadoVisible($s);
            if ($e === 'pendiente' && is_string($s['token'] ?? null) && hash_equals($s['token'], hash('sha256', $token)) && $this->emisorVigente($s)) {
                return ['valida' => true, 'operacion' => $s['operacion'], 'vence' => $s['vence']];
            }
        } catch (\Throwable) {
        }

        return ['valida' => false];
    }

    /** @return array{identificador: string} */
    public function completar(#[\SensitiveParameter] array $d): array
    {
        AuditoriaAdmin::exigirDisponible();
        $s = ['id' => (string) $d['id'], 'serie' => 0];
        try {
            $resultado = $this->archivos->bloqueado(self::CERROJO, fn () => DB::transaction(function () use ($d, &$s) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:invitaciones'))");
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:inicializacion-admin'))");
                $s = $this->conciliar($this->leer((string) $d['id']));
                if ($s['estado'] === 'completada') {
                    throw new \DomainException('consumida');
                }
                $correo = AutorizacionInicialAdmin::normalizarCorreo((string) $d['email']);
                if ($s['estado'] !== 'pendiente' || ($s['vence'] ?? 0) <= now()->timestamp || !is_string($s['token'] ?? null)
                    || !hash_equals($s['token'], hash('sha256', (string) $d['token'])) || !hash_equals($s['correo_h'], hash('sha256', $correo))) {
                    throw new \DomainException('invitacion');
                }
                if (!$this->emisorVigente($s) || !InicializacionAdmin::rolAdminConPrivilegio()) {
                    throw new \DomainException('operador_revocado');   // un operador retirado no puede dejar invitaciones activas
                }
                $rev = $this->revocaciones();
                $curp = mb_strtoupper(trim((string) $d['curp']));
                $rfc = mb_strtoupper(trim((string) $d['rfc']));
                $personas = DB::table('comunicacion')->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))->whereRaw('lower(comu_valor) = ?', [$correo])
                    ->distinct()->pluck('comu_id_persona')->map(fn ($x) => (int) $x)->all();
                if ($personas !== ($s['persona'] ? [$s['persona']] : [])) {
                    throw new \DomainException('correo_ambiguo');
                }
                if ($s['operacion'] === 'alta') {
                    if (!$s['persona']) {
                        if (DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->exists()) {
                            throw new \DomainException('persona_ya_existe');   // otra persona ya usa esa CURP: no se apropia ni se mezcla
                        }
                        if (blank($d['nombre'] ?? null) || blank($d['apellido'] ?? null)) {
                            throw new \DomainException('nombre');
                        }
                    } else {
                        $p = DB::table('persona')->where('pers_id_persona', $s['persona'])->lockForUpdate()->first();
                        if (!$p || !$p->pers_activo || mb_strtoupper((string) $p->pers_curp) !== $curp || mb_strtoupper((string) $p->pers_rfc) !== $rfc) {
                            throw new \DomainException('identidad');
                        }
                    }
                    [$id, $personaId] = RegistroAdmin::crear($correo, $d, independiente: true, alias: $s['alias']);
                    if ($s['persona'] && $personaId !== $s['persona']) {
                        throw new \DomainException('persona_distinta');
                    }
                } else {
                    $c = Cuenta::query()->whereKey($s['usuario'])->lockForUpdate()->first();
                    $p = DB::table('persona')->where('pers_id_persona', $s['persona'])->lockForUpdate()->first();
                    if (!$c || $c->rol !== Cuenta::ROL_ADMIN || !$c->cuentaHabilitada() || (int) $c->usua_id_persona !== $s['persona'] || $c->usua_nombre !== $s['alias']
                        || !$p || !$p->pers_activo || AutorizacionTecnica::registrada($c) || isset($rev['cuentas'][(string) $c->id])) {
                        throw new \DomainException('cuenta');
                    }
                    if (mb_strtoupper((string) $p->pers_curp) !== $curp || mb_strtoupper((string) $p->pers_rfc) !== $rfc) {
                        throw new \DomainException('identidad');
                    }
                    if (DB::table('usuario')->where('usua_id_usuario', $c->id)->update(['usua_contrasenia' => Hash::make($d['password'])]) !== 1) {
                        throw new \DomainException('actualizacion');
                    }
                    $id = (int) $c->id;
                    $personaId = (int) $c->usua_id_persona;
                }
                if (isset($rev['cuentas'][(string) $id]) || $this->archivos->existe(AutorizacionTecnica::archivoCuenta($id))) {
                    throw new \DomainException('vinculo_existente');
                }
                $xid = DB::selectOne('select pg_current_xact_id()::text as xid')->xid;
                $s['estado'] = 'confirmando';
                $s['objetivo'] = $id;
                $s['xid'] = $xid;
                self::falla('escritura');
                $this->guardar($s);
                AutorizacionTecnica::vincular($id, $personaId, ['payload' => ['proposito' => self::FIN, 'id' => $s['id'], 'facultades' => $s['facultades'], 'operacion' => $s['operacion'],
                    'operador' => (int) $s['operador'], 'usuario' => $id, 'persona' => $personaId]], $xid);
                self::falla('despues_vinculo');
                $cuenta = Cuenta::findOrFail($id);
                if (!password_verify((string) $d['password'], (string) $cuenta->getAuthPassword())) {
                    throw new \DomainException('clave');
                }
                self::falla('antes_commit');

                return ['identificador' => $cuenta->usua_nombre, 'id' => $id];
            }));
        } catch (\Throwable $e) {
            try {
                $this->auditar('completar', $e instanceof \DomainException && preg_match('/^[a-z_]{1,40}$/D', $e->getMessage()) ? $e->getMessage() : 'fallo', $s);
            } catch (\Throwable) {
            }
            throw $e;
        }
        self::falla('despues_commit');   // simula la caída del proceso tras el COMMIT y antes de sellar el estado
        // La transacción ya confirmó: se sella «completada». Si se interrumpe aquí, el testigo (committed) impide cualquier reutilización.
        try {
            $this->conciliar($this->leer($d['id']));
            AutorizacionTecnica::olvidar();
            $cuenta = Cuenta::find($resultado['id']);
            $this->auditar('completar', $cuenta && $cuenta->esAdminTecnico() ? 'completada' : 'completada_sin_acceso_verificado', $s, (int) $resultado['id']);
        } catch (\Throwable) {
            \Illuminate\Support\Facades\Log::warning('plan_d.confirmacion_pendiente', ['codigo' => $d['id']]);
        }

        return ['identificador' => $resultado['identificador']];
    }
}
