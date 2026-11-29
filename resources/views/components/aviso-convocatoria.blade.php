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
            <p>Registro del <time datetime="{{ $aviso['inicio'] }}">{{ \Illuminate\Support\Carbon::parse($aviso['inicio'])->format('d/m/Y') }}</time>
                al <time datetime="{{ $aviso['fin'] }}">{{ \Illuminate\Support\Carbon::parse($aviso['fin'])->format('d/m/Y') }}</time>.</p>
        @endif
        <p>Puede consultar sus datos y, cuando corresponda, los documentos guardados y sus acuses.</p>
    </div>
</section>
