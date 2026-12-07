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
<style>
.coord-evaluaciones {
    font-size: 13px;
}
.coord-evaluaciones h1 {
    color: #a34c5a;
    font-size: 24px;
    margin-bottom: 8px;
}
.coord-evaluaciones h2 {
    font-size: 16px;
    color: #244766;
}
.ev-indicadores {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 12px;
    margin: 18px 0;
}
.ev-indicador {
    display: flex;
    flex-direction: column;
    border: 1px solid #dce4ea;
    border-radius: 8px;
    padding: 15px;
    background: #fff;
    color: #34465a;
    text-decoration: none;
}
.ev-indicador strong {
    font-size: 28px;
    color: #a34c5a;
    margin-top: 6px;
}
.ev-panel {
    border: 1px solid #dce4ea;
    background: #fff;
    padding: 15px;
    border-radius: 8px;
}
.ev-filtros {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 12px;
    margin: 15px 0;
}
.ev-filtros label {
    display: grid;
    gap: 4px;
}
.ev-filtros input,
.ev-filtros select,
.ev-recepcion textarea {
    padding: 7px 10px;
    border: 1px solid #ccd5df;
    border-radius: 5px;
}
.ev-scroll {
    overflow-x: auto;
}
.ev-tabla {
    width: 100%;
    min-width: 700px;
    border-collapse: collapse;
}
.ev-tabla th {
    background: #eaf1f8;
    color: #244766;
    text-align: left;
}
.ev-tabla th,
.ev-tabla td {
    padding: 10px;
    border-bottom: 1px solid #e4e8ec;
    vertical-align: top;
}
.ev-tabla small {
    display: block;
    margin-top: 5px;
}
.ev-boton {
    display: inline-block;
    background: white;
    color: #a34c5a;
    border: 1px solid #c9828e;
    border-radius: 20px;
    padding: 6px 12px;
    cursor: pointer;
}
.ev-recepcion {
    margin-top: 8px;
}
.ev-recepcion form {
    min-width: 240px;
    padding: 12px;
    background: #edf4fb;
    border-radius: 6px;
    margin-top: 8px;
}
.ev-recepcion label {
    display: block;
    margin: 10px 0;
}
.ev-recepcion textarea {
    display: block;
    width: 100%;
}
.ev-verde {
    color: #28733e;
    font-weight: 600;
}
.ev-pendiente {
    color: #95631b;
}
.ev-exito,
.ev-error {
    padding: 12px;
    border-radius: 6px;
    margin: 12px 0;
}
.ev-exito {
    background: #e9f6ed;
    color: #28733e;
}
.ev-error {
    background: #fcebec;
    color: #9c3141;
}
@media(max-width:1000px) {
    .ev-indicadores {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}
@media(max-width:520px) {
    .ev-indicadores {
        grid-template-columns: 1fr;
    }
}

</style>
@endpush
