<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RegistroCoordinador
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly ZonasAnfeca $zonas
    ) {}

    public function registrar(Cuenta $actor, array $datos): array
    {
        $this->edicion->autorizarUsuario($actor);

        $correo = mb_strtolower(trim($datos['correo']));
        $curp = mb_strtoupper(trim($datos['curp']));
        $rfc = mb_strtoupper(trim($datos['rfc']));

        // Contraseña aleatoria que nadie conoce ni ve: el acceso se habilita solo con la liga de activación (24 h, un uso).
        $contrasena = Str::password(32);

        $resultado = DB::transaction(function () use (
            $datos, $correo, $curp, $rfc, $contrasena
        ) {
            DB::statement(
                'LOCK TABLE persona IN SHARE ROW EXCLUSIVE MODE'
            );

            DB::statement(
                'LOCK TABLE usuario IN SHARE ROW EXCLUSIVE MODE'
            );

            DB::statement(
                'LOCK TABLE comunicacion IN SHARE ROW EXCLUSIVE MODE'
            );

            $institucion = DB::table('institucion')
                ->where(
                    'inst_id_institucion',
                    $datos['institucion']
                )
                ->lockForUpdate()
                ->first();

            abort_unless(
                $institucion,
                422,
                'Institución no encontrada.'
            );

            $zona = $this->zonas->resolver(
                null,
                null,
                null,
                $institucion->inst_zona
            );

            abort_unless(
                $zona->clasificada()
                && $zona->numero === (int) $datos['zona']
                && empty($zona->advertencias),
                422,
                'La institución no corresponde a la zona seleccionada.'
            );

            if (DB::table('usuario')
                ->whereRaw('lower(usua_nombre) = ?', [$correo])
                ->exists()
                || DB::table('comunicacion')
                    ->whereIn(
                        'comu_id_tipo_comunicacion',
                        Catalogo::tiposComunicacion('CORREO')
                    )
                    ->whereRaw('lower(comu_valor) = ?', [$correo])
                    ->exists()) {

                throw ValidationException::withMessages([
                    'correo' => 'El correo ya está registrado.',
                ]);
            }

            if (DB::table('persona')
                ->whereRaw('upper(pers_curp) = ?', [$curp])
                ->exists()) {

                throw ValidationException::withMessages([
                    'curp' => 'La CURP ya está registrada.',
                ]);
            }

            if (DB::table('persona')
                ->whereRaw('upper(pers_rfc) = ?', [$rfc])
                ->exists()) {

                throw ValidationException::withMessages([
                    'rfc' => 'El RFC ya está registrado.',
                ]);
            }

            $rol = Catalogo::rol(
                Cuenta::ROL_COORDINADOR_REGIONAL
            );

            abort_unless($rol, 409);

            // El alta no concede privilegios automáticamente.
            // Una cuenta sin privilegios permanece bloqueada.

            $estado = config(
                'anfeca_8088.estatus_usuario.ACTIVO'
            );

            abort_unless(filled($estado), 409);

            $persona = DB::table('persona')->insertGetId([
                'pers_nombre' => trim($datos['nombre']),
                'pers_apellido_paterno' =>
                    $datos['paterno'] ?? null,
                'pers_apellido_materno' =>
                    $datos['materno'] ?? null,
                'pers_curp' => $curp,
                'pers_rfc' => $rfc,
                'pers_id_institucion' =>
                    (int) $datos['institucion'],
                'pers_activo' => true,
            ], 'pers_id_persona');

            $usuario = DB::table('usuario')->insertGetId([
                'usua_id_persona' => $persona,
                'usua_id_rol' => $rol,
                'usua_nombre' => $correo,
                'usua_contrasenia' => Hash::make($contrasena),
                'usua_estatus' => $estado,
            ], 'usua_id_usuario');

            DB::table('comunicacion')->insert([
                'comu_id_persona' => $persona,
                'comu_id_tipo_comunicacion' =>
                    Catalogo::tipoComunicacion('CORREO'),
                'comu_valor' => $correo,
                'comu_visible' => true,
            ]);

            if (filled($datos['telefono'] ?? null)) {
                DB::table('comunicacion')->insert([
                    'comu_id_persona' => $persona,
                    'comu_id_tipo_comunicacion' =>
                        Catalogo::tipoComunicacion('TEL_CELULAR'),
                    'comu_valor' => $datos['telefono'],
                    'comu_visible' => true,
                ]);
            }

            return [
                'id' => $usuario,
                'correo' => $correo,
                'zona' => (int) $datos['zona'],
            ];
        });

        // Después del commit: si el correo no puede enviarse la cuenta existe y se resuelve con «nueva liga».
        $resultado['enlace_enviado'] = app(\App\Services\Anfeca\Autenticacion\RecuperacionCuentas::class)
            ->enviarActivacionCoordinador((int) $resultado['id']);

        return $resultado;
    }
}
