<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use App\Services\Anfeca\ExpedienteSolicitante;
use App\Services\Anfeca\NombrePropio;
use App\Services\Anfeca\Sepomex\ValidacionDomicilio;
use App\Services\Coordinacion\EdicionAdministrativa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EdicionPersonalController extends Controller
{
    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly ExpedienteSolicitante $expediente,
        private readonly ValidacionDomicilio $domicilio,
    ) {}

    private const ETIQUETAS = [
        'nombres' => 'Nombre(s)',
        'apellido_paterno' => 'Apellido paterno',
        'apellido_materno' => 'Apellido materno',
        'curp' => 'CURP',
        'rfc' => 'RFC',
        'genero' => 'Genero',
        'correo_electronico' => 'Correo electronico',
        'telefono_particular' => 'Telefono de casa',
        'telefono_celular' => 'Telefono celular',
        'calle' => 'Calle',
        'numero_exterior' => 'Numero exterior',
        'numero_interior' => 'Numero interior',
        'entidad_federativa' => 'Entidad federativa',
    ];

    public static function valores($contacto): array
    {
        $resultado = [];

        foreach (self::ETIQUETAS as $campo => $etiqueta) {
            $resultado[$campo] = (string) ($contacto?->{$campo} ?? '');
        }

        $resultado['genero'] = match ($resultado['genero']) {
            'Femenino' => 'F',
            'Masculino' => 'M',
            default => '',
        };

        return $resultado;
    }

    public static function token($contacto, int $solicitud): string
    {
        return hash('sha256', json_encode([
            $solicitud,
            self::valores($contacto),
        ], JSON_THROW_ON_ERROR));
    }

    public function actualizar(Request $request, int $solicitud)
    {
        $actor = $request->user();

        $this->edicion->autorizarUsuario($actor);

        try {
            $entrada = $request->validate([
                'token' => [
                    'required','string','regex:/^[a-f0-9]{64}$/',
                ],
                'datos' => [
                    'required',
                    'array:'.implode(',', array_keys(self::ETIQUETAS)),
                ],
                'datos.*' => ['nullable','string','max:170'],
                'codigo_postal' => ['nullable','digits:5'],
                'colonia' => ['nullable','string','max:150'],
                'municipio' => ['nullable','string','max:150'],
            ]);

            $actualizados = DB::transaction(function () use (
                $actor, $solicitud, $request, $entrada
            ) {

                DB::statement(
                    'lock table persona in share row exclusive mode'
                );

                return $this->edicion->ejecutar(
                    $actor,
                    $solicitud,
                    'datos_personales',
                    function ($modelo) use (
                        $solicitud, $request, $entrada
                    ) {

                        $this->edicion->protegerDatosCompartidos($modelo);

                        $contacto = $this->expediente->datos(
                            (int) $modelo->user_id
                        );

                        abort_unless($contacto, 404);

                        abort_unless(
                            hash_equals(
                                self::token($contacto, $solicitud),
                                $entrada['token']
                            ),
                            409,
                            'Los datos cambiaron. Actualice el expediente.'
                        );

                        $antes = self::valores($contacto);
                        $nuevos = $antes;

                        $camposIdentidad = [
                            'nombres',
                            'apellido_paterno',
                            'apellido_materno',
                            'curp',
                        ];


                        foreach ($entrada['datos'] as $campo => $valor) {
                            $nuevos[$campo] = (string) ($valor ?? '');
                        }

                        $direccion = [
                            'calle',
                            'numero_exterior',
                            'numero_interior',
                            'entidad_federativa',
                        ];

                        $cambioDomicilio = false;

                        foreach ($direccion as $campo) {
                            if ($nuevos[$campo] !== $antes[$campo]) {
                                $cambioDomicilio = true;
                            }
                        }

                        foreach ($nuevos as $campo => $valor) {

                            if ($valor === $antes[$campo]
                                || in_array($campo, $direccion, true)) {
                                continue;
                            }

                            $delegada = $request->duplicate(null, [
                                'campo' => $campo,
                                'valor' => $valor === '' ? null : $valor,
                            ]);

                            $delegada->setUserResolver(
                                fn () => $request->user()
                            );

                            $this->actualizarCampo(
                                $delegada,
                                $solicitud
                            );
                        }

                        if ($cambioDomicilio) {

                            $payload = [
                                'campo' => 'domicilio',
                                'codigo_postal' =>
                                    $entrada['codigo_postal'] ?? null,
                                'colonia' => $entrada['colonia'] ?? null,
                                'municipio' => $entrada['municipio'] ?? null,
                            ];

                            foreach ($direccion as $campo) {
                                $payload[$campo] = $nuevos[$campo];
                            }

                            $delegada = $request->duplicate(null, $payload);

                            $delegada->setUserResolver(
                                fn () => $request->user()
                            );

                            $this->actualizarCampo(
                                $delegada,
                                $solicitud
                            );
                        }

                        $final = self::valores(
                            $this->expediente->datos(
                                (int) $modelo->user_id
                            )
                        );

                        $identidadModificada = false;

                        foreach ($camposIdentidad as $campo) {
                            if ($antes[$campo] !== $final[$campo]) {
                                $identidadModificada = true;
                            }
                        }

                        if ($identidadModificada
                            && $modelo->tipo_tramite === 'refrendo') {

                            $certificado = app(
                                \App\Services\Anfeca\ConsultaRefrendo::class
                            )->validarCertificadoAnterior(
                                (int) $modelo->user_id,
                                (string) $modelo->certificacion,
                                (string) $modelo->numero_certificado
                            );

                            if (!$certificado
                                || !Catalogo::mismaArea(
                                    (string) $certificado->area_certificacion,
                                    (string) $modelo->area_certificacion
                                )) {

                                throw ValidationException::withMessages([
                                    'identidad' =>
                                        'La identidad corregida no corresponde '
                                        .'al certificado anterior. '
                                        .'No se guardó ningún cambio.',
                                ]);
                            }
                        }


                        $cambios = [];

                        foreach ($final as $campo => $valor) {
                            if ($valor !== $antes[$campo]) {
                                $cambios[] = self::ETIQUETAS[$campo];
                            }
                        }

                        return $cambios;
                    }
                );
            });

        } catch (ValidationException $e) {
            $e->errorBag = 'admin007';

            throw $e;
        }

        return redirect()
            ->route('coordinacion.solicitudes.ver', $solicitud)
            ->with('admin007_resultado', [
                'campos' => $actualizados,
                'mensaje' => $actualizados === []
                    ? 'No se realizaron cambios.'
                    : 'Datos actualizados correctamente.',
            ]);
    }

    private function actualizarCampo(
        Request $request,
        int $solicitud
    ): void
    {
        $actor = $request->user();

        $this->edicion->autorizarUsuario($actor);

        $request->validate([
            'campo' => ['required', 'string'],
            'valor' => ['nullable', 'string', 'max:170'],
        ]);

        $campo = $request->input('campo');

        DB::transaction(function () use ($actor, $solicitud, $request, $campo) {
        DB::statement('lock table persona in share row exclusive mode');

        $this->edicion->ejecutar(
            $actor,
            $solicitud,
            'datos_personales',
            function ($modelo) use ($request, $campo) {

                $this->edicion->protegerDatosCompartidos($modelo);

                $id = (int) $modelo->persona_id;

                $persona = DB::table('persona')
                    ->where('pers_id_persona', $id)
                    ->lockForUpdate()
                    ->first();

                abort_unless($persona, 404);

                $mapa = [
                    'nombres' => 'pers_nombre',
                    'apellido_paterno' => 'pers_apellido_paterno',
                    'apellido_materno' => 'pers_apellido_materno',
                    'genero' => 'pers_genero',
                    'curp' => 'pers_curp',
                    'rfc' => 'pers_rfc',
                ];

                if (isset($mapa[$campo])) {
                    $reglas = match ($campo) {
                        'nombres' => ['required','string','max:150','regex:'.NombrePropio::PATRON],
                        'apellido_paterno' => ['required','string','max:60','regex:'.NombrePropio::PATRON],
                        'apellido_materno' => ['nullable','string','max:60','regex:'.NombrePropio::PATRON],
                        'genero' => ['required','in:F,M'],
                        'curp' => [
                            'required','string','size:18',
                            'regex:/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/',
                        ],
                        'rfc' => [
                            'required','string','min:12','max:13',
                        ],
                    };

                    if (in_array($campo, ['curp','rfc'], true)) {
                        $request->merge([
                            'valor' => strtoupper(trim(
                                (string) $request->input('valor')
                            )),
                        ]);
                    }

                    $datos = $request->validate([
                        'valor' => $reglas,
                    ]);

                    $valor = $datos['valor'] ?? null;

                    if (in_array($campo, [
                        'nombres', 'apellido_paterno', 'apellido_materno',
                    ], true) && $valor !== null) {
                        $valor = NombrePropio::normalizar($valor);
                    }

                    if (in_array($campo, ['curp','rfc'], true)) {
                        $columna = $mapa[$campo];

                        $duplicado = DB::table('persona')
                            ->where('pers_id_persona', '<>', $id)
                            ->whereRaw("upper({$columna}) = ?", [$valor])
                            ->exists();

                        if ($duplicado) {
                            throw ValidationException::withMessages([
                                'valor' => 'El identificador ya esta registrado.',
                            ]);
                        }
                    }

                    DB::table('persona')
                        ->where('pers_id_persona', $id)
                        ->update([$mapa[$campo] => $valor]);

                    return;
                }

                if ($campo === 'domicilio') {
                    $datos = $request->validate([
                        'calle' => [
                            'required','string','max:170',
                            'regex:'.NombrePropio::PATRON_CAPTURA,
                        ],
                        'numero_exterior' => [
                            'required','string','max:6',
                        ],
                        'numero_interior' => [
                            'nullable','string','max:4',
                        ],
                        'codigo_postal' => [
                            'required','digits:5',
                        ],
                        'entidad_federativa' => [
                            'required','string','max:85',
                        ],
                        'colonia' => [
                            'required','string','max:150',
                        ],
                        'municipio' => [
                            'required','string','max:150',
                        ],
                    ]);

                    $datos['calle'] =
                        NombrePropio::normalizarCaptura($datos['calle']);

                    $validado = $this->domicilio->validar($datos);

                    $filas = DB::table('domicilio')
                        ->where('domi_id_persona', $id)
                        ->lockForUpdate()
                        ->get();

                    abort_unless(
                        $filas->count() === 1,
                        409,
                        'Debe existir un unico domicilio para corregir.'
                    );

                    DB::table('domicilio')
                        ->where(
                            'domi_id_domicilio',
                            $filas->first()->domi_id_domicilio
                        )
                        ->where('domi_id_persona', $id)
                        ->update([
                            'domi_calle' => $datos['calle'],
                            'domi_numero_ext' => $datos['numero_exterior'],
                            'domi_numero_int' =>
                                $datos['numero_interior'] ?? null,
                            'domi_id_entidad_federativa' =>
                                (int) $validado['entidad_id'],
                        ]);

                    return;
                }

                if ($campo === 'correo_electronico') {
                    $request->merge([
                        'valor' => mb_strtolower(trim(
                            (string) $request->input('valor')
                        )),
                    ]);

                    $datos = $request->validate([
                        'valor' => ['required','email','max:150'],
                    ]);

                    $usuarios = DB::table('usuario')
                        ->where('usua_id_persona', $id)
                        ->lockForUpdate()
                        ->get();

                    abort_unless($usuarios->count() === 1, 409);

                    $usuario = $usuarios->first();

                    $cuenta = Cuenta::findOrFail(
                        $usuario->usua_id_usuario
                    );

                    abort_unless(
                        $cuenta->rol === Cuenta::ROL_SOLICITANTE,
                        403
                    );

                    $tiposCorreo = Catalogo::tiposComunicacion('CORREO');

                    $correos = DB::table('comunicacion')
                        ->where('comu_id_persona', $id)
                        ->whereIn('comu_id_tipo_comunicacion', $tiposCorreo)
                        ->lockForUpdate()
                        ->get();

                    abort_unless($correos->count() === 1, 409,
                        'Debe existir un unico correo registrado.');

                    $correo = $correos->first();

                    $valor = $datos['valor'];

                    $duplicado =
                        $this->expediente->correoRegistrado(
                            $valor,
                            (int) $usuario->usua_id_usuario
                        )
                        || DB::table('comunicacion')
                            ->where('comu_id_persona', '<>', $id)
                            ->whereIn('comu_id_tipo_comunicacion', $tiposCorreo)
                            ->whereRaw('lower(comu_valor) = ?', [$valor])
                            ->exists();

                    if ($duplicado) {
                        throw ValidationException::withMessages([
                            'valor' => 'El correo ya esta registrado.',
                        ]);
                    }

                    DB::table('usuario')
                        ->where('usua_id_usuario', $usuario->usua_id_usuario)
                        ->where('usua_id_persona', $id)
                        ->update(['usua_nombre' => $valor]);

                    DB::table('comunicacion')
                        ->where('comu_id_comunicacion', $correo->comu_id_comunicacion)
                        ->where('comu_id_persona', $correo->comu_id_persona)
                        ->where('comu_id_tipo_comunicacion', $correo->comu_id_tipo_comunicacion)
                        ->update(['comu_valor' => $valor]);

                    return;
                }

                $tipos = [
                    'telefono_particular' => 'TEL_PARTICULAR',
                    'telefono_celular' => 'TEL_CELULAR',
                ];

                abort_unless(isset($tipos[$campo]), 422,
                    'Campo no habilitado para esta corrección.');

                $datos = $request->validate([
                    'valor' => ['required','digits:10'],
                ]);

                $filas = DB::table('comunicacion')
                    ->where('comu_id_persona', $id)
                    ->whereIn(
                        'comu_id_tipo_comunicacion',
                        Catalogo::tiposComunicacion($tipos[$campo])
                    )
                    ->lockForUpdate()
                    ->get();

                if ($filas->count() > 1) {
                    throw ValidationException::withMessages([
                        'valor' => 'Existen varios registros del medio de contacto. Se requiere revisión.',
                    ]);
                }

                if ($filas->isEmpty()) {
                    $tipo = Catalogo::tipoComunicacion(
                        $tipos[$campo]
                    );

                    abort_unless(
                        DB::table('tipo_comunicacion')
                            ->where('tico_id_tipo_comunicacion', $tipo)
                            ->where('tico_estado', 'ACT')
                            ->exists(),
                        409,
                        'El tipo de comunicación no está activo.'
                    );

                    DB::table('comunicacion')->insert([
                        'comu_id_persona' => $id,
                        'comu_id_tipo_comunicacion' => $tipo,
                        'comu_valor' => $datos['valor'],
                        'comu_visible' => true,
                    ]);

                    return;
                }

                $fila = $filas->first();

                DB::table('comunicacion')
                    ->where('comu_id_comunicacion', $fila->comu_id_comunicacion)
                    ->where('comu_id_persona', $fila->comu_id_persona)
                    ->where('comu_id_tipo_comunicacion', $fila->comu_id_tipo_comunicacion)
                    ->update(['comu_valor' => $datos['valor']]);
            }
        );

        });

        return;
    }
}
