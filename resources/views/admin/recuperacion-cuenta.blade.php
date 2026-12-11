<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Recuperación de acceso administrativo | ANFECA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/certificacion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/recuperar-password.css') }}?v=5">
</head>
<body>
<div class="pagina-recuperacion">
    <header class="encabezado">
        <div class="logos"><img src="{{ asset('images/logo-certificacion.png') }}" alt="Certificación ANFECA"></div>
        <h1>RECUPERACIÓN DE ACCESO ADMINISTRATIVO</h1>
        <div class="coordinacion">Coordinación Nacional de<br>Certificación Académica</div>
    </header>
    <main class="contenido-recuperacion">
        @if($errors->any())
            <div class="errores-recuperacion" id="errores-activacion">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif
        {{-- Pública y sin datos de identidad. En «completar» el token llega en el FRAGMENTO (#t=…&e=…): nunca se envía al servidor en el GET. --}}
        <div id="vue-admin-activacion" data-flujo="recuperacion" data-modo="{{ $modo }}" data-abierta="{{ $abierta ? '1' : '0' }}" data-motivo="{{ $motivo }}" data-habilitada="{{ $abierta ? '1' : '0' }}"
             data-url-solicitar="{{ route('admin.recuperar-cuenta.solicitar') }}" data-url-solicitar-json="{{ route('admin.recuperar-cuenta.solicitar') }}"
             data-url-validar="{{ route('admin.recuperar-cuenta.validar') }}" data-url-guardar="{{ route('admin.recuperar-cuenta.guardar') }}"
             data-url-login="{{ route('login') }}" data-csrf="{{ csrf_token() }}"></div>
    </main>
    <footer class="pie-pagina">
        <div class="origen">Hecho en México<br>D.R. © {{ date('Y') }}</div>
        <div class="legal">Sistema de Certificación Académica ANFECA.</div>
    </footer>
</div>
</body>
</html>
