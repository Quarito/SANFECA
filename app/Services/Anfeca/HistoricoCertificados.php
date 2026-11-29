<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

/**
 * Antecedentes en HISTORICO_CERTIFICADO. Cada fila es un EVENTO de un certificado:
 *   HICE_FOLIO_CERTIFICADO     número de certificado (el que captura la persona, 1 a 7 dígitos)
 *   HICE_TIPO                  naturaleza del evento («Certificación» o «Refrendo»), NO el nombre de la
 *                              certificación. En el alcance institucional vigente todo el histórico es ANFECA (OBS-017).
 *   HICE_NUMERO_CERTIFICACION  0 = certificación por primera vez; 1…7 = número de refrendo
 *   HICE_ANIO_CERTIFICACION    año del evento
 *   HICE_CURP                  CURP de la persona certificada (vínculo con PERSONA.PERS_CURP)
 *   HICE_AREA_CERTIFICACION    área de certificación
 * Un mismo folio tiene varias filas (PK compuesta id + folio); dos folios distintos son dos certificados.
 */
final class HistoricoCertificados
{
    /** Certificado reconstruido a partir de sus eventos, o null si el folio no existe para esa certificación. */
    public function certificado(string $folio, ?string $certificacion = null): ?Fluent
    {
        $folio = trim($folio);
        $eventos = DB::table('historico_certificado')
            ->where('hice_folio_certificado', $folio)
            ->when($certificacion, fn ($q) => $q->whereIn('hice_tipo', $certificacion === 'ANFECA' ? ['Certificación', 'Refrendo'] : []))
            ->orderBy('hice_id_historico_certificado')->get();

        return $eventos->isEmpty() ? null : $this->armar($folio, $eventos);
    }

    /** Busca los folios candidatos y contrasta el conjunto completo de eventos de cada uno. */
    public function dePersona(object $persona, string $certificacion): array
    {
        $curp = self::normalizarIdentidad($persona->pers_curp);
        $nombre = self::nombreAutorizado($persona);
        $candidatos = DB::table('historico_certificado')->whereIn('hice_tipo', $certificacion === 'ANFECA' ? ['Certificación', 'Refrendo'] : [])
            ->where(function ($consulta) use ($curp, $nombre) {
                $consulta->whereRaw('upper(btrim(hice_curp)) = ?', [$curp])
                    ->orWhere(function ($sinCurp) use ($nombre) {
                        $sinCurp->whereRaw("coalesce(btrim(hice_curp), '') = ''")
                            ->whereRaw("upper(btrim(coalesce(hice_nombre, ''))) = ?", [$nombre[0]])
                            ->whereRaw("upper(btrim(coalesce(hice_apaterno, ''))) = ?", [$nombre[1]])
                            ->whereRaw("upper(btrim(coalesce(hice_amaterno, ''))) = ?", [$nombre[2]]);
                    });
            })->select('hice_folio_certificado');

        return DB::table('historico_certificado')->whereIn('hice_tipo', $certificacion === 'ANFECA' ? ['Certificación', 'Refrendo'] : [])
            ->whereIn('hice_folio_certificado', $candidatos)->orderBy('hice_id_historico_certificado')->get()
            ->groupBy('hice_folio_certificado')
            ->map(fn ($eventos, $folio) => $this->armar((string) $folio, $eventos))
            ->filter(fn (Fluent $certificado) => $this->identidadCoincide($certificado, $persona))
            ->values()->all();
    }

    private static function normalizarIdentidad(?string $valor): string
    {
        return mb_strtoupper(trim((string) $valor), 'UTF-8');
    }

    private static function nombreAutorizado(object $persona): array
    {
        return array_map(self::normalizarIdentidad(...), [
            $persona->pers_nombre, $persona->pers_apellido_paterno, $persona->pers_apellido_materno,
        ]);
    }

    public function identidadCoincide(Fluent $certificado, object $persona): bool
    {
        $curp = self::normalizarIdentidad($persona->pers_curp);
        if ($curp === '' || ($certificado->curps !== [] && $certificado->curps !== [$curp])) {
            return false;
        }

        $nombre = self::nombreAutorizado($persona);
        if ($certificado->nombresContradictorios) {
            return false;
        }
        foreach ($certificado->nombresSinCurp as $historico) {
            if ($nombre[0] === '' || $nombre[1] === '' || $historico !== $nombre) {
                return false;
            }
        }

        return true;
    }

    private function armar(string $folio, $eventos): Fluent
    {
        $primero = $eventos->first();
        $datos = [
            'id' => (int) ltrim($folio, '0') ?: 0,
            'numero_certificado' => $folio,
            // OBS-017: HICE_TIPO es la naturaleza del evento; la certificación del alcance vigente es ANFECA.
            'certificacion' => 'ANFECA',
            'curp_historica' => $eventos->pluck('hice_curp')->filter()->first(),
            'area_certificacion' => $eventos->pluck('hice_area_certificacion')->filter()->last(),
            'primera_vez' => null,
            'curps' => $eventos->pluck('hice_curp')->map(self::normalizarIdentidad(...))->filter()->unique()->values()->all(),
        ];
        $nombreEvento = fn ($evento) => array_map(self::normalizarIdentidad(...), [
            $evento->hice_nombre, $evento->hice_apaterno, $evento->hice_amaterno,
        ]);
        $datos['nombresSinCurp'] = $eventos
            ->filter(fn ($evento) => self::normalizarIdentidad($evento->hice_curp) === '')
            ->map($nombreEvento)->values()->all();
        $nombres = $eventos->map($nombreEvento)->all();
        $datos['nombresContradictorios'] = collect([0, 1, 2])->contains(
            fn ($campo) => count(array_unique(array_filter(array_column($nombres, $campo)))) > 1
        );
        $max = (int) config('anfeca_8088.refrendos_maximos', 7);
        for ($i = 1; $i <= $max; $i++) {
            $datos['refrendo_'.$i] = null;
        }
        foreach ($eventos as $e) {
            $numero = trim((string) $e->hice_numero_certificacion);
            if ($numero === '0' || strcasecmp($numero, 'PV') === 0) {
                $datos['primera_vez'] = trim((string) $e->hice_anio_certificacion);
            } elseif (ctype_digit($numero) && (int) $numero >= 1 && (int) $numero <= $max) {
                $datos['refrendo_'.(int) $numero] = trim((string) $e->hice_anio_certificacion);
            }
        }

        return new Fluent($datos);
    }
}
