@props(['aviso'])
@php
    $tono = match ($aviso['tipo']) {
        'futura', 'sin_vigente' => 'info',
        'vencida', 'envio', 'deshabilitada' => 'advertencia',
        default => 'error',
    };
    $icono = match ($aviso['tipo']) {
        'futura', 'vencida', 'envio' => '◷',
        'deshabilitada' => '⊘',
        'sin_vigente' => 'ⓘ',
        default => '!',
    };
@endphp
<section id="aviso-convocatoria" class="anfeca-aviso anfeca-aviso--{{ $tono }} aviso-convocatoria"
         data-estado-convocatoria="{{ $aviso['tipo'] }}" aria-labelledby="titulo-aviso-convocatoria" role="status">
    <span class="aviso-convocatoria-icono" aria-hidden="true">{{ $icono }}</span>
    <div>
        <h2 id="titulo-aviso-convocatoria">{{ $aviso['titulo'] }}</h2>
        <p>{{ $aviso['mensaje'] }}</p>
        @if($aviso['inicio'] && $aviso['fin'])
            {{-- H-014: fechas de PostgreSQL (convocatoria.conv_fecha_inicio_registro / conv_fecha_fin_registro), sin conversión de zona. --}}
            <dl class="aviso-convocatoria-fechas">
                <div>
                    <dt>Apertura del registro</dt>
                    <dd><time datetime="{{ $aviso['inicio'] }}">{{ \Illuminate\Support\Carbon::parse($aviso['inicio'])->format('d/m/Y') }}</time></dd>
                </div>
                <div>
                    <dt>Cierre del registro</dt>
                    <dd><time datetime="{{ $aviso['fin'] }}">{{ \Illuminate\Support\Carbon::parse($aviso['fin'])->format('d/m/Y') }}</time></dd>
                </div>
            </dl>
        @endif
        <p>Puede consultar sus datos y, cuando corresponda, los documentos guardados y sus acuses.</p>
    </div>
</section>
