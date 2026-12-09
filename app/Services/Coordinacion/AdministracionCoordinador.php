<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class AdministracionCoordinador
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly ZonasAnfeca $zonas
    ) {}

    public function ejecutar(
        Cuenta $actor,
        int $id,
        array $datos
    ): array {
        // F17-02: el perfil técnico ((rol admin con la facultad firmada `usuarios`)) también puede administrar coordinadores regionales.
        if (!\App\Services\Admin\AutorizacionAdmin::administraUsuarios($actor)) {
            $this->edicion->autorizarUsuario($actor);
        }

        abort_if(
            (int) $actor->usua_id_usuario === $id,
            403,
            'No puede modificar su propia cuenta.'
        );

        $resultado = DB::transaction(function () use (
            $id, $datos
        ) {
            $referencia = DB::table('usuario')
                ->where('usua_id_usuario', $id)
                ->first();

            abort_unless($referencia, 404);

            $persona = DB::table('persona')
                ->where(
                    'pers_id_persona',
                    $referencia->usua_id_persona
                )
                ->lockForUpdate()
                ->first();

            abort_unless($persona, 404);

            $usuario = DB::table('usuario')
                ->where('usua_id_usuario', $id)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $usuario
                && $usuario->usua_id_persona ===
                    $referencia->usua_id_persona,
                409
            );

            $rol = DB::table('rol')
                ->where('rol_id_rol', $usuario->usua_id_rol)
                ->value('rol_nombre');

            abort_unless(
                $rol === Cuenta::ROL_COORDINADOR_REGIONAL,
                403,
                'Solo se administran coordinadores regionales.'
            );

            abort_if(
                DB::table('solicitud')
                    ->where(
                        'soli_id_persona',
                        $usuario->usua_id_persona
                    )->exists(),
                409,
                'La persona tiene expedientes de certificación asociados.'
            );

            abort_if(
                DB::table('usuario')
                    ->where(
                        'usua_id_persona',
                        $usuario->usua_id_persona
                    )
                    ->where('usua_id_usuario', '<>', $id)
                    ->exists(),
                409,
                'La persona está vinculada a otra cuenta.'
            );

            $activo = config(
                'anfeca_8088.estatus_usuario.ACTIVO'
            );

            $inactivo = config(
                'anfeca_8088.estatus_usuario.INACTIVO'
            );

            abort_unless(
                filled($activo) && filled($inactivo)
                && $activo !== $inactivo,
                409
            );

            $operacion = $datos['operacion'];
            $emitirLiga = false;
            $cambios = [];

            switch ($operacion) {
                case 'editar':

                    $institucion = DB::table('institucion')
                        ->where(
                            'inst_id_institucion',
                            $datos['institucion']
                        )
                        ->first();

                    abort_unless($institucion, 422);

                    $zona = $this->zonas->resolver(
                        null, null, null,
                        $institucion->inst_zona
                    );

                    abort_unless(
                        $zona->clasificada()
                        && empty($zona->advertencias)
                        && (int) $zona->numero ===
                            (int) $datos['zona'],
                        422,
                        'La institución no corresponde a la zona.'
                    );

                    DB::table('persona')
                        ->where(
                            'pers_id_persona',
                            $usuario->usua_id_persona
                        )
                        ->update([
                            'pers_nombre' =>
                                trim($datos['nombre']),
                            'pers_apellido_paterno' =>
                                trim($datos['paterno']),
                            'pers_apellido_materno' =>
                                $datos['materno'] ?? null,
                            'pers_id_institucion' =>
                                (int) $datos['institucion'],
                        ]);

                    $cambios['institucion_anterior'] =
                        $persona->pers_id_institucion;

                    $cambios['institucion_nueva'] =
                        (int) $datos['institucion'];

                    // Revocar sesiones anteriores si cambia
                    // la institución que determina el alcance.

                    if ((int) $persona->pers_id_institucion
                        !== (int) $datos['institucion']) {

                        $nueva = Str::password(20);

                        DB::table('usuario')
                            ->where('usua_id_usuario', $id)
                            ->update([
                                'usua_contrasenia' =>
                                    Hash::make($nueva),
                            ]);

                        if (Cuenta::estatusHabilitado((string) $usuario->usua_estatus)) {
                            $emitirLiga = true;   // el alcance cambió: se revocan sesiones y se envía liga nueva
                        }
                    }

                    break;

                case 'restablecer':
                case 'nueva_liga':

                    abort_unless(
                        Cuenta::estatusHabilitado((string) $usuario->usua_estatus),
                        409,
                        'La cuenta debe estar activa.'
                    );

                    // Contraseña aleatoria desconocida: invalida ligas y sesiones anteriores; el acceso se recupera
                    // solo con la liga nueva (24 h, un uso).
                    DB::table('usuario')
                        ->where('usua_id_usuario', $id)
                        ->update([
                            'usua_contrasenia' =>
                                Hash::make(Str::password(32)),
                        ]);

                    $emitirLiga = true;

                    break;

                case 'desactivar':

                    abort_unless(
                        Cuenta::estatusHabilitado((string) $usuario->usua_estatus),
                        409,
                        'La cuenta no se encuentra activa.'
                    );

                    abort_if(
                        Cuenta::estatusHistorico((string) $usuario->usua_estatus),
                        409,
                        'La cuenta conserva el valor histórico DATOS_AUTORIZADOS: no se sobrescribe (se perdería la evidencia de la autorización personal). Requiere una operación institucional expresa.'
                    );

                    DB::table('usuario')
                        ->where('usua_id_usuario', $id)
                        ->update([
                            'usua_estatus' => $inactivo,
                            'usua_contrasenia' =>
                                Hash::make(Str::password(32)),
                        ]);

                    break;

                case 'activar':

                    abort_unless(
                        $usuario->usua_estatus === $inactivo,
                        409,
                        'La cuenta no se encuentra inactiva.'
                    );

                    abort_unless(
                        $persona->pers_activo
                        && $persona->pers_id_institucion,
                        409,
                        'La persona no tiene adscripción válida.'
                    );

                    $zona = $this->zonas->deInstitucion(
                        (int) $persona->pers_id_institucion
                    );

                    abort_unless(
                        $zona->clasificada()
                        && empty($zona->advertencias),
                        409,
                        'Debe asignar una zona válida.'
                    );

                    DB::table('usuario')
                        ->where('usua_id_usuario', $id)
                        ->update([
                            'usua_estatus' => $activo,
                            'usua_contrasenia' =>
                                Hash::make(Str::password(32)),
                        ]);

                    $emitirLiga = true;

                    break;

                default:
                    abort(422, 'Operación no permitida.');
            }

            return [
                'id' => $id,
                'correo' => $usuario->usua_nombre,
                'emitir_liga' => $emitirLiga,
                'operacion' => $operacion,
                'estado_anterior' => $usuario->usua_estatus,
                'cambios' => $cambios,
            ];
        });

        Log::notice('COORD028: administración regional', [
            'actor' => $actor->usua_id_usuario,
            'coordinador' => $id,
            'operacion' => $datos['operacion'],
            'motivo' => $datos['motivo'],
            'estado_anterior' => $resultado['estado_anterior'],
            'cambios' => $resultado['cambios'],
        ]);

        // Después del commit. Sin contraseñas visibles: solo se informa si la liga pudo enviarse.
        $resultado['enlace_enviado'] = $resultado['emitir_liga']
            ? app(\App\Services\Anfeca\Autenticacion\RecuperacionCuentas::class)->enviarActivacionCoordinador($id)
            : null;
        unset($resultado['emitir_liga']);

        return $resultado;
    }
}
