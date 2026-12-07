<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
@vite(['resources/css/app.css', 'resources/js/app.js'])
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Autorización de Datos | ANFECA</title>

    <link rel="stylesheet"
          href="{{ asset('css/certificacion.css') }}">

    <link rel="stylesheet"


          href="{{ asset('css/panel-anfeca.css') }}">

<link rel="stylesheet" href="{{ asset('css/vistas/solicitante_mis-datos-1.css') }}">


<link rel="stylesheet" href="{{ asset('css/vistas/solicitante_mis-datos-2.css') }}">


    <!-- CSS global de homologación ANFECA -->
    <link rel="stylesheet"
          href="{{ asset('css/tipografia-global-anfeca.css') }}?v=97170">


<link rel="stylesheet"
      href="{{ asset('css/anfeca-mis-datos-compacto-v6.css') }}?v=6">

    {{-- OBS-026: capa compacta común del solicitante --}}
    <link rel="stylesheet" href="{{ asset('css/anfeca-compacto-v4.css') }}?v=obs026">
    {{-- H-021: estructura común (pie al fondo sin pie fijo) --}}
    <link rel="stylesheet" href="{{ asset('css/anfeca-estructura.css') }}?v={{ @filemtime(public_path('css/anfeca-estructura.css')) ?: 'h021' }}">
</head>

<link rel="stylesheet" href="{{ asset('css/vistas/solicitante_mis-datos-3.css') }}">



<body>
<div class="pagina-anfeca">

    <header class="encabezado">
        <div class="logos">

            <img src="{{ asset('images/logo-certificacion.png') }}"
                 alt="Certificación">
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

    <div class="barra-usuario barra-usuario-acciones">

    <div class="usuario-bienvenida">
        <span class="icono-usuario">◉</span>
        <span>
            Bienvenido de nuevo:
            {{ auth()->user()->name }}
        </span>
    </div>

    <form method="POST" action="{{ route('logout') }}">
        @csrf

        <button type="submit" class="btn-cerrar-sesion">
            Cerrar sesión
        </button>
    </form>

</div>

    <div class="cert-layout">

    @include('components.sidebar-certificacion')

    <main class="contenido cert-main">
        <div class="panel-contenedor">

		@if(session('success'))
    <div class="mensaje-exito" role="status">
        {{ session('success') }}
    </div>
@endif

	@if(session('error'))
    <div class="mensaje-error" role="alert">{{ session('error') }}</div>
@endif

    @if($errors->any())
    <div class="mensaje-error" role="alert">
        <strong>No fue posible guardar los cambios:</strong>
        <ul>
            @foreach(array_unique($errors->all()) as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif



            <div
                data-vue-encabezado
                data-titulo="Autorización de Datos"
                data-descripcion="Consulte la información personal registrada en el sistema y autorice sus datos para continuar con el proceso de certificación.">
            </div>

            
            
<div
    id="vue-actualizar-datos"
	 style="width: 100%; min-width: 0;"    
data-datos="{{ json_encode([
        'curp' => old('curp', $datos->curp),
        'rfc' => old('rfc', $datos->rfc),
        'nombres' => old('nombres', $datos->nombres),
        'apellido_paterno' => old('apellido_paterno', $datos->apellido_paterno),
        'apellido_materno' => old('apellido_materno', $datos->apellido_materno),
        'genero' => old('genero', $datos->genero),
        'calle' => old('calle', $datos->calle),
        'numero_exterior' => old('numero_exterior', $datos->numero_exterior),
        'numero_interior' => old('numero_interior', $datos->numero_interior),
        'codigo_postal' => old('codigo_postal', $datos->codigo_postal),
        'entidad_federativa' => old('entidad_federativa', $datos->entidad_federativa),
        'colonia' => old('colonia', $datos->colonia),
        'municipio' => old('municipio', $datos->municipio),
        'correo_electronico' => old('correo_electronico', $datos->correo_electronico),
        'telefono_particular' => old('telefono_particular', $datos->telefono_particular),
        'telefono_celular' => old('telefono_celular', $datos->telefono_celular)
    ]) }}"
    data-accion="{{ route('mis-datos.update') }}"
    data-csrf="{{ csrf_token() }}"
    data-editar="{{ $errors->any() ? '1' : '0' }}"
    data-accion-autorizar="{{ route('mis-datos.autorizar') }}"
    data-url-siguiente="{{ route('registro.certificacion') }}"    
    data-autorizado="{{ $datos->datos_autorizados ? '1' : '0' }}"
></div>

           

        
                </div>
    </main>

</div>

<footer class="pie-pagina">
        <div class="origen">
            Hecho en México<br>
            D.R. © {{ date('Y') }}
        </div>

        <div class="legal">
            Esta página puede ser reproducida con fines no lucrativos,
            siempre y cuando no se mutile, se cite la fuente completa
            y su dirección electrónica.
            De otra forma requiere permiso previo por escrito
            de la institución.

            <strong>AVISO DE PRIVACIDAD.</strong>
        </div>
    </footer>

</div>
@include('partials.control-sesion')
</body>
</html>
