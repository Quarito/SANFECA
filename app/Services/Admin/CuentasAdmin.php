<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Services\Anfeca\Autenticacion\DiagnosticoAcceso;
use App\Services\Anfeca\Catalogo;
use App\Services\Coordinacion\AdministracionCoordinador;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Gestión de CUENTAS ADMINISTRATIVAS por el perfil técnico (superusuario con autorización firmada). Solo administra los roles INSTITUCIONALES `superusuario` y
 * `coordinador` (regional); las cuentas técnicas y de solicitantes son de consulta/diagnóstico. NO crea roles ni privilegios; reutiliza la persona (coexistencia). Reutiliza ZonasAnfeca, Catalogo, DiagnosticoAcceso y, para las operaciones
 * del coordinador regional (editar, activar, desactivar, nueva liga), AdministracionCoordinador. Nunca guarda ni registra contraseñas en claro.
 * Garantías: no se desactiva ni se degrada la última cuenta superusuario ACTIVA; no se modifica la propia cuenta; los restablecimientos cambian
 * el hash (las sesiones abiertas de esa cuenta dejan de ser válidas).
 */
final class CuentasAdmin
{
    /** Motivo registrado por AdministracionCoordinador cuando la operación proviene del perfil técnico. */
    private const MOTIVO = 'Operación del perfil técnico (administración técnica)';

    public const PERFILES_GESTIONADOS = [Cuenta::ROL_COORDINADOR_NACIONAL, Cuenta::ROL_COORDINADOR_REGIONAL];

    public function __construct(private readonly ZonasAnfeca $zonas, private readonly AdministracionCoordinador $coordinadores)
    {
    }

    /** a***@dominio: el perfil técnico diagnostica por identificador sin ver el correo completo de un solicitante. */
    public static function enmascarar(string $correo): string
    {
        [$local, $dominio] = array_pad(explode('@', $correo, 2), 2, '');

        return mb_substr($local, 0, 1).'***'.($dominio !== '' ? '@'.$dominio : '');
    }

    /**
     * Identificador de acceso (USUA_NOMBRE) para una NUEVA cuenta administrativa (coordinador regional, coordinador nacional o administrador técnico): la PARTE LOCAL del correo
     * institucional (regla funcional 1.1.1). El solicitante conserva el correo completo, de modo que una misma persona puede tener ambas cuentas, independientes.
     * null si el identificador local ya lo usa OTRA cuenta (cualquier rol) o su parte local coincide con la de otra cuenta administrativa histórica (correo completo):
     * la colisión se DENIEGA (no se elige una cuenta arbitraria ni se renombra nada). No se renombran cuentas existentes ni se deduce el rol por la presencia de «@».
     */
    public static function identificadorLibre(string $correo): ?string
    {
        return self::aliasLibre(explode('@', mb_strtolower(trim($correo)), 2)[0]);
    }

    /** Alias administrativo (parte local) disponible: formato válido, sin uso por ninguna cuenta y sin colisión con la parte local de una cuenta administrativa histórica. */
    public static function aliasLibre(string $alias): ?string
    {
        $local = mb_strtolower(trim($alias));
        if ($local === '' || preg_match(\App\Services\Anfeca\Autenticacion\ResolucionIdentificador::PATRON_LOCAL, $local) !== 1) {
            return null;
        }
        $admin = DB::table('rol')->whereIn('rol_nombre', [Cuenta::ROL_COORDINADOR_NACIONAL, Cuenta::ROL_COORDINADOR_REGIONAL, Cuenta::ROL_ADMIN])->pluck('rol_id_rol')->all();
        $colisionLocal = $admin !== [] && DB::table('usuario')->whereIn('usua_id_rol', $admin)->whereRaw("lower(split_part(usua_nombre, '@', 1)) = ?", [$local])->exists();
        $usado = DB::table('usuario')->whereRaw('lower(usua_nombre) = ?', [$local])->exists();

        return $colisionLocal || $usado ? null : $local;
    }

    // ------------------------------------------------------------------------------------------------ consulta

