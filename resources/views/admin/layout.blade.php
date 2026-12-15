<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titulo', 'Administración técnica') | ANFECA</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="stylesheet" href="{{ asset('css/certificacion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/barra-usuario-certificacion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tipografia-global-anfeca.css') }}?v=97159">
    <link rel="stylesheet" href="{{ asset('css/anfeca-layout-compacto.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/anfeca-layout-compacto-v3.css') }}?v=3">
    <link rel="stylesheet" href="{{ asset('css/anfeca-avisos.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/anfeca-compacto-v4.css') }}?v=r04">
    {{-- Mismo sistema visual que Coordinación (clases coord-*), módulo independiente. --}}
    <link rel="stylesheet" href="{{ asset('css/coordinacion.css') }}?v=16">
</head>
<body class="coord-body">
<div class="coord-pagina">
    @include('components.anfeca.encabezado-institucional')

    <div class="barra-usuario barra-usuario-certificacion coord-barra-usuario">
        <div class="barra-usuario-identidad"><span class="icono-usuario" aria-hidden="true">◉</span><span>Usuario: {{ auth()->user()->name }}</span></div>
        <span class="coord-chip">Administración técnica</span>
        <form method="POST" action="{{ route('logout') }}" class="form-cerrar-sesion">@csrf<button type="submit" class="boton-cerrar-sesion">Cerrar sesión</button></form>
    </div>

    <div class="coord-layout">
        <aside class="coord-menu">
            <div class="coord-menu-titulo">Administración</div>
            <nav aria-label="Módulo de administración técnica">
                @foreach (config('anfeca_admin.menu') as $opcion)
                    @php $activa = request()->routeIs($opcion['ruta'].'*'); @endphp
                    <a href="{{ route($opcion['ruta']) }}" class="coord-menu-item {{ $activa ? 'activo' : '' }}" @if ($activa) aria-current="page" @endif>
                        <span class="coord-menu-icono" aria-hidden="true">{{ $opcion['icono'] }}</span><span>{{ $opcion['etiqueta'] }}</span>
                    </a>
                @endforeach
                @if (\App\Services\Admin\AutorizacionAdmin::administraUsuarios(auth()->user()))
                    <a href="{{ route('admin.emisores') }}" class="coord-menu-item {{ request()->routeIs('admin.emisores*') ? 'activo' : '' }}" @if (request()->routeIs('admin.emisores*')) aria-current="page" @endif>
                        <span class="coord-menu-icono" aria-hidden="true">✉</span><span>Emisores de invitaciones</span>
                    </a>
                @endif
            </nav>
        </aside>
        <main class="coord-contenido">@yield('contenido')</main>
    </div>

    @include('components.anfeca.pie-institucional')
</div>
</body>
</html>
