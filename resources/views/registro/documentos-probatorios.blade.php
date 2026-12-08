@php
    $esArticulo14 = $esArticulo14 ?? false;
    $documentosBloqueados = $documentosBloqueados ?? false;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Documentos Probatorios | ANFECA</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="stylesheet"
          href="{{ asset('css/certificacion.css') }}">

    <link rel="stylesheet"
          href="{{ asset('css/documentos-probatorios.css') }}?v=obs-024">
    <link rel="stylesheet"
          href="{{ asset('css/documentos-compartidos.css') }}">

	<link rel="stylesheet"
	      href="{{ asset('css/barra-usuario-certificacion.css') }}">


    <!-- tipografia-global-97159 -->
    <link rel="stylesheet" href="{{ asset('css/tipografia-global-anfeca.css') }}?v=97159">

<link rel="stylesheet" href="{{ asset('css/anfeca-layout-compacto-v3.css') }}?v=3">
<link rel="stylesheet" href="{{ asset('css/anfeca-avisos.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/anfeca-compacto-v4.css') }}?v=obs026">
    {{-- H-021: estructura común (pie al fondo sin pie fijo) --}}
    <link rel="stylesheet" href="{{ asset('css/anfeca-estructura.css') }}?v={{ @filemtime(public_path('css/anfeca-estructura.css')) ?: 'h021' }}">
</head>

<body @if(request()->is("preview/*")) class="modo-preview" @endif>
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

    @include('components.barra-usuario-certificacion')

    <div class="cert-layout">
    @include('components.sidebar-certificacion')

    <main class="contenido cert-main">

        <!-- ENCABEZADO INSTITUCIONAL REUTILIZABLE VUE 3 -->
        <div
            data-vue-encabezado
            data-titulo="Documentos Probatorios"
            data-descripcion="Adjunte los documentos probatorios requeridos para respaldar su solicitud de certificación por primera vez o refrendo.">
        </div>

        @if(session('success'))
            <div class="mensaje-exito">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mensaje-error">
                <strong>Revisa los siguientes campos:</strong>
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($soloLigaPendiente ?? false)
            <div class="mensaje-exito" role="status">
                Tus documentos permanecen guardados.

                @if($ligaEnviadoPendiente ?? false)
                    Para complementar tu expediente, registra la
                    liga de acceso a tus evidencias documentales.
                    Esta actualización no modifica tu folio,
                    fecha de envío ni estado de solicitud.
                @else
                    Completa únicamente la liga de evidencias
                    para continuar.
                @endif
            </div>
        @elseif($documentosBloqueados)
            <div class="mensaje-exito" role="status">
                Tus documentos probatorios han sido guardados.
                Ahora solo puedes consultarlos.
            </div>
        @endif

        @if(session('error'))
            <div class="mensaje-error" role="alert">
                {{ session('error') }}
            </div>
        @endif

        <form
            method="POST"
            action="{{ route(
                ($ligaEnviadoPendiente ?? false)
                    ? 'registro.documentos.complementar-liga'
                    : 'registro.documentos.guardar'
            ) }}"
            enctype="multipart/form-data"
            class="formulario"
        
@if(request()->is("preview/*"))
    onsubmit="return false;"
@endif
>
            @csrf

            <div
                id="vue-documentos-probatorios"
                class="{{ $esArticulo14 ? 'vista-refrendo-articulo' : '' }}"
                data-academicos="{{ json_encode($academicos) }}"
                data-nuevos="{{ json_encode($nuevos) }}"
                data-link="{{ $link }}"
                data-es-articulo-14="{{ $esArticulo14 ? '1' : '0' }}"
                data-documentos-bloqueados="{{ $documentosBloqueados ? '1' : '0' }}"
                data-formato-articulo14-url="{{ $formatoArticulo14Url ?? '' }}"
                data-solo-liga-pendiente="{{ ($soloLigaPendiente ?? false) ? '1' : '0' }}"
                data-pide-link="{{ ($pideLink ?? false) ? '1' : '0' }}"
            ></div>

            <div class="botones">
                <a href="{{ route('registro.formacion') }}"
                   class="boton">
                    Anterior
                </a>

                @if($soloLigaPendiente ?? false)
                    <button type="submit" class="boton">
                        Guardar liga
                    </button>
                @elseif($documentosBloqueados)
                    <a href="{{ route('registro.compromiso') }}"
                       class="boton">
                        Siguiente
                    </a>
                @else
                    <button type="submit" class="boton">
                        Guardar
                    </button>
                @endif
            </div>
        </form>
    </main>
</div>

    <footer class="pie-pagina">
        <div class="origen">
            Hecho en México<br>
            D.R. © {{ date('Y') }}
        </div>

        <div class="legal">
            Sistema de Certificación Académica ANFECA.
            Consulta el aviso de privacidad institucional.
        </div>
    </footer>

</div>
</body>
</html>
