@extends('coordinacion.layout')
@section('titulo', 'Altas administrativas')
@section('contenido')
    <div class="coord-titulo-seccion"><h1>Altas administrativas</h1></div>
    <div id="plan-d" data-opciones="{{ json_encode($opciones) }}" data-csrf="{{ csrf_token() }}"></div>
@endsection
