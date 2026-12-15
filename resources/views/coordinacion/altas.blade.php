@extends('coordinacion.layout')
@section('titulo', 'Altas administrativas')
@section('contenido')
    <div data-vue="InvitacionesOperador" data-props="{{ json_encode($props, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}"></div>
@endsection
