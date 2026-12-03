@if ($edicionCertificacion)

@php
    $admin104Actual = $detalle->tipo_tramite;

    $admin104Destino = $admin104Actual === 'refrendo'
        ? 'inicial'
        : 'refrendo';

    $admin104Token = app(
        \App\Services\Coordinacion\CorreccionModalidad::class
    )->tokenModalidad($solicitudId);

    $admin104Incisos = array_keys(
        (array) config('anfeca_8088.documentos_articulo')
    );
@endphp

<button type="button"
        id="admin104-abrir"
        title="Corregir tipo de trámite"
        aria-label="Corregir tipo de trámite"
        style="border:0;background:none;color:#315b7d;
               cursor:pointer;padding:3px;vertical-align:middle">
    <svg width="15" height="15"
         viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="1.8" aria-hidden="true">
        <path d="M12 20h9"/>
        <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
    </svg>
</button>

<dialog id="admin104-dialogo"
        style="width:min(560px,92vw);
               max-height:85vh;overflow:auto;
               padding:18px;border:1px solid #bbb;
               border-radius:8px;font-size:13px">

    <h3 style="margin-top:0;color:#a51c30">
        Corregir tipo de trámite
    </h3>

    <form id="admin104-form"
          method="POST"
          action="{{ route('coordinacion.solicitudes.modalidad.corregir', $solicitudId) }}">

        @csrf

        <input type="hidden"
               name="token"
               value="{{ $admin104Token }}">

        <div class="admin104-grid">

            <label>
                Modalidad registrada
                <input readonly
                       value="{{ $admin104Actual === 'refrendo' ? 'Refrendo' : 'Primera vez' }}">
            </label>

            <label>
                Nueva modalidad

                <select name="modalidad" required>
                    <option value="{{ $admin104Destino }}">
                        {{ $admin104Destino === 'refrendo' ? 'Refrendo' : 'Primera vez' }}
                    </option>
                </select>
            </label>

            @if ($admin104Destino === 'refrendo')

                <label>
                    Certificado anterior

                    <input type="text"
                           name="numero_certificado"
                           inputmode="numeric"
                           pattern="[0-9]{1,7}"
                           maxlength="7"
                           required>
                </label>

                <label>
                    Artículos 13 y 14

                    <select name="inciso">
                        <option value="">No aplica</option>

                        @foreach ($admin104Incisos as $inciso)
                            <option value="{{ $inciso }}">
                                Inciso {{ $inciso }}
                            </option>
                        @endforeach
                    </select>
                </label>

            @else

                <label style="grid-column:1/-1">
                    Liga de evidencias

                    <input type="url"
                           name="liga"
                           maxlength="300"
                           placeholder="https://"
                           required>
                </label>

            @endif

            <div style="grid-column:1/-1;background:#eef3f8;
                        color:#315b7d;padding:10px;
                        border-radius:5px">

                Se verificarán los antecedentes, la convocatoria
                compatible, la formación académica y los documentos
                requeridos. El folio, las fechas y el estado de envío
                permanecerán sin cambios.

            </div>

            <label style="grid-column:1/-1">
                Motivo de la corrección

                <textarea name="motivo"
                          rows="3"
                          minlength="10"
                          maxlength="240"
                          required></textarea>
            </label>

        </div>

        <p>
            <label>
                <input type="checkbox"
                       name="confirmacion"
                       value="1" required>

                Confirmo la corrección administrativa.
            </label>
        </p>

        <p id="admin104-mensaje"
           role="alert"
           aria-live="polite"></p>

        <div style="display:flex;justify-content:flex-end;gap:8px">

            <button type="button" id="admin104-cerrar">
                Cancelar
            </button>

            <button type="submit"
                    id="admin104-guardar"
                    style="background:#a51c30;color:white;
                           border:0;padding:8px 14px;
                           border-radius:4px">
                Guardar corrección
            </button>

        </div>

    </form>

</dialog>

<style>
.admin104-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px;
}

#admin104-dialogo input:not([type="checkbox"]),
#admin104-dialogo select,
#admin104-dialogo textarea {
    display:block;
    width:100%;
    box-sizing:border-box;
    border:1px solid #aaa;
    border-radius:4px;
    padding:6px;
    margin-top:4px;
    font-size:13px;
}

@media(max-width:600px) {
    .admin104-grid {
        grid-template-columns:1fr;
    }
}
</style>

<script>
(() => {
    const dialogo = document.getElementById('admin104-dialogo');
    const form = document.getElementById('admin104-form');
    const guardar = document.getElementById('admin104-guardar');
    const mensaje = document.getElementById('admin104-mensaje');

    let ocupado = false;

    document.getElementById('admin104-abrir')
        .addEventListener('click', () => {
            form.reset();
            mensaje.textContent = '';
            dialogo.showModal();
        });

    document.getElementById('admin104-cerrar')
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
        mensaje.style.color = '#315b7d';
        mensaje.textContent = 'Validando la nueva modalidad...';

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

            if (!(respuesta.headers.get('content-type') || '')
                .includes('application/json')) {
                throw new Error(
                    'Respuesta inesperada. Actualice el expediente.'
                );
            }

            const datos = await respuesta.json();

            if (!respuesta.ok) {
                throw new Error(
                    Object.values(datos.errors || {})
                        .flat().join(' ')
                    || datos.message
                    || 'No se realizó la corrección.'
                );
            }

            if (
                datos.modalidad_nueva !==
                form.elements.modalidad.value
            ) {
                throw new Error(
                    'No se confirmó el cambio. Actualice el expediente.'
                );
            }

            location.reload();

        } catch(error) {
            mensaje.style.color = '#a51c30';
            mensaje.textContent = error.message;
            ocupado = false;
            guardar.disabled = false;
        }
    });
})();
</script>

@endif
