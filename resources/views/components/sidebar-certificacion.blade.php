@php
    $esPreview = request()->is('preview/*');
    $cuenta = !$esPreview ? auth()->user() : null;
    $tieneDatos = $cuenta?->persona()->exists() ?? false;
    $tramitesMenu = app(\App\Services\Anfeca\Tramites::class);
    $solicitudMenu = $cuenta ? app(\App\Services\Anfeca\SolicitudActiva::class)->paraConsulta($cuenta) : null;
    $tramiteEnviado = $solicitudMenu?->estado === 'enviado';
    $esRefrendo = $solicitudMenu?->tipo_tramite === 'refrendo';
    $eventosMenu = $solicitudMenu ? $tramitesMenu->eventos($solicitudMenu->id) : [];
    $completadas = [
        'mis-datos.edit' => $cuenta?->datosAutorizados() ?? false,
        'registro.certificacion' => $solicitudMenu !== null,
        'registro.refrendo' => in_array('RF', $eventosMenu, true),
        'registro.formacion' => in_array('FA', $eventosMenu, true),
        'registro.documentos' => in_array('DP', $eventosMenu, true),
        'registro.compromiso' => in_array('CA', $eventosMenu, true),
        'registro.completado' => $tramiteEnviado,
    ];

    $etapas = [
        [
            'nombre' => 'Datos personales',
            'descripcion' => 'Información del solicitante',
            'ruta' => $tieneDatos ? 'mis-datos.edit' : 'registro.datos',
            'preview' => 'preview.datos',
        ],
        [
            'nombre' => 'Certificación',
            'descripcion' => 'Selección de certificación',
            'ruta' => 'registro.certificacion',
            'preview' => 'preview.certificacion',
        ],
    ];


    if ($esRefrendo || request()->routeIs('preview.refrendo')) {
        $etapas[] = [
            'nombre' => 'Datos de refrendo',
            'descripcion' => 'Información del refrendo',
            'ruta' => 'registro.refrendo',
            'preview' => 'preview.refrendo',
        ];
    }

    $etapas = array_merge($etapas, [
        [
            'nombre' => 'Formación académica',
            'descripcion' => 'Estudios del solicitante',
            'ruta' => 'registro.formacion',
            'preview' => 'preview.formacion',
        ],
        [
            'nombre' => 'Documentos probatorios',
            'descripcion' => 'Carga de documentos',
            'ruta' => 'registro.documentos',
            'preview' => 'preview.documentos',
        ],
        [
            'nombre' => 'Aceptación y compromiso',
            'descripcion' => 'Compromiso de entrega de documentación',
            'ruta' => 'registro.compromiso',
            'preview' => 'preview.compromiso',
        ],
        [
            'nombre' => 'Finalización',
            'descripcion' => 'Registro completado',
            'ruta' => 'registro.completado',
            'preview' => 'preview.completado',
        ],
    ]);

    $rutaActual = request()->route()?->getName();

    $indiceActual = collect($etapas)->search(
        fn ($etapa) => $rutaActual === (
            $esPreview ? $etapa['preview'] : $etapa['ruta']
        )
    );
@endphp

<aside class="cert-sidebar">

    <div class="cert-sidebar-title">
        Proceso de certificación
    </div>
@if($esPreview)
    <div class="cert-preview-aviso">
        <div class="cert-preview-titulo">
            <span>◉</span>
            Vista de demostración
        </div>

        <p>
            Entorno de prueba para revisión
            de pantallas y funcionalidades.
        </p>
    </div>
@endif
    <nav aria-label="Etapas de certificación">

        @foreach ($etapas as $indice => $etapa)

            @php
                $nombreRuta = $esPreview
                    ? $etapa['preview']
                    : $etapa['ruta'];

                $existe = Route::has($nombreRuta);

                $activa = $existe
                    && request()->routeIs($nombreRuta);

                $completada = $esPreview
                    ? ($indiceActual !== false && $indice < $indiceActual)
                    : ($tramiteEnviado || ($completadas[$nombreRuta] ?? false));
            @endphp

            @if ($tramiteEnviado && !$esPreview && $nombreRuta === 'registro.refrendo')
                <div class="cert-sidebar-item completed {{ $activa ? 'active' : '' }}" @if($activa) aria-current="step" @endif>
                    <span class="cert-step-number">✓</span>
                    <span class="cert-step-text">
                        <strong>{{ $etapa['nombre'] }}</strong>
                        <small>Etapa concluida</small>
                    </span>
                </div>
            @elseif ($existe)

                <a
                    href="{{ route($nombreRuta) }}"
                    class="cert-sidebar-item {{ $activa ? 'active' : '' }} {{ $completada ? 'completed' : '' }}"
                    @if ($activa)
                        aria-current="step"
                    @endif
                >
                    <span class="cert-step-number">
                        {{ $completada ? '✓' : $indice + 1 }}
                    </span>

                    <span class="cert-step-text">
                        <strong>{{ $etapa['nombre'] }}</strong>
                        <small>{{ $etapa['descripcion'] }}</small>
                    </span>
                </a>

            @else

                <div class="cert-sidebar-item unavailable">

                    <span class="cert-step-number">
                        {{ $indice + 1 }}
                    </span>

                    <span class="cert-step-text">
                        <strong>{{ $etapa['nombre'] }}</strong>
                        <small>No disponible</small>
                    </span>

                </div>

            @endif

        @endforeach

    </nav>

</aside>
