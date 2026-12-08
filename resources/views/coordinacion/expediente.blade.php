@extends('coordinacion.layout')

@section('titulo', 'Solicitud '.$detalle->folio)

@php
    $nombre = trim(collect([$detalle->nombres, $detalle->apellido_paterno, $detalle->apellido_materno])->filter()->implode(' '));
    $fecha = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone('America/Mexico_City')->format('d/m/Y H:i') : '—';
    $titulo = fn ($t, $otro) => $t === 'Otro' && filled($otro) ? $otro : ($t ?: '—');
    // Cuadrícula principal: grupos de 6 → 3 columnas con 2 documentos cada una (columna por columna).
    $grupos = collect($principales)->chunk(6)->map(fn ($g) => $g->values()->chunk(2));
@endphp
@php
    $lectura = [
        ['etiqueta' => 'Nombre completo', 'valor' => $nombre !== '' ? $nombre : '—', 'ancho' => 'exp113-col-6'],
        ['etiqueta' => 'CURP', 'valor' => $contacto?->curp ?? $detalle->curp ?? '—', 'ancho' => 'exp113-col-3 exp113-curp'],
    ];
    foreach ([['rfc', 'RFC', 'exp113-col-3'], ['genero', 'Género', 'exp113-col-3']] as [$c, $e, $w]) {
        if (filled($contacto?->{$c})) { $lectura[] = ['etiqueta' => $e, 'valor' => $contacto->{$c}, 'ancho' => $w]; }
    }
    $lectura[] = ['etiqueta' => 'Correo electrónico', 'valor' => $detalle->correo_electronico ?? '—', 'ancho' => 'exp113-col-3'];
    foreach ([['telefono_particular', 'Teléfono particular', 'exp113-col-3'], ['telefono_celular', 'Teléfono celular', 'exp113-col-3']] as [$c, $e, $w]) {
        if (filled($contacto?->{$c})) { $lectura[] = ['etiqueta' => $e, 'valor' => $contacto->{$c}, 'ancho' => $w]; }
    }
    if (filled($contacto?->calle)) {
        $lectura[] = ['etiqueta' => 'Domicilio', 'ancho' => 'exp113-col-3',
            'valor' => $contacto->calle.(filled($contacto->numero_exterior) ? ' '.$contacto->numero_exterior : '').(filled($contacto->numero_interior) ? ' int. '.$contacto->numero_interior : '')];
    }
    if (filled($contacto?->entidad_federativa)) { $lectura[] = ['etiqueta' => 'Entidad federativa', 'valor' => $contacto->entidad_federativa, 'ancho' => 'exp113-col-3']; }
    $propsSolicitante = [
        'lectura' => $lectura,
        'edicion' => ($revision && !($revision['evaluada'] ?? true)) ? [
            'url' => route('coordinacion.solicitudes.personal.actualizar', $solicitudId),
            'token' => \App\Http\Controllers\Coordinacion\EdicionPersonalController::token($contacto, $solicitudId),
            'valores' => \App\Http\Controllers\Coordinacion\EdicionPersonalController::valores($contacto),
        ] : null,
        'resultado' => session('admin007_resultado'),
    ];
@endphp

