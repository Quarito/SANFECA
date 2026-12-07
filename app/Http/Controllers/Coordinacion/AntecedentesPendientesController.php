<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Anfeca\IncidenciasAntecedentes;
use App\Services\Coordinacion\AlcanceZona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Bandeja interna de antecedentes pendientes (incidencias que notifican los solicitantes). Exclusiva del superusuario
 * con alcance nacional: los coordinadores regionales no la ven ni pueden invocarla. Sin correo electrónico.
 */
final class AntecedentesPendientesController extends Controller
{
    private function autorizar(Request $request, AlcanceZona $alcance): void
    {
        abort_unless(config('anfeca_8088.confirmacion_antecedentes', false), 404);
        abort_unless($alcance->esNacional($request->user()), 403);
    }

    public function index(Request $request, AlcanceZona $alcance, IncidenciasAntecedentes $incidencias)
    {
        $this->autorizar($request, $alcance);

        $abiertas = $incidencias->abiertas();
        $ids = array_values(array_unique(array_map(fn ($i) => (int) $i['usuario_id'], $abiertas)));

        // Solo nombre para identificar a la persona: sin CURP, RFC ni credenciales.
        $nombres = $ids === [] ? collect() : DB::table('usuario as u')
            ->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')
            ->whereIn('u.usua_id_usuario', $ids)
            ->get(['u.usua_id_usuario as id', 'p.pers_nombre as n', 'p.pers_apellido_paterno as ap', 'p.pers_apellido_materno as am'])
            ->mapWithKeys(fn ($f) => [(int) $f->id => trim($f->n.' '.$f->ap.' '.$f->am)]);

        $organismos = DB::table('organismo_accede_certificacion')->pluck('orac_siglas', 'orac_id_organismo_accede_certificacion');

        return view('coordinacion.antecedentes-pendientes', [
            'incidencias' => array_map(fn ($i) => $i + [
                'solicitante' => $nombres[(int) $i['usuario_id']] ?? 'Solicitante no localizado',
                'organismo_siglas' => $i['organismo'] ? ($organismos[(int) $i['organismo']] ?? null) : null,
            ], $abiertas),
        ]);
    }

    public function atender(Request $request, AlcanceZona $alcance, IncidenciasAntecedentes $incidencias, string $incidencia)
    {
        $this->autorizar($request, $alcance);

        try {
            $resultado = $incidencias->atender($incidencia, (int) $request->user()->id);
        } catch (\Throwable $e) {
            return back()->with('coordinacion_conflicto', ['mensaje' => 'No fue posible marcar la incidencia en atención.']);
        }

        abort_if($resultado === null, 404);

        return redirect()->route('coordinacion.antecedentes')->with('estado_incidencia', 'La incidencia quedó en atención.');
    }

    public function resolver(Request $request, AlcanceZona $alcance, IncidenciasAntecedentes $incidencias, string $incidencia)
    {
        $this->autorizar($request, $alcance);

        $datos = $request->validate([
            'evidencia' => ['required', 'string', 'min:10', 'max:'.IncidenciasAntecedentes::MAX_EVIDENCIA],
        ], [
            'evidencia.required' => 'Describa la atención realizada para resolver la incidencia.',
            'evidencia.min' => 'Describa la atención realizada (mínimo 10 caracteres).',
        ]);

        try {
            $resultado = $incidencias->resolver($incidencia, (int) $request->user()->id, $datos['evidencia']);
        } catch (\Throwable $e) {
            return back()->with('coordinacion_conflicto', ['mensaje' => 'No fue posible resolver la incidencia.']);
        }

        abort_if($resultado === null, 404);

        return redirect()->route('coordinacion.antecedentes')
            ->with('estado_incidencia', 'Incidencia resuelta. El solicitante deberá confirmar nuevamente sus antecedentes.');
    }
}
