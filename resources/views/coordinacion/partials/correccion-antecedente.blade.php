@if ($edicionCertificacion && $detalle->tipo_tramite === 'refrendo')
{{-- OBS-106-002: corrección del certificado anterior dentro de «Datos de solicitud» (sin ventana emergente); solo superusuario. --}}
<div class="coord-panel-edicion" data-panel-edicion="certificacion" id="admin010-panel" hidden>
    <h3>Corregir certificado anterior</h3>
    <form id="admin010-antecedente-form" method="POST" novalidate
          action="{{ route('coordinacion.solicitudes.antecedente.corregir', $solicitudId) }}"
          data-ajax-admin data-mensaje-proceso="Validando el expediente…">
        @csrf
        <input type="hidden" name="numero_anterior" value="{{ $detalle->certificado_historico }}" data-ignorar-sucio>
        <div class="rejilla">
            <label>Certificado registrado <input readonly value="{{ $detalle->certificado_historico }}" data-ignorar-sucio></label>
            <label>Nuevo número de certificado *
                <input name="numero_certificado" type="text" inputmode="numeric" pattern="[0-9]{1,7}" maxlength="7" autocomplete="off" required>
            </label>
            <label class="ancho-completo">Motivo de la corrección *
                <textarea name="motivo" minlength="10" maxlength="240" rows="2" required></textarea>
            </label>
        </div>
        <p class="coord-panel-ayuda">Se validarán identidad, área de certificación, vigencia y existencia de otros refrendos.
            El histórico permanece sin modificaciones.</p>
        <label class="confirmacion"><input type="checkbox" name="confirmacion" value="1" required> Confirmo la corrección administrativa.</label>
        <p class="coord-panel-mensaje" data-mensaje role="alert" aria-live="polite" hidden></p>
        <div class="coord-panel-acciones"><button type="submit" class="coord-boton pequeno" data-guardar>Guardar corrección</button></div>
    </form>
</div>
@endif
