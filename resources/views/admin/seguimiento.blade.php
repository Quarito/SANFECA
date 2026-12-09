@extends('admin.layout')
@section('titulo', $titulo)
@section('contenido')
<div data-vue="AdminSeguimiento" data-props="{{ json_encode($props, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}"></div>
@endsection
