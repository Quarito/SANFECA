<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Activación del perfil técnico | ANFECA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/certificacion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/recuperar-password.css') }}?v=5">
</head>
<body>
<div class="pagina-recuperacion">
    <header class="encabezado">
        <div class="logos"><img src="{{ asset('images/logo-certificacion.png') }}" alt="Certificación ANFECA"></div>
        <h1>ACTIVACIÓN DEL PERFIL TÉCNICO</h1>
        <div class="coordinacion">Coordinación Nacional de<br>Certificación Académica</div>
    </header>
    <main class="contenido-recuperacion">
        @if($errors->any())
            <div class="errores-recuperacion" id="errores-activacion">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif
        <div class="mensaje-recuperacion" id="activacion-enviada">
            <p>Si la identidad corresponde a la autorizada por la institución y la activación está disponible, se envió un enlace a ese correo. El enlace vence en 30 minutos. Si no llega, puede solicitar otro después de 1 minuto (máximo 5 por hora); cada enlace nuevo invalida el anterior. Un intento fallido no consume la activación: puede reintentar mientras la ventana siga vigente.</p>
            <p><a href="{{ route('login') }}">Volver al inicio de sesión</a></p>
        </div>
    </main>
    <footer class="pie-pagina">
        <div class="origen">Hecho en México<br>D.R. © {{ date('Y') }}</div>
        <div class="legal">Sistema de Certificación Académica ANFECA.</div>
    </footer>
</div>
</body>
</html>