@php
    $tramiteTexto = $detalle->tipo_tramite === 'refrendo'
        ? ($refrendo?->aplica_articulo_14
            ? 'Refrendo por artículo'.(filled($refrendo->inciso_articulo_14) ? ' (inciso '.$refrendo->inciso_articulo_14.')' : '')
            : 'Refrendo')
        : 'Primera vez';
    $opciones = fn ($lista, $etiqueta, $activo = null) => collect($lista)->map(fn ($o) => [
        'id' => $o->id, 'etiqueta' => $o->{$etiqueta}, 'activo' => $activo ? (bool) $o->{$activo} : true,
    ])->values()->all();
    $propsSolicitud = [
        'solicitud' => [
            'folio' => $detalle->folio,
            'enviada' => $detalle->estado === 'enviado',
            'estado_admin' => $detalle->estado_admin ?? $detalle->estado,
            'tipo_tramite' => $detalle->tipo_tramite,
            'tramite_texto' => $tramiteTexto,
            'organismo_texto' => $detalle->certificacion ?? '—',
            'area' => $detalle->area_certificacion ?? '—',
            'certificado_historico' => $detalle->certificado_historico,
            'tipo_personal' => $detalle->tipo_personal ?? '—',
            'fecha_envio' => $fecha($detalle->fecha_envio),
            'compromiso' => $detalle->compromiso_aceptado ? 'Aceptado '.$fecha($detalle->compromiso_aceptado_en) : 'Pendiente',
        ],
        'edicion' => $edicionCertificacion ? [
            'directo' => [
                'url' => route('coordinacion.solicitudes.certificacion.actualizar', $solicitudId),
                'token' => $edicionCertificacion['token'],
                'organismo' => ['actual' => $edicionCertificacion['organismo_actual'], 'opciones' => $opciones($edicionCertificacion['organismos'], 'siglas', 'activo')],
                'area' => ['actual' => $edicionCertificacion['area_actual'], 'opciones' => $opciones($edicionCertificacion['areas'], 'descripcion')],
                'tipo_personal' => ['actual' => $edicionCertificacion['tipo_actual'], 'opciones' => $opciones($edicionCertificacion['tipos'], 'descripcion')],
            ],
            'modalidad' => [
                'url' => route('coordinacion.solicitudes.modalidad.corregir', $solicitudId),
                'token' => app(\App\Services\Coordinacion\CorreccionModalidad::class)->tokenModalidad($solicitudId),
                'destino' => $detalle->tipo_tramite === 'refrendo' ? 'inicial' : 'refrendo',
                'incisos' => array_keys((array) config('anfeca_8088.documentos_articulo')),
            ],
            'antecedente' => $detalle->tipo_tramite === 'refrendo' ? [
                'url' => route('coordinacion.solicitudes.antecedente.corregir', $solicitudId),
                'numero_anterior' => (string) $detalle->certificado_historico,
            ] : null,
        ] : null,
        'resultado' => session('admin005_resultado'),
    ];

    $soloLic = \App\Services\Formacion\RequisitosFormacion::soloLicenciatura($detalle);
    $cedulasEditables = $edicionFormacion['cedulas'] ?? [];
    $filasOrigen = [['etiqueta' => 'Nivel de origen', 'valor' => $detalle->nivel_origen ?? '—']];
    if (filled($detalle->titulo_origen_especifico ?? null)) {
        $filasOrigen[] = ['etiqueta' => 'Título de origen', 'valor' => \App\Services\Catalogos\TituloOrigen::presentar($detalle),
            'nota' => ($detalle->origen_titulo_origen ?? null) === 'catalogo' ? 'catálogo de licenciaturas' : 'captura manual'];
        $filasOrigen[] = ['etiqueta' => 'Área del título de origen', 'valor' => $detalle->titulo_origen ?? '—'];
    } else {
        $filasOrigen[] = ['etiqueta' => 'Título de origen', 'valor' => $titulo($detalle->titulo_origen, $detalle->titulo_origen_otro)];
    }
    $filasOrigen[] = ['etiqueta' => 'Cédula profesional de origen', 'valor' => $formacionCedulas?->cedula_origen_numero ?? 'Sin registrar',
        'campo' => array_key_exists('cedula_origen_numero', $cedulasEditables) ? 'cedula_origen_numero' : null];
    $filasUltimo = [];
    if ($soloLic) {
        $filasUltimo[] = ['etiqueta' => 'Último grado', 'valor' => 'Licenciatura', 'nota' => 'formación de origen; sin estudios de posgrado declarados'];
    } else {
        $filasUltimo[] = ['etiqueta' => 'Último grado', 'valor' => $detalle->nivel_ultimo_grado ?? '—'];
        if (filled($detalle->titulo_ultimo_grado_especifico ?? null)) {
            $filasUltimo[] = ['etiqueta' => 'Título del último grado', 'valor' => \App\Services\Catalogos\TituloUltimoGrado::presentar($detalle),
                'nota' => ($detalle->origen_titulo_ultimo_grado ?? null) === 'catalogo' ? 'catálogo de posgrados' : 'captura manual'];
            $filasUltimo[] = ['etiqueta' => 'Área del último grado', 'valor' => $detalle->titulo_ultimo_grado ?? '—'];
        } else {
            $filasUltimo[] = ['etiqueta' => 'Título del último grado', 'valor' => $titulo($detalle->titulo_ultimo_grado, $detalle->titulo_ultimo_grado_otro)];
        }
        $filasUltimo[] = ['etiqueta' => 'Cédula profesional del último grado', 'valor' => $formacionCedulas?->cedula_ultimo_grado_numero ?? 'Sin registrar',
            'campo' => array_key_exists('cedula_ultimo_grado_numero', $cedulasEditables) ? 'cedula_ultimo_grado_numero' : null];
    }
    $propsFormacion = [
        'solicitudId' => (int) $solicitudId,
        'estudios' => [
            ['clave' => 'origen', 'titulo' => 'Estudios de origen', 'filas' => $filasOrigen],
            ['clave' => 'ultimo', 'titulo' => 'Último grado', 'filas' => $filasUltimo],
        ],
        'autorizada' => $detalle->formacion_completada_at ? $fecha($detalle->formacion_completada_at) : 'No',
        'institucion' => $institucionExpediente,
        'afiliacion' => (string) ($institucionExpediente->numero_afiliacion ?? ''),
        'urlInstitucion' => route('coordinacion.api.institucion'),
        'documentos' => collect($principales)->filter(fn ($doc) => in_array($doc['campo'], [
            ...\App\Services\Formacion\RequisitosFormacion::DOCUMENTOS_ORIGEN,
            ...\App\Services\Formacion\RequisitosFormacion::DOCUMENTOS_ULTIMO,
        ], true))->mapWithKeys(function ($doc) use ($detalle, $solicitudEnviada) {
            $url = null;
            if ($doc['estado'] === 'cargado') {
                $url = route('coordinacion.solicitudes.documento', [$detalle->folio, $doc['campo']]);
                if ($doc['revision']['version']['token'] ?? null) {
                    $url .= '?v='.$doc['revision']['version']['token'];
                }
            }
            return [$doc['campo'] => [
                'campo' => $doc['campo'], 'etiqueta' => $doc['etiqueta'], 'url' => $url,
                'descarga' => null,   // H-03: sin descarga desde el visor
            ]];
        })->all(),
        'edicion' => $edicionFormacion ? [
            'url' => route('coordinacion.solicitudes.formacion.actualizar', $solicitudId),
            'token' => $edicionFormacion['token'],
            'cedulas' => $cedulasEditables,
            'estudios' => ($edicionFormacion['correccion_estudio'] ?? null) && (!empty($edicionFormacion['correccion_estudio']['origen_actual']) || !empty($edicionFormacion['correccion_estudio']['ultimo_actual'])) ? $edicionFormacion['correccion_estudio'] : null,
        ] : null,
        'resultado' => session('admin006_resultado'),
    ];
