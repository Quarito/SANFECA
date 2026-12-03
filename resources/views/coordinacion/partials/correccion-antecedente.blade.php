@if ($edicionCertificacion
    && $detalle->tipo_tramite === 'refrendo')

<button type="button"
        id="admin010-antecedente-abrir"
        title="Corregir certificado anterior"
        aria-label="Corregir certificado anterior"
        style="border:0;background:none;color:#315b7d;
               cursor:pointer;padding:3px;vertical-align:middle">
    <svg width="15" height="15" viewBox="0 0 24 24"
         fill="none" stroke="currentColor" stroke-width="1.8"
         aria-hidden="true">
        <path d="M12 20h9"/>
        <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
    </svg>
</button>

<dialog id="admin010-antecedente"
        style="width:min(510px,92vw);padding:18px;
               border:1px solid #bbb;border-radius:8px">

    <h3 style="margin-top:0;color:#a51c30">
        Corregir certificado anterior
    </h3>

    <form id="admin010-antecedente-form"
          method="POST"
          action="{{ route('coordinacion.solicitudes.antecedente.corregir', $solicitudId) }}">

        @csrf

        <input type="hidden"
               name="numero_anterior"
               value="{{ $detalle->certificado_historico }}">

        <div style="display:grid;
                    grid-template-columns:repeat(2,minmax(0,1fr));
                    gap:12px;font-size:13px">

            <label>
                Certificado registrado
                <input readonly
                       value="{{ $detalle->certificado_historico }}">
            </label>

            <label>
                Nuevo número de certificado
                <input name="numero_certificado"
                       type="text"
                       inputmode="numeric"
                       pattern="[0-9]{1,7}"
                       maxlength="7"
                       autocomplete="off"
                       required>
            </label>

            <label style="grid-column:1/-1">
                Motivo de la corrección
                <textarea name="motivo"
                          minlength="10"
                          maxlength="240"
                          rows="3"
                          required></textarea>
            </label>

        </div>

        <p style="font-size:13px;color:#555">
            Se validará la identidad, el área de certificación,
            la vigencia y la existencia de otros refrendos.
            El histórico permanecerá sin modificaciones.
        </p>

        <label style="font-size:13px">
            <input type="checkbox"
                   name="confirmacion"
                   value="1" required>

            Confirmo la corrección administrativa.
        </label>

        <p id="admin010-antecedente-mensaje"
           role="alert"
           style="font-size:13px"></p>

        <div style="display:flex;justify-content:flex-end;
                    gap:8px;margin-top:12px">

            <button type="button"
                    id="admin010-antecedente-cerrar">
                Cancelar
            </button>

            <button type="submit"
                    id="admin010-antecedente-guardar"
                    style="background:#a51c30;color:white;
                           border:0;padding:8px 14px;
                           border-radius:4px">
                Guardar corrección
            </button>

        </div>

    </form>

</dialog>

<style>
#admin010-antecedente input:not([type="checkbox"]),
#admin010-antecedente textarea {
    display:block;
    width:100%;
    box-sizing:border-box;
    border:1px solid #aaa;
    border-radius:4px;
    padding:6px;
    margin-top:4px;
    font-size:13px;
}
</style>

<script>
(() => {
    const dialogo = document.getElementById(
        'admin010-antecedente'
    );

    const form = document.getElementById(
        'admin010-antecedente-form'
    );

    const guardar = document.getElementById(
        'admin010-antecedente-guardar'
    );

    const mensaje = document.getElementById(
        'admin010-antecedente-mensaje'
    );

    let ocupado = false;

    document.getElementById('admin010-antecedente-abrir')
        .addEventListener('click', () => {
            form.reset();
            mensaje.textContent = '';
            dialogo.showModal();
        });

    document.getElementById('admin010-antecedente-cerrar')
        .addEventListener('click', () => {
            if (!ocupado) dialogo.close();
        });

    dialogo.addEventListener('cancel', e => {
        if (ocupado) e.preventDefault();
    });

    form.addEventListener('submit', async e => {
        e.preventDefault();

        if (ocupado || !form.reportValidity()) return;

        ocupado = true;
        guardar.disabled = true;
        mensaje.textContent = 'Validando expediente...';

        try {
            const respuesta = await fetch(form.action, {
                method:'POST',
                credentials:'same-origin',
                body:new FormData(form),
                headers:{
                    'Accept':'application/json',
                    'X-Requested-With':'XMLHttpRequest'
                }
            });

            const datos = await respuesta.json();

            if (!respuesta.ok) {
                throw new Error(
                    Object.values(datos.errors || {})
                        .flat().join(' ')
                    || datos.message
                    || 'No se realizó la corrección.'
                );
            }

            location.reload();

        } catch(error) {
            mensaje.textContent = error.message;
            ocupado = false;
            guardar.disabled = false;
        }
    });
})();
</script>

@endif