    /** @return array{datos:list<array>,meta:array} */
    public function listar(array $f): array
    {
        $q = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')
            ->leftJoin('institucion as i', 'i.inst_id_institucion', '=', 'p.pers_id_institucion');
        if (filled($f['rol'] ?? null)) {
            $q->where('r.rol_nombre', $f['rol']);
        }
        // El filtro trabaja con el ESTADO EFECTIVO (ACTIVO / INACTIVO), no con el valor almacenado: el antecedente histórico cuenta como ACTIVO.
        $habilitados = [(string) config('anfeca_8088.estatus_usuario.ACTIVO'), (string) config('anfeca_8088.estatus_usuario.AUTORIZADO')];
        if (($f['estatus'] ?? null) === 'ACTIVO') {
            $q->whereIn('u.usua_estatus', $habilitados);
        } elseif (($f['estatus'] ?? null) === 'INACTIVO') {
            $q->where(fn ($w) => $w->whereNotIn('u.usua_estatus', $habilitados)->orWhereNull('u.usua_estatus'));
        }
        if (($f['autorizacion'] ?? null) === 'historica') {
            $q->where('u.usua_estatus', config('anfeca_8088.estatus_usuario.AUTORIZADO'));
        }
        if (filled($f['q'] ?? null)) {
            $t = '%'.mb_strtolower(trim((string) $f['q'])).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(u.usua_nombre) like ?', [$t])->orWhereRaw("lower(coalesce(p.pers_nombre,'')||' '||coalesce(p.pers_apellido_paterno,'')) like ?", [$t]));
        }
        $porPagina = in_array((int) ($f['por_pagina'] ?? 25), [10, 25, 50], true) ? (int) ($f['por_pagina'] ?? 25) : 25;
        $pagina = max(1, (int) ($f['pagina'] ?? 1));
        $total = (clone $q)->count();
        $filas = $q->orderBy('u.usua_id_usuario')->forPage($pagina, $porPagina)->get(['u.usua_id_usuario as id', 'u.usua_nombre as correo', 'u.usua_estatus as estatus', 'u.usua_id_persona as id_persona',
            'r.rol_nombre as rol', 'p.pers_nombre as nombre', 'p.pers_apellido_paterno as paterno', 'p.pers_activo as persona_activa', 'i.inst_zona as zona', 'i.inst_nombre as institucion']);
        $datos = $filas->map(fn ($x) => [
            // Privacidad: de las cuentas de solicitantes solo se muestra el correo enmascarado y ningún nombre.
            'id' => (int) $x->id, 'correo' => $x->rol === Cuenta::ROL_SOLICITANTE ? self::enmascarar((string) $x->correo) : $x->correo, 'estatus' => Cuenta::estadoEfectivoDe((string) $x->estatus), 'autorizacion_datos' => $this->situacionAutorizacion((int) $x->id, (string) $x->rol, (string) $x->estatus, (int) $x->id_persona), 'rol' => $x->rol,
            'nombre' => $x->rol === Cuenta::ROL_SOLICITANTE ? '(solicitante)' : trim($x->nombre.' '.$x->paterno), 'persona_activa' => $x->persona_activa, 'habilitada' => Cuenta::estatusHabilitado((string) $x->estatus),
            'zona' => $x->zona, 'institucion' => $x->institucion,
            'gestionable' => in_array($x->rol, self::PERFILES_GESTIONADOS, true),   // el rol admin (Administración técnica) NO se gestiona desde la interfaz
        ])->all();

        return ['datos' => $datos, 'meta' => ['total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina, 'ultima_pagina' => (int) max(1, ceil($total / $porPagina))]];
    }

    /**
     * SITUACIÓN de la autorización de datos personales, INDEPENDIENTE del estado de la cuenta. `historica`: antecedente DATOS_AUTORIZADOS (sin fecha ni evidencia JSON: no se
     * fabrican); `confirmada`: evidencia JSON de AutorizacionDatos; `no_autorizada`; `en_revision` (pendiente/ambigua/corrupta: no autoriza y mantiene los datos bloqueados);
     * `no_aplica` (cuentas administrativas sin antecedente). Laravel la calcula; Vue solo la presenta.
     *
     * @return array{codigo:string,etiqueta:string,origen:?string,fecha:?string}
     */
    public function situacionAutorizacion(int $usuarioId, string $rol, string $estatus, int $personaId): array
    {
        if (Cuenta::estatusHistorico($estatus)) {
            return ['codigo' => 'historica', 'etiqueta' => 'Datos autorizados (antecedente histórico)', 'origen' => 'historico', 'fecha' => null];
        }
        if ($rol !== Cuenta::ROL_SOLICITANTE) {
            return ['codigo' => 'no_aplica', 'etiqueta' => 'No aplica', 'origen' => null, 'fecha' => null];
        }
        $cuenta = (new Cuenta)->forceFill(['usua_id_usuario' => $usuarioId, 'usua_id_persona' => $personaId, 'usua_estatus' => $estatus]);
        $e = app(\App\Services\Anfeca\AutorizacionDatos::class)->estado($cuenta);

        return match ($e['estado']) {
            'confirmada' => ['codigo' => 'confirmada', 'etiqueta' => 'Datos autorizados', 'origen' => 'json', 'fecha' => $e['fecha'] ?? null],
            'ausente' => ['codigo' => 'no_autorizada', 'etiqueta' => 'Datos sin autorizar', 'origen' => null, 'fecha' => null],
            default => ['codigo' => 'en_revision', 'etiqueta' => 'Autorización en revisión', 'origen' => null, 'fecha' => null],
        };
    }

    /** El valor almacenado de USUA_ESTATUS es un antecedente TÉCNICO (auditoría/CLI): no se entrega a la pantalla de Usuarios. */
    private function sinAntecedenteTecnico(array $diag): array
    {
        unset($diag['datos']['estatus_almacenado']);

        return $diag;
    }

    /** Privilegios efectivos y diagnóstico de acceso de UNA cuenta (sin secretos). */
    public function detalle(int $id): array
    {
        $c = Cuenta::findOrFail($id);

        return ['id' => $id, 'correo' => $c->rol === Cuenta::ROL_SOLICITANTE ? self::enmascarar($c->usua_nombre) : $c->usua_nombre, 'rol' => (string) $c->rol, 'estatus' => $c->estadoEfectivo(), 'autorizacion_datos' => $this->situacionAutorizacion((int) $c->usua_id_usuario, (string) $c->rol, (string) $c->usua_estatus, (int) $c->usua_id_persona), 'privilegios' => $c->privilegios(), 'privilegios_nota' => 'Registros de PRIVILEGIO del rol (solo informativo): la autorización se decide por rol institucional y, en el perfil técnico, por la autorización firmada.', 'tecnica' => AutorizacionTecnica::evaluar($c),
            'diagnostico' => $diag = $this->sinAntecedenteTecnico((new DiagnosticoAcceso)->de($c->usua_nombre)), 'permisos' => $this->permisos($c, $diag)];
    }

    /**
     * PERMISOS Y FACULTADES EFECTIVAS de una cuenta (Fase 17.2). Se derivan del rol institucional, de los PRIVILEGIOS institucionales asignados al rol (ROL_PRIVILEGIO) y, en el perfil técnico,
     * de la autorización firmada (facultades `tecnico` y `usuarios`; el privilegio `admin_usuarios` no interviene). Separa: rol institucional, estado de la cuenta, estado de la persona, alcance, autorización técnica,
     * facultades funcionales y causas de bloqueo.
     *
     * @return array<string, mixed>
     */
    private function permisos(Cuenta $c, array $diag): array
    {
        $persona = DB::table('persona')->where('pers_id_persona', $c->usua_id_persona)->first();
        $rol = (string) $c->rol;
        $tec = $c->esPerfilTecnico() ? AutorizacionTecnica::evaluar($c) : null;
        $registrada = $c->esPerfilTecnico() && AutorizacionTecnica::registrada($c);
        $facTec = $tec['ok'] ?? false ? $tec['facultades'] : [];
        $alcance = match (true) {
            $c->esAdminTecnico() => 'Sin alcance académico (perfil técnico: solo consulta técnica y gestión de cuentas según sus facultades)',
            $c->tieneAlcanceNacional() => 'Nacional',
            $c->esCoordinadorZona() => ($z = app(\App\Services\Coordinacion\AlcanceZona::class)->zonasAutorizadas($c)) && count($z) === 1 ? 'Regional · zona '.reset($z) : 'Regional · zona NO resuelta',
            default => 'Sin alcance de coordinación',
        };
        $causas = collect($diag['causas'] ?? [])->whereIn('gravedad', ['alta', 'media'])->map(fn ($x) => ['codigo' => $x['codigo'], 'gravedad' => $x['gravedad'], 'mensaje' => $x['mensaje']])->values()->all();

        return [
            'rol_institucional' => $rol,
            'estado_cuenta' => ['valor' => $c->estadoEfectivo(), 'habilitada' => $c->cuentaHabilitada(), 'anomalo' => !in_array((string) $c->usua_estatus, ['ACTIVO', 'INACTIVO', (string) config('anfeca_8088.estatus_usuario.AUTORIZADO')], true)],
            'autorizacion_datos' => $this->situacionAutorizacion((int) $c->usua_id_usuario, (string) $c->rol, (string) $c->usua_estatus, (int) $c->usua_id_persona),
            'estado_persona' => $persona === null ? 'Sin persona asociada' : ($persona->pers_activo ? 'Activa' : 'Inactiva'),
            'alcance' => $alcance,
            'privilegios_institucionales' => $c->privilegios(),
            'autorizacion_tecnica' => ['aplica' => $c->esPerfilTecnico(), 'registrada' => $registrada, 'vigente' => (bool) ($tec['ok'] ?? false), 'motivo' => $tec['motivo'] ?? null, 'facultades' => array_values($facTec)],
            'facultades' => [
                ['clave' => 'consulta_academica', 'etiqueta' => 'Consultar solicitudes y expedientes', 'concedida' => $c->puedeConsultarSolicitudes(), 'origen' => 'Rol institucional + privilegios consultar_solicitudes / consultar_expedientes + alcance'],
                ['clave' => 'acciones_nacionales', 'etiqueta' => 'Acciones administrativas nacionales (académicas)', 'concedida' => $c->tieneAlcanceNacional(), 'origen' => 'Rol superusuario + privilegio alcance_nacional'],
                ['clave' => 'tecnico', 'etiqueta' => 'Módulo técnico: consulta (Seguimiento, Diagnóstico, Auditoría)', 'concedida' => $c->esAdminTecnico() && in_array('tecnico', $facTec, true), 'origen' => 'Privilegio admin_tecnico + autorización técnica firmada'],
                ['clave' => 'usuarios', 'etiqueta' => 'Gestión de cuentas administrativas', 'concedida' => $c->esAdminTecnico() && in_array('usuarios', $facTec, true), 'origen' => 'Privilegio admin_tecnico + facultad «usuarios» de la autorización firmada'],
            ],
            'causas_bloqueo' => $causas,
            'nota' => 'Permisos funcionales de la aplicación. No son registros del catálogo PRIVILEGIO: la autorización se decide por rol institucional y, en el perfil técnico, por la autorización firmada.',
        ];
    }

    // ------------------------------------------------------------------------------------------------ alta

    /** Alta directa de una cuenta administrativa con contraseña elegida (ya validada por el controlador). */
    public function alta(Request $r, array $d, #[\SensitiveParameter] string $contrasena): array
    {
        abort_unless(in_array($d['perfil'], self::PERFILES_GESTIONADOS, true), 422, 'Perfil no permitido.');
        $correo = mb_strtolower(trim($d['correo'])); $curp = mb_strtoupper(trim($d['curp'])); $rfc = mb_strtoupper(trim($d['rfc']));
        $esRegional = $d['perfil'] === Cuenta::ROL_COORDINADOR_REGIONAL;

        $id = DB::transaction(function () use ($d, $correo, $curp, $rfc, $contrasena, $esRegional) {
            DB::statement('LOCK TABLE persona IN SHARE ROW EXCLUSIVE MODE');
            DB::statement('LOCK TABLE usuario IN SHARE ROW EXCLUSIVE MODE');
            DB::statement('LOCK TABLE comunicacion IN SHARE ROW EXCLUSIVE MODE');
            $rol = DB::table('rol')->where('rol_nombre', $d['perfil'])->value('rol_id_rol');
            abort_unless($rol, 409, 'El rol institucional «'.$d['perfil'].'» no existe en el catálogo ROL: la aplicación no lo crea.');
            // COEXISTENCIA: una persona (CURP/RFC) puede tener más de una cuenta (el modelo no impone unicidad sobre USUARIO.USUA_ID_PERSONA); se REUTILIZA la persona sin
            // modificar sus datos, su cuenta ni su historial. La unicidad de identificadores es política de la aplicación.
            $persona = DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->first();
            if ($persona !== null) {
                if (!$persona->pers_activo || mb_strtoupper((string) $persona->pers_rfc) !== $rfc) {
                    throw ValidationException::withMessages(['curp' => 'La CURP ya está registrada con otros datos o la persona está inactiva: no se modifica.']);
                }
            } elseif (DB::table('persona')->whereRaw('upper(pers_rfc) = ?', [$rfc])->exists()) {
                throw ValidationException::withMessages(['rfc' => 'El RFC ya está registrado con otra CURP.']);
            }
            $institucion = null;
            if ($esRegional) {
                $institucion = DB::table('institucion')->where('inst_id_institucion', (int) ($d['institucion'] ?? 0))->first();
                abort_unless($institucion, 422, 'Institución no encontrada.');
                $zona = $this->zonas->resolver(null, null, null, $institucion->inst_zona);
                abort_unless($zona->clasificada() && $zona->numero === (int) ($d['zona'] ?? 0) && empty($zona->advertencias), 422, 'La institución no corresponde a la zona seleccionada.');
                // La zona del regional sale de la institución de su PERSONA. Una persona existente conserva la suya: solo se admite si ya corresponde a la zona (no se altera su adscripción).
                abort_if($persona !== null && (int) $persona->pers_id_institucion !== (int) $institucion->inst_id_institucion, 422,
                    'La persona ya existe con otra adscripción: el modelo deriva la zona de PERSONA.PERS_ID_INSTITUCION y no se modifica. Use una persona con la adscripción de la zona.');
            }
            if (DB::table('comunicacion')->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))->whereRaw('lower(comu_valor) = ?', [$correo])
                ->when($persona !== null, fn ($q) => $q->where('comu_id_persona', '<>', $persona->pers_id_persona))->exists()) {
                throw ValidationException::withMessages(['correo' => 'El correo ya está registrado en otra persona.']);
            }
            $identificador = self::identificadorLibre($correo);
            if ($identificador === null) {
                throw ValidationException::withMessages(['correo' => 'El correo o su identificador local ya están en uso por otra cuenta: no se admite una cuenta ambigua.']);
            }
            $personaId = $persona !== null ? (int) $persona->pers_id_persona : DB::table('persona')->insertGetId([
                'pers_nombre' => trim($d['nombre']), 'pers_apellido_paterno' => trim($d['paterno']), 'pers_apellido_materno' => filled($d['materno'] ?? null) ? trim($d['materno']) : null,
                'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_id_institucion' => $institucion ? (int) $institucion->inst_id_institucion : null, 'pers_activo' => true,
            ], 'pers_id_persona');
            $usuario = DB::table('usuario')->insertGetId([
                'usua_id_persona' => $personaId, 'usua_id_rol' => $rol, 'usua_nombre' => $identificador,
                'usua_contrasenia' => Hash::make($contrasena), 'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO'),
            ], 'usua_id_usuario');
            if (!DB::table('comunicacion')->where('comu_id_persona', $personaId)->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))->whereRaw('lower(comu_valor) = ?', [$correo])->exists()) {
                DB::table('comunicacion')->insert(['comu_id_persona' => $personaId, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
            }

            return $usuario;
        });
        AutorizacionAdmin::auditar($r, 'alta_cuenta', $id, 'correcta', ['perfil' => $d['perfil'], 'zona' => $d['zona'] ?? null]);

        return ['id' => $id, 'correo' => $correo, 'perfil' => $d['perfil']];
    }