@endphp



@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/coordinacion-exp11.css') }}?v=7">
@endpush

@section('contenido')
    <div class="coord-titulo-seccion coord-titulo-compacto">
        <div>
            <h1>Solicitud {{ $detalle->folio }}</h1>
            
        </div>
        <div>
            @if ($solicitudEnviada && app(\App\Services\Coordinacion\AlcanceZona::class)->esNacional(auth()->user()))
                {{-- Acuse actualizado e historial: exclusivos del superusuario (el solicitante conserva su acuse original). --}}
                @include('coordinacion.partials.historial-acuse')
            @endif
            <a href="{{ route('coordinacion.solicitudes') }}" class="coord-boton secundario">← Volver a Solicitudes</a>
        </div>
    </div>

    <div class="coord-fichas exp112-fichas exp113-fichas">
        {{-- Ficha izquierda (50 %): datos del solicitante — componente Vue con corrección administrativa. --}}
        <div data-vue="ExpedienteFichaSolicitante" data-props="{{ json_encode($propsSolicitante, JSON_UNESCAPED_UNICODE) }}"></div>

        {{-- Ficha derecha (50 %): datos de la solicitud — componente Vue con edición directa en los campos. --}}
        <div data-vue="ExpedienteFichaSolicitud" data-props="{{ json_encode($propsSolicitud, JSON_UNESCAPED_UNICODE) }}"></div>
    </div>


    {{-- Formación académica — componente Vue con edición directa de cédulas, adscripción y corrección de estudio. --}}
    <div data-vue="ExpedienteFichaFormacion" data-props="{{ json_encode($propsFormacion, JSON_UNESCAPED_UNICODE) }}"></div>

    <section class="coord-panel coord-panel-documentos" aria-labelledby="titulo-documentos">
        <div class="coord-documentos-encabezado">
            <h2 id="titulo-documentos" class="admin001-encabezado">
                <span>Documentos</span>
                @if ($revision && !($revision['evaluada'] ?? true))
                    
                    <button type="button"
                            class="admin001-edicion"
                            data-seccion="documentos"
                            data-admin002
                            aria-pressed="false"
                            title="Editar documentos probatorios"
                            aria-label="Editar documentos probatorios"
                            disabled>
                        <svg xmlns="http://www.w3.org/2000/svg"
                         width="15" height="15"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="M12 20h9"/>
                        <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                        <path d="m14 6 4 4"/>
                    </svg>
                    </button>
                @endif
            </h2>
            @if ($revision)
                <p class="coord-documentos-leyenda">Revisión de documentos académicos y probatorios del expediente.</p>
            @else
                {{-- Una sola leyenda para toda la sección: el estado mostrado es de CARGA, no de revisión. --}}
                
            @endif
        </div>

        @if ($revision && $revision['evaluada'])
            <p class="coord-documentos-leyenda">
                La solicitud cuenta con evaluación. La revisión documental permanece en consulta.
            </p>
        @endif

        @if ($solicitudEnviada && !$cargaDocumental['completa'])
            <p class="coord-documentos-leyenda" data-carga-incompleta>
                Existen requisitos documentales pendientes o no disponibles.
            </p>
        @endif

        <div id="admin002-panel-sustitucion"></div>

        @foreach ($grupos as $grupo)
            <div class="coord-documentos-grupo">
                @foreach ($grupo as $columna)
                    <div class="coord-documentos-columna">
                        @foreach ($columna as $doc)
                            @include('coordinacion.partials.documento', ['doc' => $doc, 'folio' => $detalle->folio, 'solicitudEnviada' => $solicitudEnviada ?? false, 'solicitudEditable' => $solicitudEditable ?? false,
                                'edicionAdministrativa' => $revision && !($revision['evaluada'] ?? true),
                                'solicitudId' => $solicitudId])
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endforeach

        @php
            $ligasExp117 = collect($principales)->concat($adicionales)->filter(fn ($d) => $d['liga_aplica'] ?? false)->map(fn ($d) => [
                'etiqueta' => $d['etiqueta'],
                'estado' => empty($d['liga_evidencias']) ? 'pendiente' : (($solicitudEnviada ?? false) ? 'disponible' : 'registrada'),
                'url' => ($solicitudEnviada ?? false) ? ($d['liga_evidencias'] ?? null) : null,
            ])->values()->all();
        @endphp
        <div data-vue="ExpedienteLigasEvidencias" data-props="{{ json_encode(['ligas' => $ligasExp117], JSON_UNESCAPED_UNICODE) }}"></div>

        <h3 class="coord-documentos-subtitulo">Documentos del artículo 13/14</h3>
        @if ($adicionales !== [])
            {{-- Distribución horizontal adaptable a la cantidad real (máximo 3 por fila). --}}
            <div class="coord-documentos-adicionales" style="--columnas: {{ min(count($adicionales), 3) }}">
                @foreach ($adicionales as $doc)
                    @include('coordinacion.partials.documento', ['doc' => $doc, 'folio' => $detalle->folio, 'solicitudEnviada' => $solicitudEnviada ?? false, 'solicitudEditable' => $solicitudEditable ?? false,
                                'edicionAdministrativa' => $revision && !($revision['evaluada'] ?? true),
                                'solicitudId' => $solicitudId])
                @endforeach
            </div>
        @endif
        @if ($noAplican !== [])
            <p class="coord-documentos-no-aplican">
                <span class="coord-insignia no-aplica">No aplica</span>
                {{ implode(' · ', $noAplican) }}.
            </p>
        @endif
    </section>

    @include('coordinacion.partials.recepcion-fisica')

    {{-- Visor documental modal (siempre) y panel de revisión (solo con la revisión documental activa). --}}
    <div id="vue-expediente-documentos" data-folio="{{ $detalle->folio }}"
         data-url-base="{{ url('/coordinacion/solicitudes/'.$detalle->folio.'/documentos') }}"
         data-revision-activa="{{ $revision ? '1' : '0' }}"></div>
@endsection
