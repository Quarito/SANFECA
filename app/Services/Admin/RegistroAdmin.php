<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class RegistroAdmin
{
    /** El llamador debe mantener la transacción y el bloqueo de inicialización. */
    public static function crear(string $correo, #[\SensitiveParameter] array $d, bool $independiente = false, bool $aliasTecnico = false, ?string $alias = null): array
    {
        $curp = mb_strtoupper(trim($d['curp']));
        $rfc = mb_strtoupper(trim($d['rfc']));
        $rolId = DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->value('rol_id_rol');
        if (!$rolId) {
            throw new \DomainException('rol_admin_no_existe');   // el rol institucional `admin` (ID 4) debe EXISTIR: la activación no crea roles
        }
        // COEXISTENCIA: la persona (CURP/RFC) se REUTILIZA si ya existe (p. ej. como solicitante) sin modificar sus datos ni su cuenta; se agrega una cuenta nueva.
        // Una cuenta existente nunca se convierte (ni se cambia su rol, credencial o identificador).
        $persona = DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->first();
        if ($persona !== null && (!$persona->pers_activo || mb_strtoupper((string) $persona->pers_rfc) !== $rfc)) {
            throw new \DomainException('datos_duplicados');   // CURP existente con RFC distinto o persona inactiva: no se toca
        }
        if ($persona === null && (DB::table('persona')->whereRaw('upper(pers_rfc) = ?', [$rfc])->exists())) {
            throw new \DomainException('datos_duplicados');
        }
        if ($independiente && $persona !== null && DB::table('usuario')->where('usua_id_persona', $persona->pers_id_persona)
            ->where('usua_id_rol', $rolId)->exists()) {
            throw new \DomainException('cuenta_admin_existente');
        }
        $identificador = $alias !== null ? CuentasAdmin::aliasLibre($alias) : CuentasAdmin::identificadorLibre($correo);
        if ($aliasTecnico && $identificador === null) {
            $local = explode('@', $correo, 2)[0];
            $identificador = CuentasAdmin::identificadorLibre(substr($local, 0, 58).'.admin@alias.invalid');
        }
        if ($identificador === null) {
            throw new \DomainException('identificador_no_disponible');
        }
        $personaId = $persona !== null ? (int) $persona->pers_id_persona : DB::table('persona')->insertGetId([
            'pers_nombre' => trim($d['nombre']), 'pers_apellido_paterno' => trim($d['apellido']), 'pers_apellido_materno' => ($d['apellido_materno'] ?? null) ?: null,
            'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true,
        ], 'pers_id_persona');
        $usuarioId = DB::table('usuario')->insertGetId(['usua_id_persona' => $personaId, 'usua_id_rol' => $rolId, 'usua_nombre' => $identificador,
            'usua_contrasenia' => Hash::make($d['password']), 'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO')], 'usua_id_usuario');
        if (!DB::table('comunicacion')->where('comu_id_persona', $personaId)->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))->whereRaw('lower(comu_valor) = ?', [$correo])->exists()) {
            DB::table('comunicacion')->insert(['comu_id_persona' => $personaId, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
        }

        return [$usuarioId, $personaId];
    }
}
