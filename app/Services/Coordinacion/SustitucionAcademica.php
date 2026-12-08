<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\DocumentosPdm;
use App\Services\Anfeca\PdfValido;
use App\Services\Anfeca\FormacionPdm;
use App\Services\Anfeca\SolicitudVista;
use App\Services\Catalogos\ProgramasAnuiesPostgres;
use App\Services\Formacion\RequisitosFormacion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class SustitucionAcademica
{
    public const CAMPOS = [
        'titulo_origen_archivo' => [
            'origen', 'pees_url_titulo', 300
        ],
        'cedula_origen_archivo' => [
            'origen', 'pees_url_cedula', 180
        ],
        'titulo_ultimo_grado_archivo' => [
            'ultimo', 'pees_url_titulo', 300
        ],
        'cedula_ultimo_grado_archivo' => [
            'ultimo', 'pees_url_cedula', 180
        ],
    ];

    public function __construct(
        private readonly EdicionAdministrativa $edicion,
        private readonly DocumentosPdm $documentos,
        private readonly DocumentosAplicables $aplicables,
        private readonly FormacionPdm $formacion,
    ) {}

    public static function admite(string $campo): bool
    {
        return array_key_exists($campo, self::CAMPOS);
    }

    public function sustituir(
        Cuenta $usuario,
        int $solicitud,
        string $campo,
        UploadedFile $archivo,
        string $motivo,
        string $token
    ): array {
        $this->edicion->autorizarUsuario($usuario);

        abort_unless(self::admite($campo), 404);

        validator(
            ['archivo' => $archivo],
            ['archivo' => PdfValido::reglas(true)]
        )->validate();

        $motivo = trim($motivo);

        abort_if(
            $motivo === '' || mb_strlen($motivo) > 240,
            422,
            'Indique el motivo de la sustitución.'
        );

        [$papel, $columna, $maximo] = self::CAMPOS[$campo];

        $rutaNueva = null;
        $archivoCreado = false;
        $auditoria = [];

        try {
            $resultado = $this->edicion->ejecutar(
                $usuario,
                $solicitud,
                'documentos',
                function (SolicitudVista $modelo) use (
                    $usuario,
                    $campo,
                    $archivo,
                    $motivo,
                    $token,
                    $papel,
                    $columna,
                    $maximo,
                    &$rutaNueva,
                    &$archivoCreado,
                    &$auditoria
                ) {
                    abort_unless(
                        Gate::forUser($usuario)->allows(
                            'descargarDocumentoComoCoordinacion',
                            $modelo
                        ),
                        404
                    );

                    $this->edicion
                        ->protegerDatosCompartidos($modelo);

                    abort_unless(
                        $this->aplicables->aplica($modelo, $campo),
                        404
                    );

                    $version = $this->aplicables
                        ->version($modelo, $campo);

                    abort_unless(
                        hash_equals($version->token(), $token),
                        409,
                        'El documento cambió. Actualice el expediente.'
                    );

                    $rutaAnterior = $this->aplicables
                        ->ruta($modelo, $campo);

                    $disco = $this->documentos->disco();

                    abort_unless(
                        $rutaAnterior !== null
                        && $this->aplicables
                            ->rutaSegura($rutaAnterior)
                        && $disco->exists($rutaAnterior),
                        409,
                        'El documento anterior no está disponible.'
                    );

                    $persona = (int) $modelo->persona_id;

                    $estudios = DB::table(
                        'persona_estudio_profesional as p'
                    )
                        ->join(
                            'estudio_profesional as e',
                            'e.espr_id_estudio_profesional',
                            '=',
                            'p.pees_id_estuido_profesional'
                        )
                        ->join(
                            'nivel_profesional as n',
                            'n.nipr_id_nivel_profesional',
                            '=',
                            'e.espr_id_nivel_profesional'
                        )
                        ->where('p.pees_id_persona', $persona)
                        ->select(
                            'p.*',
                            'n.nipr_nivel_profesional'
                        )
                        ->get();

                    $niveles = $papel === 'origen'
                        ? ['Licenciatura']
                        : RequisitosFormacion::NIVELES_POSGRADO;

                    $coincidencias = $estudios->filter(
                        fn ($fila) => in_array(
                            ProgramasAnuiesPostgres::nivelCanonico(
                                $fila->nipr_nivel_profesional
                            ),
                            $niveles,
                            true
                        )
                    )->values();

                    abort_unless(
                        $coincidencias->count() === 1,
                        409,
                        'No existe un estudio inequívoco.'
                    );

                    $estudio = $coincidencias->first();

                    $consulta = DB::table(
                        'persona_estudio_profesional'
                    )
                        ->where(
                            'pees_id_persona_estudio_profesi',
                            $estudio->pees_id_persona_estudio_profesi
                        )
                        ->where(
                            'pees_id_estuido_profesional',
                            $estudio->pees_id_estuido_profesional
                        )
                        ->where('pees_id_persona', $persona);

                    $anterior = (clone $consulta)
                        ->lockForUpdate()->first();

                    abort_unless(
                        $anterior !== null
                        && $anterior->{$columna} === $rutaAnterior,
                        409,
                        'La referencia académica cambió.'
                    );

                    $hashAnterior = $this->hashArchivo(
                        $rutaAnterior
                    );

                    $hashNuevo = hash_file(
                        'sha256',
                        $archivo->getRealPath()
                    );

                    abort_unless(is_string($hashNuevo), 422);

                    abort_if(
                        hash_equals($hashAnterior, $hashNuevo),
                        422,
                        'El archivo es idéntico al vigente.'
                    );

                    $carpeta = trim(
                        (string) config('anfeca_8088.carpeta'),
                        '/'
                    ).'/'.$modelo->id.'/academicos';

                    $nombre = (string) Str::uuid().'.pdf';

                    $rutaNueva = $carpeta.'/'.$nombre;

                    abort_unless(
                        mb_strlen($rutaNueva) <= $maximo
                        && $this->aplicables
                            ->rutaSegura($rutaNueva)
                        && !$disco->exists($rutaNueva),
                        409,
                        'La nueva ruta documental no es válida.'
                    );

                    $archivoCreado = true;

                    $guardada = $disco->putFileAs(
                        $carpeta,
                        $archivo,
                        $nombre
                    );

                    abort_unless(
                        $guardada === $rutaNueva
                        && $disco->exists($rutaNueva),
                        500,
                        'No fue posible guardar el documento.'
                    );

                    abort_unless(
                        hash_equals(
                            $hashNuevo,
                            $this->hashArchivo($rutaNueva)
                        ),
                        500
                    );

                    abort_unless(
                        $consulta->update([
                            $columna => $rutaNueva,
                        ]) === 1,
                        409
                    );

                    $esperado = (array) $anterior;
                    $esperado[$columna] = $rutaNueva;

                    abort_unless(
                        (array) $consulta->first() === $esperado,
                        409,
                        'Se detectaron cambios no autorizados.'
                    );

                    $formacion = $this->formacion->cargar(
                        $persona,
                        (int) $modelo->id
                    );

                    abort_unless(
                        $formacion
                        && $formacion->{$campo} === $rutaNueva,
                        409
                    );

                    abort_unless(
                        hash_equals(
                            $hashAnterior,
                            $this->hashArchivo($rutaAnterior)
                        ),
                        409,
                        'El documento anterior no se conservó.'
                    );

                    $auditoria = [
                        'actor' => $usuario->id,
                        'solicitud' => $modelo->id,
                        'campo' => $campo,
                        'estudio' =>
                            $estudio->pees_id_persona_estudio_profesi,
                        'ruta_anterior' => $rutaAnterior,
                        'ruta_nueva' => $rutaNueva,
                        'sha256_anterior' => $hashAnterior,
                        'sha256_nuevo' => $hashNuevo,
                        'motivo' => $motivo,
                    ];

                    return [
                        'mensaje' =>
                            'Documento académico sustituido.',
                    ];
                }
            );
        } catch (Throwable $e) {
            if ($archivoCreado && $rutaNueva !== null) {
                try {
                    $referenciada = DB::table(
                        'persona_estudio_profesional'
                    )
                        ->where('pees_url_titulo', $rutaNueva)
                        ->orWhere('pees_url_cedula', $rutaNueva)
                        ->exists();

                    if (!$referenciada) {
                        $this->documentos->disco()
                            ->delete($rutaNueva);
                    }
                } catch (Throwable $limpieza) {
                    report($limpieza);
                }
            }

            throw $e;
        }

        try {
            Log::notice(
                'ANFECA: sustitución académica administrativa',
                $auditoria
            );

            // AUD-005.13: emitir un notice no acredita persistencia institucional.
            $resultado['auditoria_registrada'] = false;
        } catch (Throwable $e) {
            $resultado['auditoria_registrada'] = false;
        }

        return $resultado;
    }

    private function hashArchivo(string $ruta): string
    {
        $flujo = $this->documentos->disco()->readStream($ruta);

        abort_unless(is_resource($flujo), 409);

        try {
            $hash = hash_init('sha256');

            abort_if(
                hash_update_stream($hash, $flujo) === false,
                409
            );

            return hash_final($hash);
        } finally {
            fclose($flujo);
        }
    }
}
