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

    <div class="ev-indicadores">

        @foreach([
            ['Pendientes de evaluación', 'completadas'],
            ['Con evaluación registrada', 'evaluadas'],
            ['Expedientes completos', 'total']
        ] as [$etiqueta, $campo])

            <a class="ev-indicador"
               href="{{ route(
                   'coordinacion.evaluaciones',
                   $campo === 'total'
                       ? []
                       : ['estado' => $campo]
               ) }}">
                <span>{{ $etiqueta }}</span>
                <strong>{{ $resumen->{$campo} }}</strong>
            </a>

        @endforeach

    </div>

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