    // ------------------------------------------------------------------------------------------------ operaciones

    private function objetivo(Request $r, int $id): Cuenta
    {
        abort_if((int) $r->user()->usua_id_usuario === $id, 403, 'No puede modificar su propia cuenta desde este módulo.');
        $c = Cuenta::findOrFail($id);
        abort_if($c->tieneRegistroTecnico(), 403, 'Las cuentas técnicas no se gestionan como coordinación académica.');
        abort_unless(in_array($c->rol, self::PERFILES_GESTIONADOS, true), 403, 'Solo se gestionan cuentas de superusuario académico y de coordinador regional (las cuentas técnicas y de solicitantes no se gestionan desde este módulo).');

        return $c;
    }

    /** @return list<int> ids de usuario con registro de autorización técnica (no cuentan como coordinación nacional). */
    private function idsTecnicos(): array
    {
        try {
            return array_values(array_filter(array_map(fn ($r) => (int) preg_replace('/\D+/', '', basename($r)), app(\App\Services\Anfeca\AlmacenPrivado::class)->listar(AutorizacionTecnica::DIRECTORIO, 'cuenta_*.json'))));
        } catch (\Throwable) {
            return [];
        }
    }

    private function esUltimoSuperusuarioActivo(Cuenta $c): bool
    {
        return $c->rol === Cuenta::ROL_COORDINADOR_NACIONAL && $c->cuentaHabilitada()
            && DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')
                ->where('r.rol_nombre', Cuenta::ROL_COORDINADOR_NACIONAL)->whereIn('u.usua_estatus', ['ACTIVO', config('anfeca_8088.estatus_usuario.AUTORIZADO')])
                ->where('p.pers_activo', true)->where('u.usua_id_usuario', '<>', $c->usua_id_usuario)
                ->whereNotIn('u.usua_id_usuario', $this->idsTecnicos())->doesntExist();
    }

