@extends('coordinacion.layout')

@section('titulo', 'Certificados y refrendos')

@push('estilos')
    <link rel="stylesheet"
          href="{{ asset('css/certificados.css') }}?v=1">
@endpush

@section('contenido')
    @include('coordinacion.partials.resumen-certificaciones')

<div class="coord-certificados">

    @if(session('correccion_exitosa'))
        <div class="coord-panel" role="status"
             style="border-left:4px solid #27804c;color:#245c38">
            {{ session('correccion_exitosa') }}
        </div>
    @endif

    @if(session('solicitudes_revision'))
        <div class="coord-panel" role="alert">
            <strong>Solicitudes relacionadas para revisión:</strong>
            {{ implode(', ', session('solicitudes_revision')) }}
            <p>No se cancelaron ni modificaron automáticamente.</p>
        </div>
    @endif

    @if($errors->any())
        <div class="coord-panel cert-error" role="alert">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif


    <div class="coord-titulo-seccion">
        <h1>Certificados y refrendos</h1>
        <p>Consulta de certificaciones y refrendos.</p>
    </div>

    <section class="coord-panel cert-busqueda">
        <form method="GET"
              action="{{ route('coordinacion.certificados') }}">

            <div class="cert-campo">
                <label for="folio">Folio del certificado</label>
                <input id="folio"
                       name="folio"
                       type="text"
                       inputmode="numeric"
                       pattern="[0-9]{1,7}"
                       maxlength="7"
                       value="{{ $folio }}"
                       placeholder="Ej. 392"
                       required>
            </div>

            <button class="cert-boton" type="submit">
                Consultar
            </button>

            @if ($folio !== '')
                <a href="{{ route('coordinacion.certificados') }}">
                    Limpiar
                </a>
            @endif
        </form>

        @error('folio')
            <p class="cert-error">{{ $message }}</p>
        @enderror
    </section>

    @if ($folio === '')
        <section class="coord-panel cert-nota">
            Capture el folio para consultar los antecedentes.
        </section>
    @else

        @if ($eventos->isEmpty() && $certificados->isEmpty())
            <section class="coord-panel cert-nota">
                No se encontraron registros para el folio indicado.
            </section>
        @endif

        @if ($eventos->isNotEmpty() && $certificados->isNotEmpty())
            @php
                $titular = $eventos->first(
                    fn ($e) => filled($e->hice_nombre)
                );
            @endphp

            <section class="coord-panel">
                <h2>Datos del certificado</h2>

                <div class="cert-datos">
                    <div>
                        <span>Folio</span>

                        <strong>{{ $folioOperativo }}</strong>
                    </div>

                    <div>
                        <span>Nombre del titular</span>
                        <strong>{{ trim(implode(' ', [
                            $titular?->hice_nombre,
                            $titular?->hice_apaterno,
                            $titular?->hice_amaterno,
                        ])) ?: 'Sin información' }}</strong>
                    </div>

                    <div>
                        <span>Área de certificación</span>
                        <strong>{{ $antecedente?->area_certificacion ?? 'Sin información' }}</strong>
                    </div>
                </div>
            </section>

            @if(config('anfeca_8088.mostrar_historico_certificados', false))
            <div class="cert-indicadores">
                <div class="coord-panel">
                    <span>Certificación inicial</span>
                    <strong>{{ $antecedente?->primera_vez ?? '—' }}</strong>
                </div>

                <div class="coord-panel">
                    <span>Último año histórico</span>
                    <strong>{{ $vigencia['ultimo_anio'] ?? '—' }}</strong>
                </div>

                <div class="coord-panel">
                    <span>Siguiente refrendo histórico</span>
                    <strong>{{ $vigencia['refrendo_correspondiente'] ?? '—' }}</strong>
                </div>

                <div class="coord-panel">
                    <span>Año correspondiente histórico</span>
                    <strong>{{ $vigencia['proximo_anio'] ?? '—' }}</strong>
                </div>
            </div>

            <section class="coord-panel">
                <h2>Antecedentes históricos originales</h2>

                <div class="coord-tabla-contenedor">
                    <table class="coord-tabla">
                        <thead>
                            <tr>
                                <th>Evento</th>
                                <th>Número</th>
                                <th>Año original</th>
                                <th>Origen</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($eventos as $evento)
                                <tr>
                                    <td>{{ $evento->hice_tipo }}</td>
                                    <td>{{ $evento->hice_numero_certificacion }}</td>
                                    <td>{{ $evento->hice_anio_certificacion }}</td>
                                    <td>Histórico</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="cert-nota">
                    Los antecedentes históricos son de solo lectura.
                </p>
            </section>
            @endif
        @endif

        <section class="coord-panel">
            <h2>Certificación y refrendos</h2>

            @if(
                $certificados->count() > 1
                || ($certificados->count() === 1
                    && empty($certificados->first()['procedencia']))
            )
                <p class="cert-nota">
                    El certificado requiere revisión administrativa.
                </p>
            @endif

            @if($vigenciaOperativa !== null)

                @if($vigenciaOperativa['valido'])

                    <div class="cert-indicadores">

                        @foreach([
                            'Certificación inicial' =>
                                'anio_original',
                            'Último refrendo' =>
                                'ultimo_anio',
                            'Siguiente refrendo' =>
                                'refrendo_correspondiente',
                            'Año correspondiente' =>
                                'proximo_anio',
                        ] as $etiqueta => $campo)

                            <div class="coord-panel">
                                <span>{{ $etiqueta }}</span>
                                <strong>
                                    {{ $vigenciaOperativa[$campo] }}
                                </strong>
                            </div>

                        @endforeach

                    </div>

                    <p class="cert-nota">
                        Periodicidad:
                        {{ $vigenciaOperativa['elegible']
                            ? 'Cumplida por año calendario'
                            : 'Aún no cumplida' }}.
                        Este cálculo no autoriza por sí solo
                        un nuevo trámite.
                    </p>

                @else

                    <p class="cert-error">
                        Los datos del certificado requieren revisión
                        antes de determinar su vigencia.
                    </p>

                @endif

            @endif


            @forelse ($certificados as $registro)
                @if(
                    $certificados->count() === 1
                    && $registro['procedencia']
                    && $registro['calculo']['valido']
                    && $registro['refrendos']->count() ===
                        count($registro['procedencia']['refrendos'])
                    && $registro['refrendos']->isNotEmpty()
                )
                    @php
                        $origenCert = $registro['procedencia'];
                        $propsCorreccion = [
                            'url' => route('coordinacion.certificados.corregir', ['certificado' => $origenCert['certificado_id']]),
                            'version' => $registro['version'],
                            'folio' => (string) $origenCert['folio'],
                            'anio' => (string) $origenCert['anio_operativo'],
                            'refrendos' => collect($registro['refrendos'])->map(fn ($r) => [
                                'id' => (int) $r->rece_id_refrendo_certificacion,
                                'numero' => (int) $origenCert['refrendos'][$r->rece_id_refrendo_certificacion]['numero'],
                                'anio' => (string) $origenCert['refrendos'][$r->rece_id_refrendo_certificacion]['anio_operativo'],
                            ])->values()->all(),
                            'calculo' => [
                                'refrendo_correspondiente' => $registro['calculo']['refrendo_correspondiente'],
                                'proximo_anio' => $registro['calculo']['proximo_anio'],
                            ],
                            'ejercicio' => now('America/Mexico_City')->year,
                            'periodicidad' => (int) config('anfeca_8088.periodicidad_refrendo', 3),
                        ];
                    @endphp
                    {{-- Corrección interactiva en Vue (CertificadosCorreccion): Blade solo entrega el punto de montaje y los datos iniciales. --}}
                    <div data-vue="CertificadosCorreccion" data-props="{{ json_encode($propsCorreccion, JSON_UNESCAPED_UNICODE) }}"></div>
                @else
                <div class="cert-operativo">
                    <p>
                        <strong>Folio:</strong>
                        {{ $registro['certificado']->cert_folio }}
                        ·
                        <strong>Año:</strong>
                        {{ $registro['certificado']->cert_anio }}
                    </p>

                    <div class="coord-tabla-contenedor">
                        <table class="coord-tabla">
                            <thead>
                                <tr>
                                    <th>Refrendo</th>
                                    <th>Año registrado</th>
                                    <th>Evaluación vinculada</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($registro['refrendos'] as $r)
                                    <tr>
                                        <td>{{ $r->rece_numero_refrendo }}</td>
                                        <td>{{ $r->rece_anio_refrendo }}</td>
                                        <td>{{ $r->rece_id_evaluacion === null ? 'Sin vínculo' : 'Con vínculo' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3">
                                            Sin refrendos registrados.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @endif
            @empty
                <p class="cert-nota">
                    Sin certificaciones registradas.
                </p>
            @endforelse


        </section>

    @endif
</div>
@endsection
