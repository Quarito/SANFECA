<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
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
                'u.usua_estatus as estado',
                'p.pers_nombre as nombre',
                'p.pers_apellido_paterno as paterno',
                'p.pers_apellido_materno as materno',
                'p.pers_id_institucion as institucion',
            ])
            ->orderBy('p.pers_apellido_paterno')
            ->orderBy('p.pers_nombre')
            ->paginate(25)
            ->withQueryString();

        $instituciones = DB::table('institucion')
            ->get()
            ->map(function ($i) use ($zonas) {
                $zona = $zonas->deInstitucion(
                    (int) $i->inst_id_institucion
                );

                return [
                    'id' => (int) $i->inst_id_institucion,
                    'zona' => $zona->numero,
                    'valida' => $zona->clasificada()
                        && empty($zona->advertencias),
                    'nombre' => collect((array) $i)
                        ->only([
                            'inst_nombre',
                            'inst_facultad',
                            'inst_campus',
                            'inst_sede',
                        ])
                        ->filter()
                        ->implode(' - '),
                ];
            })
            ->filter(fn ($i) =>
                $i['valida'] && filled($i['nombre'])
            )
            ->sortBy('nombre')->values();

        return response()
            ->view('coordinacion.coordinadores', [
                'coordinadores' => $coordinadores,
                'resolucionZonas' => $zonas,
                'instituciones' => $instituciones,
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

        $datos = $request->validate([
            'nombre' => ['required','string','max:150'],
            'paterno' => ['required','string','max:60'],
            'materno' => ['nullable','string','max:60'],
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

        $datos = $request->validate([
            'operacion' => [
                'required',
                'in:editar,restablecer,activar,desactivar',
            ],
            'nombre' => [
                'required_if:operacion,editar',
                'nullable','string','max:150',
            ],
            'paterno' => [
                'required_if:operacion,editar',
                'nullable','string','max:60',
            ],
            'materno' => ['nullable','string','max:60'],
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
}
