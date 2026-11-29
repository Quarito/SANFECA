<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-certificacion.png') }}">
@vite(['resources/css/app.css', 'resources/js/app.js'])
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Certificación | ANFECA</title>

    <link rel="stylesheet"
	          href="{{ asset('css/certificacion.css') }}">
	<link rel="stylesheet"
	      href="{{ asset('css/certificacion-vue.css') }}?v={{ filemtime(public_path('css/certificacion-vue.css')) }}">

    <link rel="stylesheet"
          href="{{ asset('css/barra-usuario-certificacion.css') }}">

    <!-- tipografia-global-97159 -->
    <link rel="stylesheet"
          href="{{ asset('css/tipografia-global-anfeca.css') }}?v=97163">


<link rel="stylesheet" href="{{ asset('css/anfeca-layout-compacto-v3.css') }}?v=3">
    {{-- OBS-027: avisos institucionales de convocatoria --}}
    <link rel="stylesheet" href="{{ asset('css/anfeca-avisos.css') }}?v={{ @filemtime(public_path('css/anfeca-avisos.css')) ?: 'h014' }}">
    <link rel="stylesheet" href="{{ asset('css/anfeca-compacto-v4.css') }}?v=obs026">
    {{-- H-021: estructura común (pie al fondo sin pie fijo) --}}
    <link rel="stylesheet" href="{{ asset('css/anfeca-estructura.css') }}?v={{ @filemtime(public_path('css/anfeca-estructura.css')) ?: 'h021' }}">
</head>
<body @if(request()->is("preview/*")) class="modo-preview" @endif>

<div class="pagina-anfeca">

    <!-- ENCABEZADO INSTITUCIONAL -->
    <header class="encabezado">
        <div class="logos">
            

            <img src="{{ asset('images/logo-certificacion.png') }}"
                 alt="Logotipo de certificación">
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

    <!-- USUARIO -->
    @include('components.barra-usuario-certificacion')

    <div class="cert-layout">
    @include('components.sidebar-certificacion')

	@php
	    $convocatorias = $convocatorias ?? ['puede_iniciar' => false, 'certificaciones' => [], 'mensaje' => null, 'proxima' => null];
	    $sinConvocatoria = !($convocatorias['puede_iniciar'] ?? false) && empty($convocatorias['borrador']);
	    $sinConvocatoria = $sinConvocatoria || !empty($convocatorias['bloquear_avance']);
	@endphp

    {{-- H-014: sin convocatoria disponible, el aviso se centra en el área de contenido (encabezado, menú y pie se conservan). --}}
    {{-- H-020: solicitud ENVIADA en modo consulta. Datos de PostgreSQL (solicitud, tipo de personal, área, convocatoria);
         sin formulario ni selección: el servidor rechaza cualquier modificación. --}}
    <main class="contenido cert-main certificacion-contenido certificacion-consulta">
        <div data-vue-encabezado data-titulo="Certificación" data-descripcion="Consulta de la solicitud enviada."></div>

        @if(session('error'))
            <div class="mensaje-error" role="alert">{{ session('error') }}</div>
        @endif

        <section class="ficha-consulta-solicitud" aria-labelledby="titulo-consulta-solicitud">
            <h2 id="titulo-consulta-solicitud">Solicitud enviada <span class="etiqueta-consulta">Solo consulta</span></h2>
            <dl>
                <div><dt>Folio</dt><dd>{{ $solicitud->folio }}</dd></div>
                <div><dt>Certificación</dt><dd>{{ $solicitud->certificacion }}</dd></div>
                <div><dt>Tipo de trámite</dt><dd>{{ $solicitud->tipo_tramite === 'refrendo' ? 'Refrendo' : 'Primera vez' }}</dd></div>
                <div><dt>Tipo de personal académico</dt><dd>{{ $solicitud->tipo_personal }}</dd></div>
                <div><dt>Área de certificación</dt><dd>{{ $area }}</dd></div>
                @if($solicitud->tipo_tramite === 'refrendo')
                    <div><dt>Certificado anterior</dt><dd>{{ $solicitud->numero_certificado }}</dd></div>
                @endif
            </dl>
            <p class="nota-consulta">La información registrada se conserva sin cambios. Puede revisar cada etapa y descargar su acuse desde Finalización.</p>
        </section>

        <div class="botones">
            <a href="{{ route('mis-datos.edit') }}" class="boton">Anterior</a>
            <a href="{{ $siguiente }}" class="boton">Siguiente</a>
        </div>
    </main>
</div>

    <!-- PIE DE PÁGINA -->
    <footer class="pie-pagina">
        <div class="origen">
            Hecho en México<br>
            D.R. © {{ date('Y') }}
        </div>

        <div class="legal">
            Esta página puede ser reproducida con fines no
            lucrativos, siempre y cuando no se mutile,
            se cite la fuente completa y su dirección electrónica.
            De otra forma requiere permiso previo por escrito
            de la institución.
            AVISO DE PRIVACIDAD.
        </div>
    </footer>

</div>

</body>
</html>

