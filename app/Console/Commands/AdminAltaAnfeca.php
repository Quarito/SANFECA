<?php

namespace App\Console\Commands;

use App\Models\Cuenta;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * RECUPERACIÓN EXCEPCIONAL del acceso de una cuenta técnica (Fase 17.2). Ya NO da de alta cuentas ni roles: el perfil técnico es el rol admin (ID 4, autorizado) con autorización FIRMADA
 * (se crea por la activación inicial `/activacion-admin` o con una autorización firmada por la institución para una cuenta existente). Este comando solo genera una
 * contraseña nueva para una cuenta que YA tiene autorización técnica vigente.
 *   php /ruta/artisan anfeca:admin-alta <identificador> --credenciales=/ruta/fuera/del/proyecto/credenciales.txt [--reactivar]
 * La contraseña es aleatoria y SOLO se anexa a un archivo 0600 fuera del proyecto (nunca se imprime). No crea ni modifica personas, roles ni catálogos.
 */
class AdminAltaAnfeca extends Command
{
    protected $signature = 'anfeca:admin-alta
        {identificador : Identificador de la cuenta técnica (USUARIO.USUA_NOMBRE)}
        {--credenciales= : Archivo local FUERA del proyecto donde se anexa la contraseña (0600)}
        {--reactivar : Reactiva una cuenta técnica INACTIVA}';

    protected $description = 'Recuperación excepcional de una cuenta técnica con autorización firmada vigente (no crea cuentas ni roles).';

    public function handle(): int
    {
        $id = mb_strtolower(trim((string) $this->argument('identificador')));
        $cuenta = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$id])->get();
        if ($cuenta->count() !== 1) {
            return $this->fallo('El identificador no corresponde a exactamente una cuenta.');
        }
        $c = $cuenta->first();
        if ($c->rol !== Cuenta::ROL_ADMIN || !$c->tienePrivilegio(Cuenta::PRIV_ADMIN_TECNICO)) {
            return $this->fallo('La recuperación exige el rol Admin y su privilegio institucional.');
        }
        // La autorización se evalúa SIN exigir cuenta habilitada para poder reactivar: debe existir el registro y estar firmado/vinculado a ESTA cuenta.
        $ev = AutorizacionTecnica::evaluar($c);
        $recuperable = $ev['ok'] || ($this->option('reactivar') && in_array($ev['motivo'], ['cuenta_no_habilitada'], true));
        if (!$recuperable) {
            return $this->fallo('La cuenta no tiene una autorización técnica vigente ('.$ev['motivo'].'): no se modifica. La autorización la emite la institución.');
        }
        $archivo = (string) $this->option('credenciales');
        $real = $archivo === '' ? false : realpath(dirname($archivo));
        if ($real === false || str_starts_with($real.'/', rtrim(base_path(), '/').'/') || str_starts_with($real.'/', rtrim(public_path(), '/').'/')) {
            return $this->fallo('Indique --credenciales en un directorio existente FUERA del proyecto.');
        }
        $contrasena = Str::password(24);
        $cambios = ['usua_contrasenia' => Hash::make($contrasena)];
        if ($this->option('reactivar')) {
            $cambios['usua_estatus'] = config('anfeca_8088.estatus_usuario.ACTIVO');
        }
        DB::table('usuario')->where('usua_id_usuario', $c->usua_id_usuario)->update($cambios);
        AutorizacionTecnica::olvidar();
        $c = Cuenta::find($c->usua_id_usuario);
        if (!(new ProveedorCuentas(app('hash'), Cuenta::class))->validateCredentials($c, ['password' => $contrasena]) || !\App\Services\Admin\AutorizacionAdmin::puedeAcceder($c)) {
            return $this->fallo('La contraseña se actualizó pero la verificación de acceso falló: ejecute «anfeca:acceso» (estatus, persona y autorización técnica).');
        }
        file_put_contents($archivo, "{$c->usua_nombre}\t{$contrasena}\n", FILE_APPEND | LOCK_EX);
        chmod($archivo, 0600);
        $this->info("Cuenta técnica recuperada: {$c->usua_nombre}. Acceso verificado. Contraseña anexada a {$archivo} (no se muestra).");

        return self::SUCCESS;
    }

    private function fallo(string $m): int
    {
        $this->error($m);

        return self::FAILURE;
    }
}
