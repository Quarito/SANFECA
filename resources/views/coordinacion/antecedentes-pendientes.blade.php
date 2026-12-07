@extends('coordinacion.layout')

@section('titulo', 'Antecedentes pendientes')

@section('contenido')
    <div class="coord-titulo-seccion">
        <h1>Antecedentes pendientes</h1>
        <p>Notificaciones de solicitantes que no confirmaron la información de su certificación. Atiéndalas en
           <a href="{{ route('coordinacion.certificados') }}">Certificados y refrendos</a>; al resolverlas, el solicitante
           deberá confirmar de nuevo sus antecedentes. <a href="{{ route('coordinacion.seguimiento') }}">Volver a Seguimiento de registros</a></p>
    </div>

    {{-- La bandeja interactiva es un componente Vue; Blade solo entrega el punto de montaje y los datos iniciales. --}}
    <div data-vue="BandejaAntecedentes" data-props="{{ json_encode(['incidencias' => $incidencias], JSON_UNESCAPED_UNICODE) }}"></div>
@endsection
