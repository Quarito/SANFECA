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
	    $sinConvocatoria = ($sinConvocatoria || !empty($convocatorias['bloquear_avance'])) && !($consulta ?? false);
	@endphp

    {{-- H-014: sin convocatoria disponible, el aviso se centra en el área de contenido (encabezado, menú y pie se conservan). --}}
    <main @class(['contenido', 'cert-main', 'certificacion-contenido', 'certificacion-sin-convocatoria' => $sinConvocatoria])>

        <!-- ENCABEZADO INSTITUCIONAL REUTILIZABLE VUE 3 -->
        <div
            data-vue-encabezado
            data-titulo="Certificación"
            @unless($sinConvocatoria)
            data-descripcion="Seleccione la certificación académica que desea solicitar y complete la información correspondiente."
            @endunless>
        </div>

        @if(session('success'))
            <div class="mensaje-exito">
                {{ session('success') }}
            </div>
        @endif

        @php
            $servicioConvocatorias = app(\App\Services\Anfeca\Convocatorias::class);
            $avisosConocidos = [
                $servicioConvocatorias::FUTURA, $servicioConvocatorias::VENCIDA, $servicioConvocatorias::DESHABILITADA,
                $servicioConvocatorias::SIN_CONVOCATORIA, $servicioConvocatorias::PERSONAL,
                $servicioConvocatorias::MODALIDAD, $servicioConvocatorias::AMBIGUA,
            ];
            $errorConvocatoria = collect($errors->all())->first(fn ($mensaje) => in_array($mensaje, $avisosConocidos, true));
            $erroresFormulario = array_diff($errors->all(), $avisosConocidos);
            $avisoConvocatoria = session('aviso_convocatoria')
                ?? ($errorConvocatoria && $errorConvocatoria !== $servicioConvocatorias::SIN_CONVOCATORIA
                    ? $servicioConvocatorias->aviso($errorConvocatoria) : null)
                ?? ($convocatorias['aviso'] ?? null)
                ?? ($errorConvocatoria ? $servicioConvocatorias->aviso($errorConvocatoria) : null);
        @endphp
        @if($avisoConvocatoria)
            <div class="aviso-convocatoria-contenedor">
                <x-aviso-convocatoria :aviso="$avisoConvocatoria" />
            </div>
        @endif

        @if($erroresFormulario !== [])
            <div class="mensaje-error">
                <ul>
                    @foreach($erroresFormulario as $error)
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



	@if(!$sinConvocatoria)
	{{-- H-020.1: solicitud enviada → mismos controles, preseleccionados y bloqueados (fieldset deshabilitado). --}}
	<fieldset class="seleccion-certificacion-consulta" @disabled($consulta ?? false) style="border:0;margin:0;padding:0;min-width:0">
	<!-- SELECCIÓN DE CERTIFICACIÓN CON VUE 3 -->
	<div
	    id="vue-seleccion-certificacion"
	    data-convocatorias="{{ json_encode($convocatorias) }}"
	    data-tipos-personal-ids="{{ json_encode($tiposPersonalIds ?? []) }}"
	    data-organismos="{{ json_encode($organismos ?? []) }}"
	    data-organismo="{{ old('organismo', $organismoPersona ?? '') }}"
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
	</fieldset>
	@endif


            <!-- NAVEGACIÓN -->
            <div class="botones">
		<a href="{{ route('mis-datos.edit') }}"
		   class="boton">
		    Anterior
		</a>

                @if($consulta ?? false)
                <a href="{{ $siguienteConsulta }}" class="boton">Siguiente</a>
                @elseif(! $sinConvocatoria)
                <button type="submit" class="boton">
                    Siguiente
                </button>
                @endif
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