    public function desactivar(Request $r, int $id): array
    {
        $c = $this->objetivo($r, $id);
        abort_if(Cuenta::estatusHistorico((string) $c->usua_estatus), 409, 'La cuenta conserva el valor histórico DATOS_AUTORIZADOS: no se sobrescribe (se perdería la evidencia de la autorización personal). Requiere una operación institucional expresa.');
        abort_if($this->esUltimoSuperusuarioActivo($c), 409, 'No puede desactivarse la última cuenta de superusuario activa: el sistema quedaría sin administración nacional.');
        if ($c->rol === Cuenta::ROL_COORDINADOR_REGIONAL) {
            $res = $this->coordinadores->ejecutar($r->user(), $id, ['operacion' => 'desactivar', 'motivo' => self::MOTIVO]);
        } else {
            FacultadEmision::protegiendoEmision($id, function () use ($id) {   // OBS-E01: avanza la generación de la facultad de emisión (orden único de bloqueos)
                $u = DB::table('usuario')->where('usua_id_usuario', $id)->lockForUpdate()->first();
                abort_unless($u && Cuenta::estatusHabilitado((string) $u->usua_estatus), 409, 'La cuenta no se encuentra activa.');
                abort_if(Cuenta::estatusHistorico((string) $u->usua_estatus), 409, 'La cuenta conserva el valor histórico DATOS_AUTORIZADOS: no se sobrescribe (se perdería la evidencia de la autorización personal). Requiere una operación institucional expresa.');
                DB::table('usuario')->where('usua_id_usuario', $id)->update(['usua_estatus' => config('anfeca_8088.estatus_usuario.INACTIVO'), 'usua_contrasenia' => Hash::make(\Illuminate\Support\Str::password(32))]);
            });
            $res = ['id' => $id, 'estatus' => 'INACTIVO'];
        }
        AutorizacionAdmin::auditar($r, 'desactivar_cuenta', $id, 'correcta', ['rol' => $c->rol, 'estatus_anterior' => (string) $c->usua_estatus, 'estatus_nuevo' => 'INACTIVO']);

        return $res;
    }

