<?php

namespace App\Http\Controllers\Coordinacion;

use App\Http\Controllers\Controller;
use App\Services\Coordinacion\ReportesCoordinacion;
use App\Services\Coordinacion\XlsxFlujo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Reportes de coordinación (Fase 18): consulta y exportación XLSX, SOLO LECTURA. El alcance y el acceso se resuelven en el servidor. */
final class ReportesController extends Controller
{
    public function __construct(private readonly ReportesCoordinacion $reportes)
    {
    }

    private function autorizar(Request $r): void
    {
        abort_unless(ReportesCoordinacion::puede($r->user()), 403, 'Su cuenta no tiene acceso a los reportes de coordinación.');
    }

    public function index(Request $request)
    {
        $this->autorizar($request);

        return response()->view('coordinacion.reportes', ['opciones' => $this->reportes->opciones($request->user()), 'alcance' => $this->reportes->alcanceTexto($request->user())])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function api(Request $request, string $tipo): JsonResponse
    {
        $this->autorizar($request);
        $f = $this->reportes->filtros($request->user(), $tipo, $request->validate($this->reportes->reglas()));

        return response()->json(['tipo' => $tipo] + $this->reportes->pagina($request->user(), $tipo, $f))->header('Cache-Control', 'private, no-store');
    }

    public function exportar(Request $request, string $tipo)
    {
        $this->autorizar($request);
        $u = $request->user();
        $f = $this->reportes->filtros($u, $tipo, $request->validate($this->reportes->reglas()));
        unset($f['pagina'], $f['por_pagina']);
        $ahora = Carbon::now('America/Mexico_City');
        $total = $this->reportes->total($u, $tipo, $f);
        $contexto = array_merge([
            ['Reporte', 'ANFECA · '.ReportesCoordinacion::TIPOS[$tipo]],
            ['Fecha y hora de generación', $ahora->format('d/m/Y H:i:s').' (hora del centro de México)'],
            ['Alcance', $this->reportes->alcanceTexto($u)],
            ['Total de registros exportados', (string) $total],
        ], $this->reportes->descripcionFiltros($u, $tipo, $f) ?: [['Filtros aplicados', 'Ninguno (todos los registros dentro del alcance)']]);
        $tmp = tempnam(sys_get_temp_dir(), 'anfeca_rep_');
        try {
            $n = XlsxFlujo::escribir($tmp, ReportesCoordinacion::TIPOS[$tipo], $contexto, ReportesCoordinacion::ENCABEZADOS[$tipo], $this->reportes->todas($u, $tipo, $f));
        } catch (\Throwable $e) {
            @unlink($tmp);
            \Illuminate\Support\Facades\Log::error('reporte.exportacion', ['tipo' => $tipo, 'motivo' => class_basename($e)]);

            abort(500, 'No fue posible generar el archivo de Excel. No se entregó ningún archivo; inténtelo de nuevo o informe a la administración.');
        }
        $nombre = 'ANFECA_Reporte_'.ReportesCoordinacion::TIPOS[$tipo].'_'.$ahora->format('Ymd_His').'.xlsx';
        \Illuminate\Support\Facades\Log::info('reporte.exportacion', ['tipo' => $tipo, 'filas' => $n]);

        return response()->download($tmp, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }
}
