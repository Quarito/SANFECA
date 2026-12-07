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
                        'pendientes' => 'Pendientes de entrega',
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

        <div class="ev-scroll">

            <table class="ev-tabla">

                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Solicitante / Institución</th>
                        <th>Trámite</th>
                        
                        
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>

                @forelse($solicitudes as $s)

                    <tr>

                        <td>{{ $s->id }}</td>

                        <td>
                            <strong>
                                {{ $s->nombres }}
                                {{ $s->apellido_paterno }}
                                {{ $s->apellido_materno }}
                            </strong>

                            <small>{{ $s->institucion }}</small>
                        </td>

                        <td>
                            {{ $s->tipo_tramite === 'inicial'
                                ? 'Primera vez'
                                : 'Refrendo' }}

                            <small>
                                {{ $s->area_certificacion }}
                            </small>
                        </td>



                        <td>
                            @if($s->evaluada)
                                Con evaluación registrada
                            @else
                                <span class="ev-verde">
                                    Pendiente de evaluación
                                </span>
                            @endif
                        </td>

                        <td>

                            <a href="{{ route(
                                'coordinacion.solicitudes.ver',
                                $s->id
                            ) }}">
                                Ver expediente
                            </a>

                            @if(!$s->evaluada)
                                <small>
                                    Instrumento de evaluación
                                    pendiente de integración.
                                </small>
                            @endif

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="5">
                            No se encontraron expedientes completos.
                        </td>
                    </tr>

                @endforelse

                </tbody>

            </table>

        </div>

        {{ $solicitudes->links() }}

    </div>

</section>

@endsection

@push('estilos')
<link rel="stylesheet" href="{{ asset('css/vistas/coordinacion_evaluaciones.css') }}">
@endpush
