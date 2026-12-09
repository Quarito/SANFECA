<?php

namespace App\Console\Commands;

use App\Models\Cuenta;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use App\Services\Anfeca\Catalogo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * F17-02 · Alta inicial y RECUPERACIÓN de la cuenta del perfil técnico `admin` (la única vía de alta: la interfaz no crea cuentas `admin`).
 *   php /ruta/artisan anfeca:admin-alta correo@dominio --nombre=… --apellido=… --curp=… --rfc=… --credenciales=/ruta/fuera/del/proyecto/credenciales.txt
 *   php /ruta/artisan anfeca:admin-alta correo@dominio --credenciales=… --restablecer [--reactivar]     (recuperación)
 * Reglas: el rol `admin` y el privilegio `admin_tecnico` deben existir ya en ROL/ROL_PRIVILEGIO (los registra la institución; no se crean aquí);
 * la contraseña es aleatoria y SOLO se anexa a un archivo 0600 fuera del proyecto (nunca se imprime); no convierte cuentas de otros perfiles
 * ni personas con solicitudes; tras el alta/recuperación verifica que la cuenta pueda ingresar efectivamente; el correo no se escribe en el código.
 */
class AdminAltaAnfeca extends Command
{
    protected $signature = 'anfeca:admin-alta
        {correo : Correo de la cuenta técnica}
        {--nombre= : Nombre(s)} {--apellido= : Apellido paterno} {--apellido-materno= : Apellido materno}
        {--curp= : CURP} {--rfc= : RFC}
        {--credenciales= : Archivo local FUERA del proyecto donde se anexa la contraseña (0600)}
        {--restablecer : Recuperación: genera una contraseña nueva para la cuenta admin existente}
        {--reactivar : Con --restablecer, reactiva una cuenta admin INACTIVA}';

    protected $description = 'Alta inicial y recuperación de la cuenta del perfil técnico admin (F17-02).';

    public function handle(): int
    {
        $correo = mb_strtolower(trim((string) $this->argument('correo')));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
            return $this->fallo('El correo no es válido.');
        }
        $rolId = DB::table('rol')->where('rol_nombre', Cuenta::ROL_ADMIN)->value('rol_id_rol');
        if (!$rolId) {
            return $this->fallo("El rol «admin» no existe en ROL. Su registro requiere autorización institucional (docs/fase17/PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md); este comando no lo crea.");
        }
        $faltan = array_diff([AutorizacionAdmin::PRIVILEGIO_TECNICO], DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')->where('rp.ropr_id_rol', $rolId)->pluck('p.priv_nombre')->all());
        if ($faltan !== []) {
            return $this->fallo('El rol «admin» no tiene el privilegio «admin_tecnico» en ROL_PRIVILEGIO: la cuenta no podría operar. Regístrelo con autorización institucional.');
        }
        $archivo = (string) $this->option('credenciales');
        $real = $archivo === '' ? false : realpath(dirname($archivo));
        if ($real === false || str_starts_with($real.'/', rtrim(base_path(), '/').'/') || str_starts_with($real.'/', rtrim(public_path(), '/').'/')) {
            return $this->fallo('Indique --credenciales en un directorio existente FUERA del proyecto.');
        }

        $existente = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$correo])->first();
        if ($existente && !$existente->esAdminTecnico()) {
            return $this->fallo('El correo pertenece a una cuenta que no es del perfil técnico: no se modifica.');
        }
        if ($existente && !$this->option('restablecer')) {
            return $this->fallo('La cuenta admin ya existe. Para recuperar el acceso use --restablecer (y --reactivar si está inactiva).');
        }
        if (!$existente && $this->option('restablecer')) {
            return $this->fallo('No existe una cuenta admin con ese correo.');
        }
        if (!$existente) {
            $curp = mb_strtoupper(trim((string) $this->option('curp'))); $rfc = mb_strtoupper(trim((string) $this->option('rfc')));
            if (!preg_match('/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/', $curp) || mb_strlen($rfc) < 12 || mb_strlen($rfc) > 13 || blank($this->option('nombre')) || blank($this->option('apellido'))) {
                return $this->fallo('Para una cuenta nueva indique --nombre, --apellido, --curp (18) y --rfc (12-13).');
            }
            if (DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->exists() || DB::table('persona')->whereRaw('upper(pers_rfc) = ?', [$rfc])->exists()
                || DB::table('comunicacion')->whereRaw('lower(comu_valor) = ?', [$correo])->exists()) {
                return $this->fallo('La CURP, el RFC o el correo ya están registrados: no se crea una cuenta duplicada.');
            }
        } elseif (DB::table('solicitud')->where('soli_id_persona', $existente->usua_id_persona)->exists()) {
            return $this->fallo('La persona tiene solicitudes de certificación: no se modifica.');
        }

        $contrasena = Str::password(24);
        DB::transaction(function () use ($existente, $correo, $rolId, $contrasena) {
            if ($existente) {
                $cambios = ['usua_contrasenia' => Hash::make($contrasena)];
                if ($this->option('reactivar')) {
                    $cambios['usua_estatus'] = config('anfeca_8088.estatus_usuario.ACTIVO');
                }
                DB::table('usuario')->where('usua_id_usuario', $existente->usua_id_usuario)->update($cambios);

                return;
            }
            $persona = DB::table('persona')->insertGetId([
                'pers_nombre' => trim((string) $this->option('nombre')), 'pers_apellido_paterno' => trim((string) $this->option('apellido')),
                'pers_apellido_materno' => $this->option('apellido-materno') ?: null, 'pers_curp' => mb_strtoupper(trim((string) $this->option('curp'))),
                'pers_rfc' => mb_strtoupper(trim((string) $this->option('rfc'))), 'pers_activo' => true,
            ], 'pers_id_persona');
            DB::table('usuario')->insert(['usua_id_persona' => $persona, 'usua_id_rol' => $rolId, 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make($contrasena), 'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO')]);
            DB::table('comunicacion')->insert(['comu_id_persona' => $persona, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
        });

        // Verificación efectiva: la cuenta debe poder ingresar (credencial, estatus, persona, rol y privilegio).
        $cuenta = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$correo])->first();
        $proveedor = new ProveedorCuentas(app('hash'), Cuenta::class);
        if (!$cuenta || !$proveedor->validateCredentials($cuenta, ['password' => $contrasena]) || !AutorizacionAdmin::puedeAcceder($cuenta)) {
            return $this->fallo('La cuenta se registró pero la verificación de acceso falló: ejecute «anfeca:acceso» y revise el rol y los privilegios.');
        }
        file_put_contents($archivo, "{$correo}\t{$contrasena}\n", FILE_APPEND | LOCK_EX);
        chmod($archivo, 0600);
        $this->info(($existente ? 'Cuenta recuperada' : 'Cuenta creada').": {$correo} (admin). Acceso verificado. Contraseña anexada a {$archivo} (no se muestra).");

        return self::SUCCESS;
    }

    private function fallo(string $m): int
    {
        $this->error($m);

        return self::FAILURE;
    }
}
