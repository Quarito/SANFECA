<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\NombrePropio;
use App\Services\Coordinacion\EdicionAdministrativa;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CoordinadoresController extends Controller
{
    public function index(
        Request $request,
        EdicionAdministrativa $edicion,
        ZonasAnfeca $zonas
    ) {
        $edicion->autorizarUsuario($request->user());

        $busqueda = trim((string) $request->input('buscar', ''));

        abort_if(mb_strlen($busqueda) > 150, 422);

        $consulta = DB::table('usuario as u')
            ->join(
                'persona as p',
                'p.pers_id_persona',
                '=',
                'u.usua_id_persona'
            )
            ->join(
                'rol as r',
                'r.rol_id_rol',
                '=',
                'u.usua_id_rol'
            )
            ->where('r.rol_nombre', 'coordinador');

        $total = (clone $consulta)->count();

        if ($busqueda !== '') {
            $consulta->where(function ($q) use ($busqueda) {
                $q->whereRaw(
                    "concat_ws(' ', p.pers_nombre,
                    p.pers_apellido_paterno,
                    p.pers_apellido_materno) ILIKE ?",
                    ['%'.$busqueda.'%']
                )->orWhere(
                    'u.usua_nombre',
                    'ilike',
                    '%'.$busqueda.'%'
                );
            });
        }

        $coordinadores = $consulta
            ->select([
                'u.usua_id_usuario as id',
                'u.usua_nombre as correo',
                DB::raw("case when u.usua_estatus = '".config('anfeca_8088.estatus_usuario.AUTORIZADO')."' then '".config('anfeca_8088.estatus_usuario.ACTIVO')."' else u.usua_estatus end as estado"),
                'p.pers_nombre as nombre',
                'p.pers_apellido_paterno as paterno',
                'p.pers_apellido_materno as materno',
                'p.pers_id_institucion as institucion',
                DB::raw('(select i.inst_numero_afiliacion from institucion i where i.inst_id_institucion = p.pers_id_institucion) as afiliacion'),
            ])
            ->orderBy('p.pers_apellido_paterno')
            ->orderBy('p.pers_nombre')
            ->paginate(25)
            ->withQueryString();

        return response()
            ->view('coordinacion.coordinadores', [
                'coordinadores' => $coordinadores,
                'resolucionZonas' => $zonas,
                'total' => $total,
                'zonasOficiales' => $zonas->oficiales(),
                'busqueda' => $busqueda,
                'estadoActivo' => config(
                    'anfeca_8088.estatus_usuario.ACTIVO'
                ),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function registrar(
        Request $request,
        EdicionAdministrativa $edicion,
        \App\Services\Coordinacion\RegistroCoordinador $registro
    ) {
        $edicion->autorizarUsuario($request->user());

        app(\App\Services\Coordinacion\ClaveInstitucion::class)->fusionar($request);

        $this->normalizarCaptura($request);

        $datos = $request->validate([
            'nombre' => ['required','string','max:150','regex:'.NombrePropio::PATRON],
            'paterno' => ['required','string','max:60','regex:'.NombrePropio::PATRON],
            'materno' => ['nullable','string','max:60','regex:'.NombrePropio::PATRON],
            'curp' => [
                'required','string','size:18',
                'regex:/^[A-Za-z]{4}[0-9]{6}[HMhm][A-Za-z]{5}[A-Za-z0-9][0-9]$/',
            ],
            'rfc' => [
                'required','string','min:12','max:13',
            ],
            'correo' => ['required','email:rfc','max:150'],
            'telefono' => ['nullable','digits:10'],
            'zona' => ['required','integer','between:1,7'],
            'institucion' => ['required','integer','min:1'],
            'confirmacion' => ['required','accepted'],
        ]);

        $resultado = $registro->registrar(
            $request->user(),
            $datos
        );

        return response()->json($resultado, 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function administrar(
        Request $request,
        int $coordinador,
        EdicionAdministrativa $edicion,
        \App\Services\Coordinacion\AdministracionCoordinador $servicio
    ) {
        $edicion->autorizarUsuario($request->user());

        if ($request->input('operacion') === 'editar') {
            app(\App\Services\Coordinacion\ClaveInstitucion::class)->fusionar($request);
        }

        $this->normalizarCaptura($request);

        $datos = $request->validate([
            'operacion' => [
                'required',
                'in:editar,restablecer,nueva_liga,activar,desactivar',
            ],
            'nombre' => [
                'required_if:operacion,editar',
                'nullable','string','max:150','regex:'.NombrePropio::PATRON,
            ],
            'paterno' => [
                'required_if:operacion,editar',
                'nullable','string','max:60','regex:'.NombrePropio::PATRON,
            ],
            'materno' => ['nullable','string','max:60','regex:'.NombrePropio::PATRON],
            'zona' => [
                'required_if:operacion,editar',
                'nullable','integer','between:1,7',
            ],
            'institucion' => [
                'required_if:operacion,editar',
                'nullable','integer','min:1',
            ],
            'motivo' => [
                'required','string','min:10','max:240',
            ],
            'confirmacion' => ['required','accepted'],
        ]);

        return response()->json(
            $servicio->ejecutar(
                $request->user(),
                $coordinador,
                $datos
            )
        )->header('Cache-Control', 'private, no-store');
    }

    /** Mismas normalizaciones de captura del 8097: nombres con NombrePropio; CURP y RFC en mayúsculas; correo en minúsculas. */
    private function normalizarCaptura(Request $request): void
    {
        $datos = [];

        foreach (['nombre', 'paterno', 'materno'] as $campo) {
            $valor = $request->input($campo);

            if (is_string($valor)) {
                $limpio = NombrePropio::normalizar($valor);
                $datos[$campo] = $limpio === '' ? null : $limpio;
            }
        }

        foreach (['curp', 'rfc'] as $campo) {
            $valor = $request->input($campo);

            if (is_string($valor)) {
                $datos[$campo] = mb_strtoupper(trim($valor));
            }
        }

        $correo = $request->input('correo');

        if (is_string($correo)) {
            $datos['correo'] = mb_strtolower(trim($correo));
        }

        $request->merge($datos);
    }
}
