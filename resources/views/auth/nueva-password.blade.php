<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="referrer" content="no-referrer">
    <style>[hidden] { display: none !important; }</style>

    <title>Nueva Contraseña | ANFECA</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="stylesheet"
          href="{{ asset('css/certificacion.css') }}">

    <link rel="stylesheet"
          href="{{ asset('css/recuperar-password.css') }}?v=5"
    <link rel="stylesheet" href="{{ asset('css/solicitante-compacto.css') }}">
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
        <div id="enlace-verificando" class="mensaje-recuperacion">Verificando el enlace…</div>
        <div id="enlace-invalido" class="errores-recuperacion" hidden>
            <p>El enlace es inválido, ya fue utilizado o ha expirado.</p>
            <p><a href="{{ route('password.request') }}">Solicite uno nuevo</a>.</p>
        </div>

        <form method="POST"
              action="{{ route('password.update') }}"
              class="formulario-recuperacion"
              id="formulario-nueva-password"
              hidden>

            @csrf

            <input type="hidden" name="token" id="campo-token" value="">

            <input type="hidden" name="email" id="campo-email" value="">

            <div id="vue-nueva-password"></div>

            <div class="botones-recuperacion">
                <a href="{{ route('login') }}"
                   class="boton-rojo">
                    Anterior
                </a>

                <button type="submit" class="boton-rojo">
                    Guardar Contraseña
                </button>
            </div>
        </form>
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
<script>
(function () {
    var datos = new URLSearchParams(location.hash.slice(1));
    var token = datos.get('t') || '', email = datos.get('e') || '';
    // Se retira el fragmento de la barra de direcciones y del historial.
    if (location.hash) { history.replaceState(null, '', location.pathname); }
    var verificando = document.getElementById('enlace-verificando');
    var invalido = function () { verificando.hidden = true; document.getElementById('enlace-invalido').hidden = false; };
    if (!token || !email) { invalido(); return; }
    fetch(@json(route('password.validar')), {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                   'X-CSRF-TOKEN': @json(csrf_token()) },
        body: JSON.stringify({ token: token, email: email })
    }).then(function (r) { return r.ok ? r.json() : { valido: false }; }).then(function (r) {
        if (!r.valido) { invalido(); return; }
        document.getElementById('campo-token').value = token;
        document.getElementById('campo-email').value = email;
        verificando.hidden = true;
        document.getElementById('formulario-nueva-password').hidden = false;
    }).catch(invalido);
})();
</script>
</body>
</html>
