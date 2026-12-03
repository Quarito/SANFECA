<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Anfeca\DocumentosPdm;
use App\Services\Anfeca\SolicitudVista;
use App\Services\Anfeca\Tramites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Revision de documentos probatorios sobre el modelo institucional.
 *
 * Conserva los archivos y estados anteriores. Cada resultado se
 * asocia a la version documental existente en SOLICITUD_DOCUMENTO.
 *
 * No modifica el historico de certificados ni utiliza PDM.
 */
final class RevisionDocumental
{
    private const ESTADOS = [
        1 => 'Entregado',
        2 => 'Rechazado',
        3 => 'Validado',
    ];

    public function __construct(
        private readonly Tramites $tramites,
        private readonly AlcanceZona $alcance,
        private readonly DocumentosPdm $documentos,
        private readonly DocumentosAplicables $aplicables,
    ) {
    }

    /**
     * La operacion se restringe al superusuario nacional.
     * Se conserva ademas la Policy existente del expediente.
     */
    private function autorizar(
        Cuenta $usuario,
        SolicitudVista $solicitud
    ): void {
        abort_unless(
            $this->alcance->esNacional($usuario)
            && Gate::forUser($usuario)
                ->allows('acceder-coordinacion'),
            403
        );

        abort_unless(
            Gate::forUser($usuario)->allows(
                'descargarDocumentoComoCoordinacion',
                $solicitud
            ),
            404
        );

        abort_unless(
            $solicitud->estado === 'enviado',
            409,
            'Solo se revisan solicitudes enviadas.'
        );
    }

    /**
     * Verifica los estados oficiales sin crear registros de catalogo.
     */
    private function comprobarCatalogo(): void
    {
        $estados = DB::table('estado_documento')
            ->whereIn(
                'esdo_id_estado_documento',
                array_keys(self::ESTADOS)
            )
            ->where('esdo_estado', 'ACT')
            ->pluck(
                'esdo_estado_documento',
                'esdo_id_estado_documento'
            )
            ->all();

        foreach (self::ESTADOS as $id => $nombre) {
            if (($estados[$id] ?? null) !== $nombre) {
                throw ValidationException::withMessages([
                    'estado' =>
                        'El catalogo documental requiere revision.',
                ]);
            }
        }
    }

    /**
     * Identifica exclusivamente una version probatoria propia
     * de la solicitud y comprueba que su archivo es recuperable.
     */
    private function referencia(
        SolicitudVista $solicitud,
        string $campo
    ): array {
        abort_unless(
            in_array(
                $campo,
                DocumentosPdm::PROBATORIOS,
                true
            )
            && $this->aplicables->aplica($solicitud, $campo),
            404
        );

        $fila = $this->documentos
            ->vigentes($solicitud->id)[$campo] ?? null;

        abort_if($fila === null, 404);

        $ruta = $this->documentos->rutaDe(
            $solicitud->id,
            $fila->socu
        );

        $version = $this->aplicables->version(
            $solicitud,
            $campo
        );

        abort_unless(
            $ruta !== null
            && $version->cargado()
            && $version->ruta === $ruta,
            409,
            'La version documental no esta disponible.'
        );

        $ultimo = DB::table('estado_solicitud_documento')
            ->where('esdo_id_documentacion', $fila->socu)
            ->orderByDesc('esdo_id_estado_solicitud_docume')
            ->first();

        abort_if($ultimo === null, 409);

        $estado = (int) $ultimo->esdo_id_estado_documento;

        abort_unless(
            isset(self::ESTADOS[$estado]),
            409,
            'Estado documental no reconocido.'
        );

        return [
            'documentacion_id' => (int) $fila->socu,
            'estado_id' => $estado,
            'estado' => self::ESTADOS[$estado],
            'observacion' => $ultimo->esdo_observacion,
            'ultimo_evento' =>
                (int) $ultimo->esdo_id_estado_solicitud_docume,
            'version' => $version->publica(),
        ];
    }

    /**
     * Consulta autorizada de la version vigente.
     */
    public function consultar(
        Cuenta $usuario,
        int $solicitudId,
        string $campo
    ): array {
        $solicitud = $this->tramites->porId($solicitudId);

        abort_if($solicitud === null, 404);

        $this->autorizar($usuario, $solicitud);
        $this->comprobarCatalogo();

        return $this->referencia($solicitud, $campo);
    }

    /**
     * Registra un resultado sin sustituir estados anteriores.
     *
     * Bloquea la solicitud y vuelve a comprobar la version,
     * el ultimo evento y la etapa antes de insertar.
     */
    public function registrar(
        Cuenta $usuario,
        int $solicitudId,
        string $campo,
        int $estado,
        string $observacion,
        string $token,
        int $ultimoEvento
    ): array {
        abort_unless(in_array($estado, [2, 3], true), 422);

        $observacion = trim($observacion);

        if (
            mb_strlen($observacion) > 300
            || ($estado === 2 && $observacion === '')
        ) {
            throw ValidationException::withMessages([
                'observacion' =>
                    'Indique una observacion valida de hasta 300 caracteres.',
            ]);
        }

        return DB::transaction(function () use (
            $usuario,
            $solicitudId,
            $campo,
            $estado,
            $observacion,
            $token,
            $ultimoEvento
        ) {
            $solicitud = $this->tramites
                ->bloquear($solicitudId);

            abort_if($solicitud === null, 404);

            $this->autorizar($usuario, $solicitud);
            $this->comprobarCatalogo();

            // No se alteran revisiones de expedientes que
            // ya cuentan con una evaluacion registrada.
            abort_if(
                DB::table('evaluacion')
                    ->where(
                        'eval_id_solicitud',
                        $solicitudId
                    )->exists(),
                409,
                'El expediente ya cuenta con evaluacion.'
            );

            $actual = $this->referencia(
                $solicitud,
                $campo
            );

            abort_unless(
                hash_equals(
                    $actual['version']['token'],
                    $token
                )
                && $actual['ultimo_evento'] === $ultimoEvento,
                409,
                'El documento o su revision cambio. Actualice la consulta.'
            );

            // Un cambio de resultado previamente registrado exige
            // una justificacion en la observacion institucional.
            if (
                $actual['estado_id'] !== 1
                && $actual['estado_id'] !== $estado
                && $observacion === ''
            ) {
                throw ValidationException::withMessages([
                    'observacion' =>
                        'Indique el motivo del cambio de resultado.',
                ]);
            }

            // Evitar eventos duplicados por reenvio.
            if ($actual['estado_id'] === $estado) {
                return $actual;
            }

            $ahora = now(Tramites::ZONA);

            DB::table('estado_solicitud_documento')->insert([
                'esdo_id_documentacion' =>
                    $actual['documentacion_id'],
                'esdo_id_estado_documento' => $estado,
                'esdo_observacion' =>
                    $observacion !== ''
                        ? $observacion
                        : 'Documento validado.',
                'esdo_fecha' => $ahora->toDateString(),
                'esdo_hora' => $ahora->format('H:i:s'),
            ]);

            return $this->referencia(
                $solicitud,
                $campo
            );
        });
    }
}
