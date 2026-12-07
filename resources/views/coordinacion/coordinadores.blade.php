@extends('coordinacion.layout')

@section('titulo', 'Coordinadores de zona')

@section('contenido')
@php
    $filas = $coordinadores->getCollection()->values()->map(function ($c, $i) use ($coordinadores, $resolucionZonas, $estadoActivo) {
        $region = $resolucionZonas->deInstitucion($c->institucion !== null ? (int) $c->institucion : null);

        return [
            'id' => (int) $c->id,
            'numero' => $coordinadores->firstItem() + $i,
            'nombre' => $c->nombre,
            'paterno' => $c->paterno,
            'materno' => $c->materno,
            'nombre_completo' => trim(implode(' ', [$c->nombre, $c->paterno, $c->materno])),
            'correo' => $c->correo,
            'estado' => (string) $c->estado,
            'estado_texto' => $estadoActivo !== null && (string) $c->estado === (string) $estadoActivo ? 'Activa' : (string) $c->estado,
            'alcance' => $region->clasificada() && empty($region->advertencias) ? $region->etiqueta : 'Sin asignación regional válida',
            'zona' => $region->numero,
            'afiliacion' => $c->afiliacion,
            'url' => route('coordinacion.coordinadores.administrar', $c->id),
        ];
    })->all();

    $propsCoordinadores = [
        'coordinadores' => $filas,
        'total' => (int) $total,
        'zonas' => collect($zonasOficiales)->map(fn ($z, $n) => ['numero' => (int) $n, 'nombre' => $z['nombre']])->values()->all(),
        'busqueda' => $busqueda,
        'urlListado' => route('coordinacion.coordinadores'),
        'urlRegistrar' => route('coordinacion.coordinadores.registrar'),
        'urlInstitucion' => route('coordinacion.api.institucion'),
        'estadoActivo' => (string) $estadoActivo,
        'estadoInactivo' => (string) config('anfeca_8088.estatus_usuario.INACTIVO'),
    ];
@endphp

{{-- Administración de coordinadores: componente Vue (CoordinadoresAdmin). Blade solo entrega el punto de montaje, los datos y la paginación. --}}
<div data-vue="CoordinadoresAdmin" data-props="{{ json_encode($propsCoordinadores, JSON_UNESCAPED_UNICODE) }}"></div>

<div class="coord-paginacion">{{ $coordinadores->links() }}</div>
@endsection
