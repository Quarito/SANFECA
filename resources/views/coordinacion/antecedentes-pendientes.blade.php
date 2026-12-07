@extends('coordinacion.layout')

@section('titulo', 'Antecedentes pendientes')

@section('contenido')
    <div class="coord-titulo-seccion">
        <h1>Antecedentes pendientes</h1>
        <p>Notificaciones de solicitantes que no confirmaron la información de su certificación. Atiéndalas en
           <a href="{{ route('coordinacion.certificados') }}">Certificados y refrendos</a>; al resolverlas, el solicitante
           deberá confirmar de nuevo sus antecedentes. <a href="{{ route('coordinacion.seguimiento') }}">Volver a Seguimiento de registros</a></p>
    </div>

    @if (session('estado_incidencia'))
        <div class="anfeca-aviso anfeca-aviso--exito" role="status">{{ session('estado_incidencia') }}</div>
    @endif
    @if ($errors->any())
        <div class="anfeca-aviso anfeca-aviso--error" role="alert">{{ $errors->first() }}</div>
    @endif

    @if (count($incidencias) === 0)
        <section class="coord-panel"><p>No hay antecedentes pendientes de atención.</p></section>
    @else
        <section class="coord-panel">
            <div class="coord-tabla-contenedor">
                <table class="coord-tabla" data-bandeja-antecedentes>
                    <caption class="sr-only">Incidencias abiertas</caption>
                    <thead>
                        <tr><th>Solicitante</th><th>Certificación</th><th>Folio</th><th>Observación</th><th>Recibida</th><th>Estado</th><th>Atención</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($incidencias as $i)
                        <tr data-incidencia="{{ $i['id'] }}">
                            <td>{{ $i['solicitante'] }}<br><a href="{{ route('coordinacion.seguimiento.ver', $i['usuario_id']) }}">Ver registro</a></td>
                            <td>{{ $i['certificacion'] }}@if ($i['organismo_siglas']) · {{ $i['organismo_siglas'] }}@endif</td>
                            <td>@if ($i['folio']) <a href="{{ route('coordinacion.certificados', ['folio' => $i['folio']]) }}">{{ $i['folio'] }}</a> @else — @endif</td>
                            <td>{{ $i['observacion'] }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($i['creada_en'])->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</td>
                            <td>{{ $i['estado'] === 'en_atencion' ? 'En atención' : 'Pendiente' }}</td>
                            <td>
                                @if ($i['estado'] === 'pendiente')
                                    <form method="POST" action="{{ route('coordinacion.antecedentes.atender', $i['id']) }}">
                                        @csrf
                                        <button type="submit" class="boton">Atender</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('coordinacion.antecedentes.resolver', $i['id']) }}">
                                        @csrf
                                        <label for="evidencia-{{ $i['id'] }}">Evidencia de la atención</label>
                                        <textarea id="evidencia-{{ $i['id'] }}" name="evidencia" rows="3" maxlength="1000" required></textarea>
                                        <button type="submit" class="boton">Resolver</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
