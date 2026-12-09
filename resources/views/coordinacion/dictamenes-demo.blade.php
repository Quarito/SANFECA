@extends('coordinacion.layout')
@section('titulo','Dictámenes — demostración')
@section('contenido')
<div id="vue-dictamenes-demo" data-filas="{{ json_encode($filas, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}"><p>Cargando dictámenes…</p></div>
@endsection
