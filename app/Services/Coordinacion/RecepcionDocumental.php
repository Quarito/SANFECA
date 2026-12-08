<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\Tramites;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RecepcionDocumental
{
    public function __construct(
        private readonly ConsultaSolicitudes $consulta,
        private readonly Tramites $tramites
    ) {}

    private const DOCUMENTOS = [
        6 => 'Fotografías físicas',
        7 => 'Comprobante de pago original',
    ];

    public function autorizar(Cuenta $usuario): void
    {
        abort_unless(
            $usuario->esCoordinador()
            && Gate::forUser($usuario)
                ->allows('acceder-coordinacion')
            && $usuario->tienePrivilegio(
                'consultar_expedientes'
            )
            && in_array(
                (string) $usuario->usua_estatus,
                array_filter($usuario->esCoordinadorNacional()
                    ? [config('anfeca_8088.estatus_usuario.ACTIVO'), config('anfeca_8088.estatus_usuario.AUTORIZADO')]
                    : [config('anfeca_8088.estatus_usuario.ACTIVO')]),
                true
            )
            && DB::table('persona')
                ->where(
                    'pers_id_persona',
                    $usuario->usua_id_persona
                )
                ->where('pers_activo', true)
                ->exists(),
            403
        );
    }

    public function comprobarCatalogos(): void
    {
        foreach (
            self::DOCUMENTOS as $id => $descripcion
        ) {

            abort_unless(
                DB::table('documento')
                    ->where('docu_id_documento', $id)
                    ->where(
                        'docu_descripcion',
                        $descripcion
                    )
                    ->where('docu_estatus', 'ACT')
                    ->exists(),
                409,
                'Catálogo documental inconsistente.'
            );
        }

        abort_unless(
            DB::table('estado_documento')
                ->where('esdo_id_estado_documento', 1)
                ->where(
                    'esdo_estado_documento',
                    'Entregado'
                )
                ->where('esdo_estado', 'ACT')
                ->exists(),
            409,
            'Estado documental no disponible.'
        );

        [$id, $descripcion] =
            Catalogo::estadoSolicitud('CO');

        abort_unless(
            (int) $id === 9
            && $descripcion === 'Completado',
            409,
            'Estado Completado inconsistente.'
        );
    }

    private function documento(
        int $solicitud,
        int $tipo
    ): ?object {

        $registros = DB::table('solicitud_documento')
            ->where('socu_id_solicitud', $solicitud)
            ->where('socu_id_documento', $tipo)
            ->get();

        abort_if(
            $registros->count() > 1,
            409,
            'Existen registros documentales duplicados.'
        );

        return $registros->first();
    }

    private function ultimoEstado(
        int $documento
    ): ?object {

        return DB::table('estado_solicitud_documento')
            ->where(
                'esdo_id_documentacion',
                $documento
            )
            ->orderByDesc('esdo_fecha')
            ->orderByDesc('esdo_hora')
            ->orderByDesc(
                'esdo_id_estado_solicitud_docume'
            )
            ->first();
    }

    /**
     * Restringe una consulta de solicitudes con alias s e id.
     * Exige CO y un unico registro por cada documento fisico,
     * cuyo ultimo estado sea Entregado o Validado.
     */
    public function filtrarCompletas(
        \Illuminate\Database\Query\Builder $consulta
    ): \Illuminate\Database\Query\Builder {

        $consulta->whereExists(function ($q) {
            $q->selectRaw('1')
                ->from('estado_solicitud as ec')
                ->whereColumn('ec.esso_id_solicitud', 's.id')
                ->where('ec.esso_siglas', 'CO')
                ->where('ec.esso_id_c_estado_solicitud', 9);
        });

        foreach (array_keys(self::DOCUMENTOS) as $tipo) {

            $consulta->whereRaw("
                (
                    SELECT COUNT(*)
                    FROM solicitud_documento sd
                    WHERE sd.socu_id_solicitud = s.id
                    AND sd.socu_id_documento = ?
                ) = 1
            ", [$tipo]);

            $consulta->whereRaw("
                EXISTS (
                    SELECT 1
                    FROM solicitud_documento sd
                    WHERE sd.socu_id_solicitud = s.id
                    AND sd.socu_id_documento = ?
                    AND (
                        SELECT ed.esdo_id_estado_documento
                        FROM estado_solicitud_documento ed
                        WHERE ed.esdo_id_documentacion =
                            sd.socu_id_documentacion
                        ORDER BY
                            ed.esdo_fecha DESC,
                            ed.esdo_hora DESC,
                            ed.esdo_id_estado_solicitud_docume DESC
                        LIMIT 1
                    ) IN (1,3)
                )
            ", [$tipo]);
        }

        return $consulta;
    }

    public function estado(
        Cuenta $usuario,
        int $solicitud
    ): array {

        $this->autorizar($usuario);

        abort_unless(
            $this->consulta->permite(
                $usuario,
                $solicitud
            ),
            404
        );

        $documentos = [];

        foreach (
            self::DOCUMENTOS as $tipo => $descripcion
        ) {

            $d = $this->documento(
                $solicitud,
                $tipo
            );

            $estado = $d
                ? $this->ultimoEstado(
                    (int) $d->socu_id_documentacion
                )
                : null;

            $documentos[$tipo] = [
                'descripcion' => $descripcion,
                'entregado' => in_array(
                    (int) ($estado?->esdo_id_estado_documento ?? 0),
                    [1, 3],
                    true
                ),
                'fecha' => $estado?->esdo_fecha,
                'hora' => $estado?->esdo_hora,
                'observacion' =>
                    $estado?->esdo_observacion,
            ];
        }

        $enviada = $this->tramites->tieneEvento(
            $solicitud,
            'EN'
        );

        $completada = DB::table('estado_solicitud')
            ->where('esso_id_solicitud', $solicitud)
            ->where('esso_siglas', 'CO')
            ->where('esso_id_c_estado_solicitud', 9)
            ->exists();

        return [
            'solicitud_id' => $solicitud,
            'enviada' => $enviada,
            'completada' => $completada,
            'documentos' => $documentos,
            'habilitada_evaluacion' =>
                $enviada
                && $completada
                && $documentos[6]['entregado']
                && $documentos[7]['entregado'],
        ];
    }

    public function confirmar(
        Cuenta $usuario,
        int $solicitud,
        bool $fotografias,
        bool $pago,
        string $observacion = ''
    ): array {

        $this->autorizar($usuario);

        abort_unless(
            $fotografias || $pago,
            422,
            'Seleccione al menos un documento físico recibido.'
        );

        $observacion = trim($observacion);

        $nota = 'Recepción física confirmada. '
            .'Usuario ID: '.$usuario->id.'.';

        if ($observacion !== '') {
            $nota .= ' '.$observacion;
        }

        abort_if(
            mb_strlen($nota) > 300,
            422,
            'La observación excede la longitud permitida.'
        );

        return DB::transaction(function () use (
            $usuario,
            $solicitud,
            $nota,
            $fotografias,
            $pago
        ) {

            abort_unless(
                $this->consulta->permite(
                    $usuario,
                    $solicitud
                ),
                404
            );

            $referencia = DB::table('solicitud')
                ->where('soli_id_solicitud', $solicitud)
                ->first();

            abort_if(!$referencia, 404);

            $persona = DB::table('persona')
                ->where(
                    'pers_id_persona',
                    $referencia->soli_id_persona
                )
                ->lockForUpdate()
                ->first();

            abort_if(!$persona, 404);

            \App\Services\Anfeca\BloqueoAcuse::adquirir(
                $solicitud
            );

            $actual = DB::table('solicitud')
                ->where(
                    'soli_id_solicitud',
                    $solicitud
                )
                ->lockForUpdate()
                ->first();

            abort_if(!$actual, 404);

            abort_unless(
                (int) $actual->soli_id_persona
                    === (int) $referencia->soli_id_persona,
                409
            );

            $usuario = Cuenta::find($usuario->id);

            abort_if(!$usuario, 403);


            $this->autorizar($usuario);

            abort_unless(
                $this->consulta->permite(
                    $usuario,
                    $solicitud
                ),
                404
            );

            $this->comprobarCatalogos();

            abort_unless(
                $this->tramites->tieneEvento(
                    $solicitud,
                    'EN'
                ),
                409,
                'La solicitud aún no ha sido enviada.'
            );

            if (
                $this->tramites->tieneEvento(
                    $solicitud,
                    'CO'
                )
            ) {

                $estado = $this->estado(
                    $usuario,
                    $solicitud
                );

                abort_unless(
                    $estado['habilitada_evaluacion'],
                    409,
                    'Recepción completada inconsistente.'
                );

                return $estado;
            }

            abort_if(
                DB::table('evaluacion')
                    ->where(
                        'eval_id_solicitud',
                        $solicitud
                    )
                    ->exists(),
                409,
                'Existe una evaluación previa.'
            );

            $seleccionados = [6 => $fotografias, 7 => $pago];
            $ahora = now(Tramites::ZONA);

            foreach (
                self::DOCUMENTOS as $tipo => $descripcion
            ) {

                if (!$seleccionados[$tipo]) {
                    continue;
                }

                $d = $this->documento(
                    $solicitud,
                    $tipo
                );

                if ($d) {

                    $id = (int)
                        $d->socu_id_documentacion;

                } else {

                    $id = DB::table(
                        'solicitud_documento'
                    )->insertGetId([
                        'socu_id_solicitud' =>
                            $solicitud,
                        'socu_id_documento' => $tipo,
                        'socu_fecha' =>
                            $ahora->toDateString(),
                        'socu_hora' =>
                            $ahora->format('H:i:s'),
                        'sodo_url' => null,
                    ], 'socu_id_documentacion');
                }

                $estado = $this->ultimoEstado($id);

                if (
                    !in_array(
                        (int) (
                            $estado?->esdo_id_estado_documento
                            ?? 0
                        ),
                        [1, 3],
                        true
                    )
                ) {

                    DB::table(
                        'estado_solicitud_documento'
                    )->insert([
                        'esdo_id_documentacion' => $id,
                        'esdo_id_estado_documento' => 1,
                        'esdo_observacion' => $nota,
                        'esdo_fecha' =>
                            $ahora->toDateString(),
                        'esdo_hora' =>
                            $ahora->format('H:i:s'),
                    ]);
                }
            }

            $resultado = $this->estado($usuario, $solicitud);
            $completos = $resultado['documentos'][6]['entregado']
                && $resultado['documentos'][7]['entregado'];

            // REC-01 / H-20: el estado Completado (9) exige ambos requisitos físicos Y la integridad electrónica. Si la
            // documentación electrónica quedó incompleta, la recepción física se conserva pero NO se completa el expediente.
            if ($completos && app(DocumentosAplicables::class)->integridadElectronica($solicitud)['completa']) {
                $this->tramites->registrarEvento($solicitud, 'CO');
                $resultado = $this->estado($usuario, $solicitud);
                abort_unless(
                    $resultado['habilitada_evaluacion'],
                    409,
                    'No fue posible completar la recepción.'
                );
            }

            return $resultado;
        });
    }
}