    public function activar(Request $r, int $id, ?string $contrasena = null): array
    {
        $c = $this->objetivo($r, $id);
        if ($c->rol === Cuenta::ROL_COORDINADOR_REGIONAL) {
            $res = $this->coordinadores->ejecutar($r->user(), $id, ['operacion' => 'activar', 'motivo' => self::MOTIVO]);
        } else {
            abort_unless(filled($contrasena), 422, 'Indique una contraseña para reactivar la cuenta.');
            FacultadEmision::protegiendoEmision($id, function () use ($id, $contrasena) {   // OBS-E01: rehabilitar tampoco reactiva invitaciones anteriores
                $u = DB::table('usuario')->where('usua_id_usuario', $id)->lockForUpdate()->first();
                abort_unless($u && $u->usua_estatus === config('anfeca_8088.estatus_usuario.INACTIVO'), 409, 'La cuenta no se encuentra inactiva.');
                DB::table('usuario')->where('usua_id_usuario', $id)->update(['usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO'), 'usua_contrasenia' => Hash::make($contrasena)]);
            });
            $res = ['id' => $id, 'estatus' => 'ACTIVO'];
        }
        AutorizacionAdmin::auditar($r, 'activar_cuenta', $id, 'correcta', ['rol' => $c->rol, 'estatus_anterior' => (string) $c->usua_estatus, 'estatus_nuevo' => 'ACTIVO']);

