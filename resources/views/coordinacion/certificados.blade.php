@extends('coordinacion.layout')

@section('titulo', 'Certificados y refrendos')

@push('estilos')
    <link rel="stylesheet"
          href="{{ asset('css/certificados.css') }}?v=1">
@endpush

@section('contenido')
    @include('coordinacion.partials.resumen-certificaciones')

<div class="coord-certificados">

    <div class="coord-titulo-seccion">
        <h1>Certificados y refrendos</h1>
        <p>Consulta institucional de antecedentes.</p>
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

        @if ($eventos->isNotEmpty())
            @php
                $titular = $eventos->first(
                    fn ($e) => filled($e->hice_nombre)
                );
            @endphp

            <section class="coord-panel">
                <h2>Datos del certificado histórico</h2>

                <div class="cert-datos">
                    <div>
                        <span>Folio</span>
                        <strong>{{ $folio }}</strong>
                    </div>

                    <div>
                        <span>Nombre registrado</span>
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
                    <span>Próximo año histórico</span>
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

        <section class="coord-panel">
            <h2>Registros operativos asociados por folio</h2>

            @forelse ($certificados as $registro)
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
                                            Sin refrendos operativos.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <p class="cert-nota">
                    Sin registros operativos asociados.
                </p>
            @endforelse

            @if ($certificados->isNotEmpty())
                <p class="cert-nota">
                    Registros pendientes de acreditar.
                    No modifican todavía la vigencia histórica.
                </p>
            @endif
        </section>

    @endif
</div>
@endsection
