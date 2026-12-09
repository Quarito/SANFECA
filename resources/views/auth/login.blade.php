<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Registro ANFECA</title>

    <link rel="stylesheet"
          href="{{ asset('css/anfeca-avisos.css') }}?v=1">
    <link rel="stylesheet"
          href="{{ asset('css/login.css') }}?v=obs026">
</head>
<body>

<div class="contenedor">

    <!-- ENCABEZADO -->
    <header class="encabezado">
    <div class="logos">

        <img src="{{ asset('images/certificacion_anfeca.png') }}"
             alt="Certificación Académica ANFECA">
    </div>

        <h1>
            SISTEMA DE<br>
            CERTIFICACIÓN DE LA ANFECA
        </h1>

        <div class="coordinacion">
            Coordinación Nacional de<br>
            Certificación Académica
        </div>
    </header>

    <!-- CONTENIDO -->
    <main class="contenido">

        <section class="fotografia">
            <img src="{{ asset('images/ANFECA.jpg.jpeg') }}"
                 alt="ANFECA">
        </section>

        <section class="acceso">

        <!-- Orientación para usuarios del nuevo sistema -->
        <aside class="aviso-nuevo-sistema-anfeca"
               role="note"
               aria-labelledby="titulo-aviso-registro">
            <div class="aviso-nuevo-sistema-titulo"
                 id="titulo-aviso-registro">
                <span aria-hidden="true">ⓘ</span>
                ¡Bienvenido al nuevo sistema ANFECA!
            </div>

            <p>
                Para solicitar una certificación por primera vez
                o realizar un refrendo, es necesario registrarse
                en este nuevo sistema de ANFECA.
            </p>

            <p>
                Una vez realizado su registro, podrá iniciar sesión
                con su correo electrónico y contraseña.
            </p>
        </aside>

        {{-- OBS-021: acceso visible al registro, antes de usuario y contraseña. --}}
        <div class="registro-acceso">
            <a href="{{ route('registro.datos') }}" class="boton-registrarse">
                Registrarse
            </a>
        </div>


	    {{-- Mensaje de confirmación de recuperación de contraseña --}}
	    @if (session('status'))
	        <div class="mensaje-exito" role="status">
	            <span class="mensaje-exito-icono">✓</span>
	            <span>{{ session('status') }}</span>
	        </div>
	    @endif

	    <form action="{{ route('login.submit') }}"
	          method="POST">
        @csrf

                <label for="email">Usuario (correo electrónico o identificador)</label>
                <input type="text"
                       inputmode="email"
                       maxlength="150"
                       autocapitalize="none"
                       spellcheck="false"
                       id="email"
                       name="email"
                       value="{{ old('email') }}"
                       autocomplete="username"
                       required placeholder="ejemplo@universidad.edu.mx">

                <label for="password">Contraseña</label>
                <input type="password"
                       id="password"
                       name="password"
                       autocomplete="current-password"
                       required>

                @error('email')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
                @error('password')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
                @error('acceso')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror

                <div class="enlaces">
                    <a href="{{ route('password.request') }}">
                        Recuperar contraseña
                    </a>
                </div>

                <div class="botones">
                    <a class="boton"
                       href="{{ route('guia') }}" target="_blank" rel="noopener noreferrer">
                        Guía paso a paso
                    </a>

                    <button type="submit">
                        Iniciar sesión
                    </button>
                </div>
            </form>
        </section>

    </main>

    <!-- PIE DE PÁGINA -->
    <footer class="pie">
        <div class="pie-fecha">
            Hecho en México<br>
            D.R. © 2026
        </div>

        <div class="pie-texto">
            Esta página puede ser reproducida con fines
            no lucrativos, siempre y cuando no se mutile,
            se cite la fuente completa y su dirección
            electrónica. De otra forma requiere permiso
            previo por escrito de la institución.
            <span>
                Aviso de privacidad | Instrumento jurídico
            </span>
        </div>
    </footer>

</div>

</body>
</html>

