<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="referrer" content="no-referrer">

    <title>Nueva Contraseña | ANFECA</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="stylesheet"
          href="{{ asset('css/certificacion.css') }}">

    <link rel="stylesheet"
          href="{{ asset('css/recuperar-password.css') }}?v=5"
</head>

<body>
<div class="pagina-recuperacion">

    <header class="encabezado">
        <div class="logos">
            
            <img src="{{ asset('images/logo-certificacion.png') }}"
                 alt="Certificación ANFECA">
        </div>

        <h1>RECUPERACIÓN DE CONTRASEÑA</h1>

        <div class="coordinacion">
            Coordinación Nacional de<br>
            Certificación Académica
        </div>
    </header>

    <main class="contenido-recuperacion">

        @if($errors->any())
            <div class="errores-recuperacion">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        {{-- El token llega en el fragmento de la URL (#t=…&e=…): nunca se envía al servidor en la petición GET, por lo que
             no queda en los registros de Apache ni de Laravel. Se valida con una petición POST antes de mostrar el formulario. --}}
        <div id="vue-nueva-password"
             data-url-validar="{{ route('password.validar') }}"
             data-url-actualizar="{{ route('password.update') }}"
             data-url-solicitar="{{ route('password.request') }}"
             data-url-login="{{ route('login') }}"
             data-csrf="{{ csrf_token() }}"></div>
    </main>

    <footer class="pie-pagina">
        <div class="origen">
            Hecho en México<br>
            D.R. © {{ date('Y') }}
        </div>

        <div class="legal">
            Sistema de Certificación Académica ANFECA.
        </div>
    </footer>

</div>
</body>
</html>
