<?php

namespace App\Console\Commands;

use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Alta de una cuenta de coordinación en PERSONA + USUARIO (+ COMUNICACION) con los roles INSTITUCIONALES existentes (no crea roles ni privilegios).
 *  - Nacional: ROL superusuario (coordinación nacional académica).
 *  - Regional: ROL coordinador; la zona la da la institución de la persona (--institucion).
 * Coexistencia: una persona existente se reutiliza sin modificarla (sin duplicar CURP/RFC); su cuenta de solicitante no se toca.
 * La contraseña se genera aleatoriamente y SOLO se anexa a un archivo fuera del proyecto con permisos 0600.
 * Nunca convierte cuentas de solicitantes ni personas con solicitudes.
 */
#[Signature('anfeca:coordinador-alta
    {correo : Correo de la cuenta}
    {rol : superusuario | coordinador_zona (perfil regional vigente: rol «coordinador»)}
    {--zona= : Número de zona 1 a 7 (solo coordinador_zona)}
    {--institucion= : ID de la institución de adscripción (solo coordinador_zona): define la zona y debe corresponder a --zona}
    {--nombre= : Nombre(s)}
    {--apellido= : Apellido paterno}
    {--apellido-materno= : Apellido materno}
    {--curp= : CURP de la persona coordinadora (PERSONA.PERS_CURP es obligatoria)}
    {--rfc= : RFC (PERSONA.PERS_RFC es obligatorio)}
    {--credenciales= : Archivo local fuera del proyecto donde se anexa la contraseña (0600)}
    {--restablecer : Genera una nueva contraseña para una cuenta de coordinación existente}')]
#[Description('Da de alta (o actualiza el rol de) una cuenta de coordinación ANFECA en el modelo oficial.')]
class AnfecaCoordinadorAlta extends Command
{
    public function handle(): int
    {
        $institucionId = 0;
        $correo = mb_strtolower(trim((string) $this->argument('correo')));
        $tipo = (string) $this->argument('rol');
        $zona = $this->option('zona');
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
            return $this->fallo('El correo no es válido.');
        }
        if ($tipo === Cuenta::ROL_COORDINADOR_NACIONAL) {
            if ($zona !== null) {
                return $this->fallo('La coordinación nacional abarca todas las zonas: no admite --zona.');
            }
            $rol = Cuenta::ROL_COORDINADOR_NACIONAL;
        } elseif ($tipo === 'coordinador_zona') {
            if (!preg_match('/^[1-7]$/', (string) $zona)) {
                return $this->fallo('Indique --zona con un número de 1 a 7.');
            }
            // F17.1 (H-F17-01): el perfil regional vigente es el rol «coordinador» (igual que el alta por interfaz); la zona NO está en el
            // nombre del rol, la determina la institución de adscripción de la persona (PERSONA.PERS_ID_INSTITUCION → INSTITUCION.INST_ZONA).
            $institucionId = (int) $this->option('institucion');
            $institucion = $institucionId > 0 ? DB::table('institucion')->where('inst_id_institucion', $institucionId)->first() : null;
            if (!$institucion) {
                return $this->fallo('Indique --institucion con el ID de la institución de adscripción (define la zona del coordinador regional).');
            }
            $resolucion = app(\App\Services\Zonas\ZonasAnfeca::class)->resolver(null, null, null, $institucion->inst_zona);
            if (!$resolucion->clasificada() || !empty($resolucion->advertencias) || (int) $resolucion->numero !== (int) $zona) {
                return $this->fallo('La institución no corresponde a la zona indicada.');
            }
            $rol = Cuenta::ROL_COORDINADOR_REGIONAL;
        } else {
            return $this->fallo('Rol no permitido. Use superusuario o coordinador_zona.');
        }

        $existente = Cuenta::query()->whereRaw('lower(usua_nombre) = ?', [$correo])->first();
        if ($existente && !$existente->esCoordinador()) {
            // Otra cuenta (p. ej. de solicitante) usa ese correo: NO se toca ni se convierte. Se creará una cuenta independiente (coexistencia) con el identificador local.
            $existente = null;
        }
        if ($existente && DB::table('solicitud')->where('soli_id_persona', $existente->usua_id_persona)->exists()) {
            return $this->fallo('La persona tiene solicitudes de certificación: no se modifica.');
        }
        $generar = !$existente || $this->option('restablecer');
        $archivo = (string) $this->option('credenciales');
        if ($generar) {
            $real = $archivo === '' ? false : realpath(dirname($archivo));
            if ($real === false || str_starts_with($real.'/', rtrim(base_path(), '/').'/')) {
                return $this->fallo('Indique --credenciales en un directorio existente FUERA del proyecto.');
            }
        }
        if (!$existente) {
            $curp = mb_strtoupper(trim((string) $this->option('curp')));
            $rfc = mb_strtoupper(trim((string) $this->option('rfc')));
            if (!preg_match('/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/', $curp) || mb_strlen($rfc) < 12 || mb_strlen($rfc) > 13
                || blank($this->option('nombre'))) {
                return $this->fallo('Para una cuenta nueva indique --nombre, --curp (18) y --rfc (12-13).');
            }
        }

