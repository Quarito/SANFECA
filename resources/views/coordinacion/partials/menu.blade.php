{{-- Menú lateral de coordinación (config/anfeca_coordinacion.php). Solo opciones con ruta operativa (H-01). --}}
<aside class="coord-menu">
    <div class="coord-menu-titulo">Coordinación</div>

    <nav aria-label="Módulo de coordinación">
        @foreach (config('anfeca_coordinacion.menu') as $opcion)
            @continue(($opcion['solo_nacional'] ?? false) && !app(\App\Services\Coordinacion\AlcanceZona::class)->esNacional(auth()->user()))
            @php
                if (($opcion['clave'] ?? null) === 'dictamen' && config('anfeca_dictamenes.demo') === true) {
                    $opcion['etiqueta'] = 'Dictámenes';
                    $opcion['ruta'] = 'coordinacion.dictamenes-demo';
                }
            @endphp
            @continue(empty($opcion['ruta']))
            @php $activa = request()->routeIs($opcion['ruta'].'*'); @endphp
            <a href="{{ route($opcion['ruta']) }}"
               class="coord-menu-item {{ $activa ? 'activo' : '' }}"
               @if ($activa) aria-current="page" @endif>
                <span class="coord-menu-icono" aria-hidden="true">{{ $opcion['icono'] }}</span>
                <span>{{ $opcion['etiqueta'] }}</span>
            </a>
        @endforeach
        @if (app(\App\Services\Admin\InvitacionesAdmin::class)->puedeEmitir(auth()->user()))
            <a href="{{ route('coordinacion.altas') }}" class="coord-menu-item {{ request()->routeIs('coordinacion.altas') ? 'activo' : '' }}">
                <span class="coord-menu-icono" aria-hidden="true">✉</span>
                <span>Altas administrativas</span>
            </a>
        @endif
    </nav>
</aside>
