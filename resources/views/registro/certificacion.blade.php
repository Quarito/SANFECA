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
    <link rel="stylesheet" href="{{ asset('css/anfeca-avisos.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/anfeca-compacto-v4.css') }}?v=obs026">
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

    <main class="contenido cert-main">

        <!-- ENCABEZADO INSTITUCIONAL REUTILIZABLE VUE 3 -->
        <div
            data-vue-encabezado
            data-titulo="Certificación"
            data-descripcion="Seleccione la certificación académica que desea solicitar y complete la información correspondiente.">
        </div>

        @if(session('success'))
            <div class="mensaje-exito">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mensaje-error">
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Los rechazos con redirect()->with('error') también deben verse (OBS-019 conserva los errores). --}}
        @if(session('error'))
            <div class="mensaje-error" role="alert">
                {{ session('error') }}
            </div>
        @endif

        <form method="POST"
              action="{{ route('registro.certificacion.guardar') }}"
              class="formulario"
@if(request()->is("preview/*"))
    onsubmit="return false;"
@endif
>
            @csrf


	@php
	    $convocatorias = $convocatorias ?? ['puede_iniciar' => false, 'certificaciones' => [], 'mensaje' => null, 'proxima' => null];
	    $sinConvocatoria = !($convocatorias['puede_iniciar'] ?? false) && empty($convocatorias['borrador']);
	    $fecha = fn ($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d/m/Y') : '';
	@endphp

	@if($sinConvocatoria)
	{{-- OBS-027: sin convocatoria vigente no se ofrece el formulario ni se puede iniciar un trámite nuevo. --}}
	<div class="anfeca-aviso anfeca-aviso--info aviso-convocatoria" role="status" id="aviso-convocatoria">
	    <p class="aviso-convocatoria-texto">{{ $convocatorias['mensaje'] }}</p>
	    @if(!empty($convocatorias['proxima']))
	        <p class="aviso-convocatoria-fechas">
	            {{ $convocatorias['proxima']['nombre'] }}: registro del
	            <strong>{{ $fecha($convocatorias['proxima']['inicio']) }}</strong> al
	            <strong>{{ $fecha($convocatorias['proxima']['fin']) }}</strong>.
	        </p>
	    @endif
	    <p class="aviso-convocatoria-nota">Puede consultar sus datos personales y, en su caso, sus solicitudes enviadas y acuses.</p>
	</div>
	@else
	<!-- SELECCIÓN DE CERTIFICACIÓN CON VUE 3 -->
	<div
	    id="vue-seleccion-certificacion"
	    data-convocatorias="{{ json_encode($convocatorias) }}"
	    data-tipos-personal-ids="{{ json_encode($tiposPersonalIds ?? []) }}"
        data-tipos-personal="{{ json_encode($tiposPersonalReales ?? []) }}"
        data-areas-certificacion="{{ json_encode($areasReales ?? []) }}"
	    data-numero-certificado-anterior="{{ old('numero_certificado_anterior', $numeroCertificadoGuardado ?? '') }}"
		data-seleccion="{{ json_encode([
	        'certificacion' => old(
	            'certificacion',
	            $seleccion?->certificacion
	        ),
	        'tipo_personal' => old(
	            'tipo_personal',
	            $seleccion?->tipo_personal
	        ),
	        'area_certificacion' => old(
	            'area_certificacion',
	            collect($areasReales ?? [])->first(
                fn ($area) => \App\Services\Anfeca\Catalogo::mismaArea(
                    $area, $seleccion?->area_certificacion
                )
            )
	        )
	    ]) }}"
		 data-antecedentes="{{ json_encode($resultadoAntecedentes ?? [
		     'estado' => 'sin_seleccion',
		     'total' => 0,
		     'verificados' => 0,
		     'posibles_coincidencias' => 0,
		     'historial' => []
		 ]) }}"
	></div>
	@endif


            <!-- NAVEGACIÓN -->
            <div class="botones">
		<a href="{{ route('mis-datos.edit') }}"
		   class="boton">
		    Anterior
		</a>

                @unless($sinConvocatoria)
                <button type="submit" class="boton">
                    Siguiente
                </button>
                @endunless
            </div>
        </form>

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