        $contrasena = $generar ? Str::password(20) : null;
        try {
        DB::transaction(function () use ($existente, $correo, $rol, $contrasena, $institucionId) {
            $rolId = Catalogo::rol($rol);
            if ($existente) {
                $cambios = ['usua_id_rol' => $rolId];
                if ($contrasena) {
                    $cambios['usua_contrasenia'] = Hash::make($contrasena);
                }
                DB::table('usuario')->where('usua_id_usuario', $existente->usua_id_usuario)->update($cambios);
                if ($rol === Cuenta::ROL_COORDINADOR_REGIONAL && $institucionId > 0) {
                    DB::table('persona')->where('pers_id_persona', $existente->usua_id_persona)->update(['pers_id_institucion' => $institucionId]);
                }

                return;
            }
            // COEXISTENCIA: si la persona ya existe (p. ej. como solicitante) se REUTILIZA sin modificarla; se agrega solo la cuenta. No se duplican CURP ni RFC.
            $curp = mb_strtoupper(trim((string) $this->option('curp')));
            $rfc = mb_strtoupper(trim((string) $this->option('rfc')));
            $previa = DB::table('persona')->whereRaw('upper(pers_curp) = ?', [$curp])->first();
            if ($previa !== null && (!$previa->pers_activo || mb_strtoupper((string) $previa->pers_rfc) !== $rfc
                || ($rol === Cuenta::ROL_COORDINADOR_REGIONAL && (int) $previa->pers_id_institucion !== $institucionId))) {
                throw new \RuntimeException('La persona ya existe con otro RFC, inactiva o con otra adscripción: no se modifica (la zona del regional sale de PERSONA.PERS_ID_INSTITUCION).');
            }
            if ($previa === null && DB::table('persona')->whereRaw('upper(pers_rfc) = ?', [$rfc])->exists()) {
                throw new \RuntimeException('El RFC ya está registrado con otra CURP.');
            }
            $identificador = \App\Services\Admin\CuentasAdmin::identificadorLibre($correo);
            if ($identificador === null) {
                throw new \RuntimeException('El correo o su identificador local ya están en uso: no se admite una cuenta ambigua.');
            }
            $persona = $previa !== null ? (int) $previa->pers_id_persona : DB::table('persona')->insertGetId([
                'pers_id_institucion' => $institucionId > 0 ? $institucionId : null,
                'pers_nombre' => trim((string) $this->option('nombre')),
                'pers_apellido_paterno' => $this->option('apellido') ?: null,
                'pers_apellido_materno' => $this->option('apellido-materno') ?: null,
                'pers_curp' => $curp,
                'pers_rfc' => $rfc,
                'pers_activo' => true,
            ], 'pers_id_persona');
            DB::table('usuario')->insert([
                'usua_id_persona' => $persona,
                'usua_id_rol' => $rolId,
                'usua_nombre' => $identificador,
                'usua_contrasenia' => Hash::make($contrasena),
                'usua_estatus' => config('anfeca_8088.estatus_usuario.ACTIVO'),
            ]);
            if (DB::table('comunicacion')->where('comu_id_persona', $persona)->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))->whereRaw('lower(comu_valor) = ?', [$correo])->exists()) {
                return;
            }
            DB::table('comunicacion')->insert([
                'comu_id_persona' => $persona,
                'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'),
                'comu_valor' => $correo,
                'comu_visible' => true,
            ]);
        });
        } catch (\RuntimeException $e) {
            return $this->fallo($e->getMessage());
        }
        if ($contrasena) {
            file_put_contents($archivo, "{$correo}\t{$contrasena}\n", FILE_APPEND | LOCK_EX);
            chmod($archivo, 0600);
        }
        $this->info(($existente ? 'Cuenta actualizada' : 'Cuenta creada').": {$correo} ({$rol}).".($contrasena ? " Contraseña anexada a {$archivo}." : ''));

        return self::SUCCESS;
    }

    private function fallo(string $mensaje): int
    {
        $this->error($mensaje);

        return self::FAILURE;
    }
}
