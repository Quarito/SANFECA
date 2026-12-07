{{-- Historial versionado de acuses: componente Vue (HistorialAcuses); Blade solo entrega el punto de montaje. --}}
<div data-vue="HistorialAcuses" data-props="{{ json_encode(['url' => route('coordinacion.solicitudes.acuse.historial', $solicitudId), 'folio' => $detalle->folio], JSON_UNESCAPED_UNICODE) }}" style="display:inline-block"></div>
