<?php

namespace App\Console\Commands;

use App\Models\Cuenta;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * F17.1 · C02 · Diagnóstico de SOLO LECTURA de la compatibilidad de los perfiles regionales (sin datos personales).
 * Perfil regional vigente: rol «coordinador», zona por la institución de la persona. Las cuentas con roles heredados `coordinador_zona_N`
 * NO se reconocen como coordinadoras (no se habilitan automáticamente); este informe las lista para decidirlas una por una.
 *   php /ruta/artisan anfeca:coordinadores-compatibilidad [--json]
 */
class CoordinadoresCompatibilidadAnfeca extends Command
{
    protected $signature = 'anfeca:coordinadores-compatibilidad {--json : Salida JSON}';

    protected $description = 'Informa (solo lectura) el estado de los perfiles regionales y las cuentas con roles heredados (F17.1).';

    public function handle(ZonasAnfeca $zonas): int
    {
        $rolVigente = DB::table('rol')->where('rol_nombre', Cuenta::ROL_COORDINADOR_REGIONAL)->value('rol_id_rol');
        $privilegiosVigente = $rolVigente ? DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')->where('rp.ropr_id_rol', $rolVigente)->pluck('p.priv_nombre')->all() : [];
        $requeridos = ['consultar_solicitudes', 'consultar_expedientes'];
        $cuentas = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')->leftJoin('institucion as i', 'i.inst_id_institucion', '=', 'p.pers_id_institucion')
            ->where(fn ($q) => $q->where('r.rol_nombre', 'like', Cuenta::PREFIJO_COORDINADOR_ZONA.'%')->orWhere('r.rol_nombre', Cuenta::ROL_COORDINADOR_REGIONAL))
            ->orderBy('u.usua_id_usuario')->get(['u.usua_id_usuario as id', 'r.rol_nombre as rol', 'u.usua_estatus as estatus', 'p.pers_activo as persona_activa', 'i.inst_zona as zona_inst']);
        $filas = $cuentas->map(function ($c) use ($zonas, $rolVigente, $privilegiosVigente, $requeridos) {
            $zonaInst = $zonas->resolver(null, null, null, $c->zona_inst);
            $legado = str_starts_with($c->rol, Cuenta::PREFIJO_COORDINADOR_ZONA);
            $zonaRol = $legado ? (int) substr($c->rol, strlen(Cuenta::PREFIJO_COORDINADOR_ZONA)) : null;
            $privFaltan = $legado ? ['(rol heredado: no reconocido)'] : array_values(array_diff($requeridos, $privilegiosVigente));

            return [
                'usuario_id' => (int) $c->id, 'rol' => $c->rol, 'perfil' => $legado ? 'HEREDADO (no reconocido como coordinador)' : 'vigente', 'estatus' => $c->estatus,
                'persona_activa' => $c->persona_activa, 'zona_por_institucion' => $zonaInst->clasificada() ? $zonaInst->numero : null, 'zona_implicita_en_rol' => $zonaRol,
                'coincide_zona' => $zonaRol === null ? null : ($zonaInst->clasificada() ? (int) $zonaInst->numero === $zonaRol : false),
                'opera_hoy' => !$legado && $privFaltan === [] && Cuenta::estatusHabilitado((string) $c->estatus) && $c->persona_activa !== false && $zonaInst->clasificada(),
                'faltan' => $privFaltan,
                'accion_propuesta' => $legado ? 'Decisión institucional por cuenta: asignar el rol «coordinador» y la institución de adscripción (ver PROPUESTA_ROLES_REGIONALES.md); no se convierte automáticamente' : ($privFaltan !== [] ? 'Registrar los privilegios del rol «coordinador» (propuesta institucional)' : ($zonaInst->clasificada() ? 'ninguna' : 'Asignar institución con zona válida')),
            ];
        })->all();
        $r = ['rol_vigente_existe' => (bool) $rolVigente, 'privilegios_del_rol_vigente' => $privilegiosVigente, 'privilegios_requeridos' => $requeridos, 'cuentas' => $filas,
            'nota' => 'Compatibilidad: el perfil regional vigente es «coordinador»; la zona sale de la institución. Sin conversión automática de cuentas históricas.'];
        $this->line(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
