@extends('coordinacion.layout')

@section('titulo', 'Solicitud '.$detalle->folio)

@php
    $nombre = trim(collect([$detalle->nombres, $detalle->apellido_paterno, $detalle->apellido_materno])->filter()->implode(' '));
    $fecha = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone('America/Mexico_City')->format('d/m/Y H:i') : '—';
    $titulo = fn ($t, $otro) => $t === 'Otro' && filled($otro) ? $otro : ($t ?: '—');
    // Cuadrícula principal: grupos de 6 → 3 columnas con 2 documentos cada una (columna por columna).
    $grupos = collect($principales)->chunk(6)->map(fn ($g) => $g->values()->chunk(2));
@endphp


@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/coordinacion-exp11.css') }}?v=6">
@endpush

@section('contenido')
    <div class="coord-titulo-seccion coord-titulo-compacto">
        <div>
            <h1>Solicitud {{ $detalle->folio }}</h1>
            
        </div>
        <div>
            @if ($solicitudEnviada)
                <a href="{{ route('coordinacion.solicitudes.acuse', $solicitudId) }}" class="coord-boton secundario" data-acuse>Acuse de recepción</a>

                @if (app(\App\Services\Coordinacion\AlcanceZona::class)->esNacional(auth()->user()))
                    @include('coordinacion.partials.historial-acuse')
                @endif
            @endif
            <a href="{{ route('coordinacion.solicitudes') }}" class="coord-boton secundario">← Volver a Solicitudes</a>
        </div>
    </div>

    <div class="coord-fichas exp112-fichas exp113-fichas">
        {{-- Ficha izquierda (50 %): datos del solicitante --}}
        <section class="coord-panel coord-ficha coord-ficha-solicitante" aria-labelledby="ficha-solicitante">
            <h2 id="ficha-solicitante" class="admin001-encabezado">
                <span>Ficha del solicitante</span>
                @if ($revision && !($revision['evaluada'] ?? true))
                    
                    <button type="button"
                            class="admin001-edicion"
                            data-seccion="datos_personales"
                            title="Editar datos personales"
                            aria-label="Habilitar edición: Ficha del solicitante"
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

            
            <dl class="coord-datos">
                <div data-admin007-lectura class="exp113-col-6"><dt>Nombre completo</dt><dd>{{ $nombre !== '' ? $nombre : '—' }}</dd></div>
                <div data-admin007-lectura class="exp113-col-3 exp113-curp"><dt>CURP</dt><dd>{{ $detalle->curp ?? '—' }}</dd></div>
                <div data-admin007-lectura class="exp113-col-3"><dt>Correo electrónico</dt><dd>{{ $detalle->correo_electronico ?? '—' }}</dd></div>
                @if (filled($contacto?->telefono_particular))
                    <div data-admin007-lectura class="exp113-col-3"><dt>Teléfono de casa</dt><dd>{{ $contacto->telefono_particular }}</dd></div>
                @endif
                @if (filled($contacto?->telefono_celular))
                    <div data-admin007-lectura class="exp113-col-3"><dt>Teléfono celular</dt><dd>{{ $contacto->telefono_celular }}</dd></div>
                @endif
                @if (filled($contacto?->calle) || filled($contacto?->entidad_federativa))
                    <div data-admin007-lectura class="exp113-col-3"><dt>Domicilio</dt><dd>{{ collect([
                        filled($contacto->calle) ? $contacto->calle.(filled($contacto->numero_exterior) ? ' '.$contacto->numero_exterior : '').(filled($contacto->numero_interior) ? ' int. '.$contacto->numero_interior : '') : null,
                        $contacto->entidad_federativa,
                    ])->filter()->implode(', ') }}</dd></div>
                @endif
                <div class="exp113-col-6"><dt>Institución</dt><dd>{{ $detalle->institucion ?? '—' }}</dd></div>
                <div class="exp113-col-3"><dt>Escuela o Facultad</dt><dd>{{ $detalle->facultad ?? '—' }}</dd></div>
                @if (filled($detalle->campus))
                    <div class="exp113-col-3"><dt>Campus</dt><dd>{{ $detalle->campus }}</dd></div>
                @endif
                <div class="exp113-col-3"><dt>Zona ANFECA</dt><dd data-zona-origen="{{ $zona->origen }}">
                    @if ($zona->clasificada())
                        {{ $zona->etiqueta }}
                        @if ($zona->origen === \App\Services\Zonas\ResolucionZona::DATO_INSTITUCIONAL)
                            <small class="coord-nota-dato" title="Zona tomada del dato institucional cargado (zona_anfeca); falta la relación normalizada zona_id">· dato institucional</small>
                        @endif
                    @else
                        <span class="coord-insignia sin-zona">Sin clasificar</span>
                    @endif
                    @foreach ($zona->advertencias as $advertencia)
                        @unless ($advertencia === 'sin institución identificada')
                            <small class="coord-advertencia-zona" role="note">⚠ {{ $advertencia }}</small>
                        @endunless
                    @endforeach
                </dd></div>
            </dl>


            @if ($revision && !($revision['evaluada'] ?? true))
                @include('coordinacion.partials.edicion-personal')
            @endif
        </section>

        {{-- Ficha derecha (50 %): datos de la solicitud --}}
        <section class="coord-panel coord-ficha coord-ficha-solicitud" aria-labelledby="ficha-solicitud">
            <h2 id="ficha-solicitud" class="admin001-encabezado">
                <span>Datos de solicitud</span>
                @if ($revision && !($revision['evaluada'] ?? true))
                    
                    <button type="button"
                            class="admin001-edicion"
                            data-seccion="certificacion"
                            title="Editar datos de solicitud"
                            aria-label="Habilitar edición: Datos de solicitud"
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
            <dl class="coord-datos">
                <div class="exp113-col-1"><dt>Folio</dt><dd>{{ $detalle->folio }}</dd></div>
                <div class="exp113-col-2"><dt>Estado</dt><dd>
                    <span class="coord-insignia {{ $detalle->estado === 'enviado' ? 'enviado' : 'borrador' }}">
                        {{ $detalle->estado === 'enviado' ? 'Enviada' : 'Iniciada (borrador)' }}
                    </span></dd></div>
                <div class="exp113-col-3"><dt>Tipo de trámite</dt><dd>@if ($detalle->tipo_tramite === 'refrendo')
                        @if ($refrendo?->aplica_articulo_14)
                            Refrendo por artículo
                            @if (filled($refrendo->inciso_articulo_14))
                                (inciso {{ $refrendo->inciso_articulo_14 }})
                            @endif
                        @else
                            Refrendo
                        @endif
                    @else
                        Primera vez
                    @endif
                    @include('coordinacion.partials.cambio-modalidad')
                </dd></div>
                <div class="exp113-col-6"><dt>Organismo de certificación</dt><dd>{{ $detalle->certificacion ?? '—' }}</dd></div>
                <div class="exp113-col-3"><dt>Área de conocimiento</dt><dd>{{ $detalle->area_certificacion ?? '—' }}</dd></div>
                <div class="exp113-col-3">
                    <dt>Núm. de certificado histórico</dt>
                    <dd>
                        @if ($detalle->tipo_tramite === 'refrendo')
                            {{ $detalle->certificado_historico ?? '—' }}
                            @include('coordinacion.partials.correccion-antecedente')

                        @else
                            No aplica
                        @endif
                    </dd>
                </div>
                <div class="exp113-col-6"><dt>Tipo de personal</dt><dd>{{ $detalle->tipo_personal ?? '—' }}</dd></div>
                
                <div class="exp113-col-2"><dt>Fecha de envío</dt><dd>{{ $fecha($detalle->fecha_envio) }}</dd></div>
                <div class="exp113-col-4"><dt>Compromiso de entrega</dt><dd>{{ $detalle->compromiso_aceptado ? 'Aceptado '.$fecha($detalle->compromiso_aceptado_en) : 'Pendiente' }}</dd></div>
                
            </dl>
            @if ($edicionCertificacion)
                @include('coordinacion.partials.edicion-certificacion')
            @endif
        </section>
    </div>


    <section class="coord-panel exp11-formacion"
             aria-labelledby="exp11-titulo">
        <h2 id="exp11-titulo" class="admin001-encabezado">
                <span>Formación académica</span>
                @if ($revision && !($revision['evaluada'] ?? true))
                    
                    <button type="button"
                            class="admin001-edicion"
                            data-seccion="formacion_academica"
                            title="Editar formación académica"
                            aria-label="Habilitar edición: Formación académica"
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

        <div class="exp11-estudios">
            <section class="exp11-estudio">
                <h3>Estudios de origen</h3>
                <dl class="exp11-datos">
                    <div><dt>Nivel de origen</dt><dd>{{ $detalle->nivel_origen ?? '—' }}</dd></div>
                @if(filled($detalle->titulo_origen_especifico ?? null))
                    <div><dt>Título de origen</dt><dd>{{ \App\Services\Catalogos\TituloOrigen::presentar($detalle) }}
                        <small>({{ ($detalle->origen_titulo_origen ?? null) === 'catalogo' ? 'catálogo de licenciaturas' : 'captura manual' }})</small></dd></div>
                    <div><dt>Área del título de origen</dt><dd>{{ $detalle->titulo_origen ?? '—' }}</dd></div>
                @else
                    <div><dt>Título de origen</dt><dd>{{ $titulo($detalle->titulo_origen, $detalle->titulo_origen_otro) }}</dd></div>
                @endif
                    <div>
                        <dt>Cédula profesional de origen</dt>
                        <dd>{{ $formacionCedulas?->cedula_origen_numero ?? 'Sin registrar' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="exp11-estudio">
                <h3>Último grado</h3>
                <dl class="exp11-datos">
                    @if(\App\Services\Formacion\RequisitosFormacion::soloLicenciatura($detalle))
                    <div><dt>Último grado</dt><dd>Licenciatura <small>(formación de origen; sin estudios de posgrado declarados)</small></dd></div>
                @else
                <div><dt>Último grado</dt><dd>{{ $detalle->nivel_ultimo_grado ?? '—' }}</dd></div>
                @if(filled($detalle->titulo_ultimo_grado_especifico ?? null))
                    <div><dt>Título del último grado</dt><dd>{{ \App\Services\Catalogos\TituloUltimoGrado::presentar($detalle) }}
                        <small>({{ ($detalle->origen_titulo_ultimo_grado ?? null) === 'catalogo' ? 'catálogo de posgrados' : 'captura manual' }})</small></dd></div>
                    <div><dt>Área del último grado</dt><dd>{{ $detalle->titulo_ultimo_grado ?? '—' }}</dd></div>
                @else
                    <div><dt>Título del último grado</dt><dd>{{ $titulo($detalle->titulo_ultimo_grado, $detalle->titulo_ultimo_grado_otro) }}</dd></div>
                @endif
                @endif
                    @unless(\App\Services\Formacion\RequisitosFormacion::soloLicenciatura($detalle))
                    <div>
                        <dt>Cédula profesional del último grado</dt>
                        <dd>{{ $formacionCedulas?->cedula_ultimo_grado_numero ?? 'Sin registrar' }}</dd>
                    </div>
                    @endunless
                </dl>
            </section>
        </div>

        <dl class="exp11-datos exp11-autorizacion">
            <div><dt>Autorizada por el solicitante</dt><dd>{{ $detalle->formacion_completada_at ? $fecha($detalle->formacion_completada_at) : 'No' }}</dd></div>
        </dl>
        @if ($edicionFormacion)
            @include('coordinacion.partials.edicion-formacion')
        @endif
    </section>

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
                <p class="coord-documentos-leyenda">Revisión de documentos probatorios. Los documentos académicos permanecen en consulta.</p>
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
                            @include('coordinacion.partials.documento', ['doc' => $doc, 'folio' => $detalle->folio, 'solicitudEnviada' => $solicitudEnviada ?? false,
                                'edicionAdministrativa' => $revision && !($revision['evaluada'] ?? true),
                                'solicitudId' => $solicitudId])
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endforeach

        <h3 class="coord-documentos-subtitulo">Documentos del artículo 13/14</h3>
        @if ($adicionales !== [])
            {{-- Distribución horizontal adaptable a la cantidad real (máximo 3 por fila). --}}
            <div class="coord-documentos-adicionales" style="--columnas: {{ min(count($adicionales), 3) }}">
                @foreach ($adicionales as $doc)
                    @include('coordinacion.partials.documento', ['doc' => $doc, 'folio' => $detalle->folio, 'solicitudEnviada' => $solicitudEnviada ?? false,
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

    {{-- Visor documental modal (siempre) y panel de revisión (solo con la revisión documental activa). --}}
    <div id="vue-expediente-documentos" data-folio="{{ $detalle->folio }}"
         data-url-base="{{ url('/coordinacion/solicitudes/'.$detalle->folio.'/documentos') }}"
         data-revision-activa="{{ $revision ? '1' : '0' }}"></div>
@endsection