        return $res;
    }

    /** Restablecimiento con contraseña elegida por la responsable técnica; invalida las sesiones abiertas de la cuenta (cambia el hash). */
    public function restablecer(Request $r, int $id, #[\SensitiveParameter] string $contrasena): array
    {
        $c = $this->objetivo($r, $id);
        DB::transaction(function () use ($id, $contrasena) {
            $u = DB::table('usuario')->where('usua_id_usuario', $id)->lockForUpdate()->first();
            abort_unless($u && Cuenta::estatusHabilitado((string) $u->usua_estatus), 409, 'La cuenta debe estar activa.');
            DB::table('usuario')->where('usua_id_usuario', $id)->update(['usua_contrasenia' => Hash::make($contrasena)]);
        });
        AutorizacionAdmin::auditar($r, 'restablecer_contrasena', $id, 'correcta', ['rol' => $c->rol]);

        return ['id' => $id, 'restablecida' => true];
    }

    /** Edición de datos administrativos (nombre y apellidos; en el regional, institución y zona vía el servicio existente). */
    public function editar(Request $r, int $id, array $d): array
    {
        $c = $this->objetivo($r, $id);
        if ($c->rol === Cuenta::ROL_COORDINADOR_REGIONAL) {
            $res = $this->coordinadores->ejecutar($r->user(), $id, ['operacion' => 'editar', 'motivo' => self::MOTIVO, 'nombre' => $d['nombre'], 'paterno' => $d['paterno'], 'materno' => $d['materno'] ?? null,
                'institucion' => $d['institucion'] ?? 0, 'zona' => $d['zona'] ?? 0]);
        } else {
            DB::table('persona')->where('pers_id_persona', $c->usua_id_persona)->update(['pers_nombre' => trim($d['nombre']), 'pers_apellido_paterno' => trim($d['paterno']),
                'pers_apellido_materno' => filled($d['materno'] ?? null) ? trim($d['materno']) : null]);
            $res = ['id' => $id];
        }
        AutorizacionAdmin::auditar($r, 'editar_cuenta', $id, 'correcta', ['rol' => $c->rol]);

        return $res;
    }

    public function nuevaLiga(Request $r, int $id): array
    {
        $c = $this->objetivo($r, $id);
        abort_unless($c->rol === Cuenta::ROL_COORDINADOR_REGIONAL, 409, 'La liga de activación aplica al coordinador regional.');
        $res = $this->coordinadores->ejecutar($r->user(), $id, ['operacion' => 'nueva_liga', 'motivo' => self::MOTIVO]);
        AutorizacionAdmin::auditar($r, 'nueva_liga', $id, 'correcta', ['rol' => $c->rol]);

        return $res;
    }
}
