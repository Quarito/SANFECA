@if ($edicionCertificacion)
@php
    $admin104Actual = $detalle->tipo_tramite;
    $admin104Destino = $admin104Actual === 'refrendo' ? 'inicial' : 'refrendo';
    $admin104Token = app(\App\Services\Coordinacion\CorreccionModalidad::class)->tokenModalidad($solicitudId);
    $admin104Incisos = array_keys((array) config('anfeca_8088.documentos_articulo'));
@endphp
{{-- OBS-106-001: corrección de modalidad dentro de «Datos de solicitud» (sin ventana emergente); solo superusuario. --}}
<div class="coord-panel-edicion" data-panel-edicion="certificacion" id="admin104-panel" hidden>
    <h3>Corregir tipo de trámite</h3>
    <form id="admin104-form" method="POST" novalidate
          action="{{ route('coordinacion.solicitudes.modalidad.corregir', $solicitudId) }}"
          data-ajax-admin data-mensaje-proceso="Validando la nueva modalidad…">
        @csrf
        <input type="hidden" name="token" value="{{ $admin104Token }}" data-ignorar-sucio>
        <div class="rejilla">
            <label>Modalidad registrada <input readonly value="{{ $admin104Actual === 'refrendo' ? 'Refrendo' : 'Primera vez' }}" data-ignorar-sucio></label>
            <label>Nueva modalidad
                <select name="modalidad" required>
                    <option value="{{ $admin104Destino }}">{{ $admin104Destino === 'refrendo' ? 'Refrendo' : 'Primera vez' }}</option>
                </select>
            </label>
            @if ($admin104Destino === 'refrendo')
                <label>Certificado anterior *
                    <input type="text" name="numero_certificado" inputmode="numeric" pattern="[0-9]{1,7}" maxlength="7" required autocomplete="off">
                </label>
                <label>Artículos 13 y 14
                    <select name="inciso">
                        <option value="">No aplica</option>
                        @foreach ($admin104Incisos as $inciso)<option value="{{ $inciso }}">Inciso {{ $inciso }}</option>@endforeach
                    </select>
                </label>
            @else
                <label class="ancho-completo">Liga de evidencias *
                    <input type="url" name="liga" maxlength="300" placeholder="https://" required>
                </label>
            @endif
            <label class="ancho-completo">Motivo de la corrección *
                <textarea name="motivo" rows="2" minlength="10" maxlength="240" required></textarea>
            </label>
        </div>
        <p class="coord-panel-ayuda">Se verificarán antecedentes, convocatoria compatible, formación académica y documentos requeridos.
            El folio, las fechas y el estado de envío permanecen sin cambios.</p>
        <label class="confirmacion"><input type="checkbox" name="confirmacion" value="1" required> Confirmo la corrección administrativa.</label>
        <p class="coord-panel-mensaje" data-mensaje role="alert" aria-live="polite" hidden></p>
        <div class="coord-panel-acciones"><button type="submit" class="coord-boton pequeno" data-guardar>Guardar corrección</button></div>
    </form>
</div>
@endif
