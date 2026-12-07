{{--
    Barra de usuario de coordinación: mismas clases y estilo que la barra del módulo
    de solicitantes (barra-usuario / barra-usuario-certificacion), con rol y alcance.
--}}
@php
    $usuario = auth()->user();
    $alcance = app(\App\Services\Coordinacion\AlcanceZona::class);
@endphp

<div class="barra-usuario barra-usuario-certificacion coord-barra-usuario">
    <div class="barra-usuario-identidad">
        <span class="icono-usuario" aria-hidden="true">◉</span>
        <span>Usuario: {{ $usuario->name }}</span>
    </div>

    <span class="coord-chip">
        {{ $usuario->esCoordinadorNacional() ? 'Coordinación nacional' : 'Coordinación de zona' }}
    </span>
    <span class="coord-chip" title="Alcance autorizado">{{ $alcance->descripcion($usuario) }}</span>

    @if (config('anfeca_8088.confirmacion_antecedentes', false) && $alcance->esNacional($usuario))
        @php
            // Aviso interno (sin correo). Un fallo del almacenamiento auxiliar no debe romper la página.
            try { $pendientesAntecedentes = app(\App\Services\Anfeca\IncidenciasAntecedentes::class)->contarAbiertas(); }
            catch (\Throwable $e) { $pendientesAntecedentes = null; }
        @endphp
        <a href="{{ route('coordinacion.antecedentes') }}" class="coord-campana"
           title="Antecedentes pendientes de atención" aria-label="Antecedentes pendientes: {{ $pendientesAntecedentes ?? 'no disponible' }}">
            <span aria-hidden="true">🔔</span>
            <span class="coord-campana-contador" data-contador-antecedentes>{{ $pendientesAntecedentes ?? '!' }}</span>
        </a>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="form-cerrar-sesion">
        @csrf
        <button type="submit" class="boton-cerrar-sesion">Cerrar sesión</button>
    </form>
</div>
