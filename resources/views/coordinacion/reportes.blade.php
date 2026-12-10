@extends('coordinacion.layout')

@section('titulo', 'Reportes')

@section('contenido')
    <div class="coord-titulo-seccion">
        <h1>REPORTES</h1>
        <p>Consulta y exportación de Registros, Solicitudes y Evaluaciones dentro de su alcance: <strong>{{ $alcance }}</strong>.</p>
    </div>

    <div data-vue="ReportesCoordinacion" data-props="{{ json_encode(['opciones' => $opciones, 'urlApi' => url('coordinacion/api/reportes'), 'urlExportar' => url('coordinacion/reportes')]) }}">
        <p class="coord-cargando">Cargando reportes…</p>
    </div>
@endsection
