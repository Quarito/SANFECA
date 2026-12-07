{{--
    Tarjeta compacta de documento: icono, nombre, estado de CARGA, resultado de REVISIÓN (fase 6.3.1,
    solo con la revisión activa) y acciones «Ver» / «Revisar». El formulario de revisión NO vive aquí:
    se abre en un diálogo modal.
--}}
@php
    $etiquetasEstado = [
        'cargado' => 'Cargado',
        'no-cargado' => 'Pendiente de carga',
        'no-localizado' => 'No disponible',
    ];
    $rev = $doc['revision'] ?? null;
    $etiquetasRevision = [
        'por_revisar' => 'Por revisar', 'validado' => 'Validado', 'con_observaciones' => 'Con observaciones',
        'no_valido' => 'Rechazado', 'no_aplica' => 'No aplica',
    ];
    $urlVer = route('coordinacion.solicitudes.documento', [$folio, $doc['campo']])
        .($rev && ($rev['version']['token'] ?? null) ? '?v='.$rev['version']['token'] : '');
@endphp
<article class="coord-documento {{ $doc['estado'] }}{{ $rev ? ' con-revision' : '' }}" data-documento="{{ $doc['campo'] }}">
    <span class="coord-documento-icono" aria-hidden="true">📄</span>
    <div class="coord-documento-texto">
        <div class="coord-documento-nombre">{{ $doc['etiqueta'] }}</div>
        <div class="coord-documento-insignias">
            <span class="coord-insignia {{ $doc['estado'] }}" title="Estado de carga">{{ $etiquetasEstado[$doc['estado']] }}</span>
            @if ($rev)
                <span class="coord-insignia rev rev-{{ $rev['estado'] }}" title="Resultado de revisión" data-resultado="{{ $rev['estado'] }}">{{ $etiquetasRevision[$rev['estado']] }}</span>
            @endif
        </div>
        @if ($doc['liga_aplica'] ?? false)
            <div style="font-size:12px; margin-top:5px; overflow-wrap:anywhere">
                <strong>Liga de evidencias:</strong>
                @if (empty($doc['liga_evidencias']))
                    <span>Pendiente o no disponible</span>
                @elseif ($solicitudEnviada ?? false)
                    <a href="{{ $doc['liga_evidencias'] }}"
                       target="_blank"
                       rel="noopener noreferrer">
                        Consultar evidencias
                    </a>
                @else
                    <span>Registrada</span>
                @endif
            </div>
        @endif
    </div>
    <div class="coord-documento-acciones">
        @if ($doc['estado'] === 'cargado' && ($solicitudEnviada ?? false))
            {{-- El visor modal intercepta el clic; el href se conserva como alternativa sin JavaScript. --}}
            <a href="{{ $urlVer }}" class="coord-boton secundario pequeno" target="_blank" rel="noopener"
               data-ver="{{ $doc['campo'] }}" data-etiqueta="{{ $doc['etiqueta'] }}"
               data-descarga="{{ $urlVer }}{{ str_contains($urlVer, '?') ? '&' : '?' }}descargar=1"
               aria-label="Ver {{ $doc['etiqueta'] }}">Ver</a>
        @else
            <span class="coord-boton secundario pequeno" aria-disabled="true"
                  title="{{ ($solicitudEnviada ?? false) ? ($doc['estado'] === 'no-localizado' ? 'El archivo registrado no puede recuperarse' : 'Sin archivo cargado') : 'Los documentos de solicitudes no enviadas no pueden consultarse' }}">Ver</span>
        @endif
        @if ($rev)
            @if ($rev['aplica'] && ($rev['editable'] ?? false) && ($solicitudEnviada ?? false))
                <button type="button" class="coord-boton pequeno" data-revisar="{{ $doc['campo'] }}" data-etiqueta="{{ $doc['etiqueta'] }}"
                        aria-label="Revisar {{ $doc['etiqueta'] }}">Revisar</button>
            @else
                <span class="coord-boton pequeno" aria-disabled="true"
                      title="Revisión disponible únicamente antes de la evaluación">Revisar</span>
            @endif
        @endif


        @if (
            ($solicitudEnviada ?? false)
            && $doc['estado'] === 'cargado'
            && filled($doc['token_academico'] ?? null)
            && \App\Services\Coordinacion\SustitucionAcademica::admite($doc['campo'])
        )
            {{-- Sustitución académica: componente Vue (SustitucionAcademica). --}}
            <div data-vue="SustitucionAcademica" data-props="{{ json_encode([
                'url' => route('coordinacion.solicitudes.documentos.sustituir', ['solicitud' => $solicitudId, 'campo' => $doc['campo']]),
                'token' => $doc['token_academico'],
                'etiqueta' => $doc['etiqueta'],
            ], JSON_UNESCAPED_UNICODE) }}"></div>
        @endif

        @if (($edicionAdministrativa ?? false)
            && ($solicitudEnviada ?? false)
            && $doc['estado'] === 'cargado'
            && ($rev['aplica'] ?? false)
            && ($rev['editable'] ?? false)
            && in_array($doc['campo'], \App\Services\Anfeca\DocumentosPdm::PROBATORIOS, true))

            <button type="button"
                    class="coord-boton secundario pequeno admin002-sustituir"
                    data-sustituir="{{ $doc['campo'] }}"
                    data-etiqueta="{{ $doc['etiqueta'] }}"
                    data-url-revision="{{ url('/coordinacion/solicitudes/'.$solicitudId.'/documentos/'.$doc['campo'].'/revisiones') }}"
                    data-url-sustitucion="{{ route('coordinacion.solicitudes.documentos.sustituir', ['solicitud' => $solicitudId, 'campo' => $doc['campo']]) }}"
                    aria-label="Sustituir {{ $doc['etiqueta'] }}">
                Sustituir
            </button>
        @endif

    </div>
</article>
