@extends('coordinacion.layout')

@section('titulo', 'Evaluaciones')

@section('contenido')

<section class="coord-evaluaciones">

    <h1>Evaluaciones</h1>

    <p>
        Seguimiento de la evaluación académica de expedientes completos.
    </p>

    @if(session('recepcion_correcta'))
        <div class="ev-exito" role="status">
            {{ session('recepcion_correcta') }}
        </div>
    @endif

    @if($errors->any())
        <div class="ev-error" role="alert">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    {{-- OBS-17.2-08: indicadores reactivos (Vue); los valores iniciales los calcula Laravel desde PostgreSQL. --}}
    <div data-vue="EvaluacionesIndicadores" data-props="{{ json_encode([
        'resumen' => ['completadas' => (int) $resumen->completadas, 'evaluadas' => (int) $resumen->evaluadas, 'total' => (int) $resumen->total],
        'urls' => ['completadas' => route('coordinacion.evaluaciones', ['estado' => 'completadas']), 'evaluadas' => route('coordinacion.evaluaciones', ['estado' => 'evaluadas']), 'total' => route('coordinacion.evaluaciones')],
    ], JSON_UNESCAPED_UNICODE) }}"></div>

    <div class="ev-panel">

        <h2>Expedientes para evaluación</h2>

        <form method="GET"
              action="{{ route('coordinacion.evaluaciones') }}"
              class="ev-filtros">

            <label>
                Folio de solicitud
                <input type="number"
                       name="folio"
                       min="1"
                       value="{{ $datos['folio'] ?? '' }}">
            </label>

            <label>
                Estado
                <select name="estado">
                    <option value="">Todos</option>

                    @foreach([
                        'completadas' => 'Pendientes de evaluación',
                        'evaluadas' => 'Con evaluación'
                    ] as $valor => $etiqueta)

                        <option value="{{ $valor }}"
                            @selected(
                                ($datos['estado'] ?? '') === $valor
                            )>
                            {{ $etiqueta }}
                        </option>

                    @endforeach
                </select>
            </label>

            <button type="submit" class="ev-boton">
                Consultar
            </button>

            <a href="{{ route('coordinacion.evaluaciones') }}">
                Limpiar
            </a>

        </form>

        {{-- Tabla en Vue (H-07/H-08/H-09): consecutivo, evaluación numérica y resultado automático. --}}
        <div data-vue="EvaluacionesTabla" data-props="{{ json_encode(['filas' => $filas, 'minimo' => $parametros['minimo'], 'maximo' => $parametros['maximo']], JSON_UNESCAPED_UNICODE) }}"></div>

        {{ $solicitudes->links() }}

    </div>

</section>

@endsection

@push('estilos')
<link rel="stylesheet" href="{{ asset('css/vistas/coordinacion_evaluaciones.css') }}">
@endpush
