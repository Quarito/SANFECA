{{-- Recepción documental física: componente Vue (RecepcionFisica). Blade solo entrega el punto de montaje y los datos iniciales. --}}
@if (($recepcionFisica ?? null) !== null || ($errorRecepcionFisica ?? null) !== null)
    <div data-vue="RecepcionFisica" data-props="{{ json_encode([
        'estado' => $recepcionFisica ?? null,
        'error' => $errorRecepcionFisica ?? null,
        'puedeConfirmar' => (bool) ($puedeConfirmarRecepcion ?? false),
        'url' => route('coordinacion.solicitudes.recepcion', $solicitudId),
        'mensajeInicial' => (string) session('recepcion_correcta', ''),
    ], JSON_UNESCAPED_UNICODE) }}"></div>
@endif
