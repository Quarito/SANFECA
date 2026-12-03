<style>
    .admin007-directo[hidden],
    .admin007-notificacion[hidden] {
        display: none !important;
    }

    .admin007-directo {
        font-size: 13px;
        margin: 8px 0;
    }

    .admin007-directo .editor-grid {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 6px 8px;
    }

    .admin007-directo .editor-campo {
        min-width: 0;
    }

    .admin007-directo .editor-completo {
        grid-column: 1 / -1;
    }

    .admin007-directo label {
        display: block;
        font-size: 12px;
        line-height: 1.25;
        margin-bottom: 2px;
        font-weight: 500;
    }

    .admin007-directo select {
        display: block;
        width: 100%;
        height: 28px;
        min-height: 28px;
        padding: 3px 6px;
        border: 1px solid #a5a5a5;
        border-radius: 4px;
        box-sizing: border-box;
        color: #202020;
        background: #fff;
        font-size: 13px;
    }

    .admin007-directo select:focus {
        outline: 2px solid #a51c30;
        outline-offset: 1px;
    }

    .admin007-directo .editor-modificado select {
        border: 2px solid #a51c30;
    }

    .admin007-directo .editor-modificado label {
        color: #a51c30;
    }

    .admin007-directo .editor-acciones {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        margin-top: 8px;
    }

    .admin007-directo .editor-acciones button {
        min-height: 30px;
        padding: 4px 10px;
        font-size: 12px;
    }

    .admin007-notificacion {
        position: fixed;
        right: 22px;
        bottom: 22px;
        z-index: 1200;
        width: min(420px,calc(100vw - 44px));
        background: white;
        color: #222;
        border: 1px solid #ccc;
        border-left: 5px solid #a51c30;
        border-radius: 6px;
        padding: 14px;
        box-shadow: 0 4px 18px #0002;
        font-size: 13px;
    }

    @media (max-width: 650px) {
        .admin007-directo .editor-grid {
            grid-template-columns: 1fr;
        }
    }

    .admin007-en-sitio[hidden],
    .admin007-valor-original[hidden] {
        display: none !important;
    }

    .admin007-en-sitio {
        display: block;
        width: 100%;
        min-width: 0;
        margin: 2px 0;
    }

    .admin007-en-sitio select,
    .admin007-en-sitio input[type="text"] {
        display: block;
        width: 100%;
        height: 28px;
        min-height: 28px;
        padding: 3px 6px;
        border: 1px solid #a5a5a5;
        border-radius: 4px;
        background: #fff;
        color: #222;
        box-sizing: border-box;
        font-size: 13px;
    }

    .admin007-en-sitio select:focus,
    .admin007-en-sitio input[type="text"]:focus {
        outline: 2px solid #a51c30;
        outline-offset: 1px;
    }

    .admin007-en-sitio.editor-modificado select,
    .admin007-en-sitio.editor-modificado input[type="text"] {
        border: 2px solid #a51c30;
    }

    .admin007-etiqueta-modificada {
        color: #a51c30 !important;
    }

    .admin007-candado {
        display: inline-block;
        margin-left: 4px;
        vertical-align: middle;
        color: #777;
    }

    .admin007-directo .editor-grid {
        display: none;
    }

    .admin007-directo {
        margin: 6px 0 0;
    }
</style>

@if (session($editorId.'_resultado'))
    <div class="admin007-notificacion"
         id="{{ $editorId }}-aviso"
         role="status">

        <strong>
            {{ session($editorId.'_resultado.mensaje') }}
        </strong>

        @if (session($editorId.'_resultado.campos'))
            <p style="color:#a51c30;margin-top:6px">
                Campos actualizados:
                {{ implode(', ', session($editorId.'_resultado.campos')) }}.
            </p>
        @endif

        <button type="button"
                class="coord-boton secundario"
                data-cerrar-aviso="{{ $editorId }}">
            Cerrar
        </button>
    </div>
@endif

<form id="{{ $editorId }}-directo"
      data-editor-directo="{{ $editorSeccion }}"
      class="admin007-directo"
      method="POST"
      action="{{ $editorRuta }}"
      @unless($errors->{$editorId}->any()) hidden @endunless>

    @csrf

    <input type="hidden"
           name="token"
           value="{{ $editorToken }}">

    @if ($errors->{$editorId}->any())
        <div role="alert" style="color:#a51c30;margin-bottom:8px">
            @foreach (array_unique($errors->{$editorId}->all()) as $error)
                <div>{{ $error }}</div>
            @endforeach
            <div>No se guardaron los cambios. Revise los datos e inténtelo nuevamente.</div>
        </div>
    @endif

    <p data-editor-error-integracion
       role="alert"
       style="color:#a51c30"
       hidden>
        No fue posible habilitar los campos. Actualice el expediente.
    </p>

    <div class="editor-grid">

        @foreach ($editorCampos as $campo => $grupo)

            <div class="editor-campo editor-completo"
                 data-campo-directo="{{ $campo }}">

                <label for="{{ $editorId }}-{{ $campo }}">
                    {{ $grupo['etiqueta'] }}
                </label>

                @if (($grupo['tipo'] ?? '') === 'texto')
                    <input type="text"
                           name="datos[{{ $campo }}]"
                           id="{{ $editorId }}-{{ $campo }}"
                           value="{{ $grupo['actual'] ?? '' }}"
                           data-original="{{ $grupo['actual'] ?? '' }}"
                           maxlength="20"
                           pattern="[A-Za-z0-9]+"
                           autocomplete="off">
                @else
                <select name="datos[{{ $campo }}]"
                        id="{{ $editorId }}-{{ $campo }}"
                        data-original="{{ $grupo['actual'] ?? '' }}">

                    @php
                        $encontrado = collect($grupo['opciones'])
                            ->contains(fn ($o) =>
                                (string) $o->id ===
                                (string) $grupo['actual']
                            );
                    @endphp

                    @unless($encontrado)
                        <option value="{{ $grupo['actual'] ?? '' }}"
                                selected>
                            {{ $grupo['actual'] ? 'Valor registrado (conservar)' : 'Sin selección' }}
                        </option>
                    @endunless

                    @foreach ($grupo['opciones'] as $opcion)
                        <option value="{{ $opcion->id }}"
                            @selected((string) $opcion->id === (string) $grupo['actual'])
                            @disabled(!($opcion->activo ?? true))>
                            {{ $opcion->etiqueta }}
                        </option>
                    @endforeach

                </select>
                @endif

            </div>

        @endforeach

    </div>

    @if ($editorSeccion === 'formacion_academica')
        <label style="display:flex;align-items:center;gap:7px;margin-top:8px">
            <input type="checkbox"
                   name="confirmacion"
                   value="1"
                   required>

            Confirmo que los cambios corresponden a los documentos del expediente.
        </label>
    @endif

    <div class="editor-acciones">

        <span data-editor-contador
              role="status"
              style="color:#a51c30;margin-right:auto">
            Sin cambios
        </span>

        <button type="button"
                class="coord-boton secundario"
                data-editor-cancelar>
            Cancelar
        </button>

        <button type="submit"
                class="coord-boton"
                data-editor-guardar
                disabled>
            Guardar cambios
        </button>

    </div>

</form>

<script>
(() => {

    const form = document.getElementById(
        @json($editorId.'-directo')
    );

    const seccion = @json($editorSeccion);

    const lapiz = document.querySelector(
        '[data-seccion="' + seccion + '"]'
    );

    if (!form || !lapiz) return;

    const campos = Array.from(
        form.querySelectorAll('[data-original]')
    );

    const guardar = form.querySelector('[data-editor-guardar]');
    const contador = form.querySelector('[data-editor-contador]');
    const cancelar = form.querySelector('[data-editor-cancelar]');

    const aviso = document.getElementById(
        @json($editorId.'-aviso')
    );

    if (aviso) {
        aviso.querySelector('[data-cerrar-aviso]')
            ?.addEventListener('click', () => {
                aviso.hidden = true;
            });
    }


    const fichaSolicitud = document.querySelector(
        '.coord-ficha-solicitud'
    );

    const fichaPersona = document.querySelector(
        '.coord-ficha-solicitante'
    );

    const fichaFormacion = document.querySelector(
        '.exp11-formacion'
    );

    const destinos = {
        organismo: [
            fichaSolicitud,
            'Organismo de certificación'
        ],

        tipo_personal: [
            fichaSolicitud,
            'Tipo de personal'
        ],

        area: [
            fichaSolicitud,
            'Área de conocimiento'
        ],

        origen: [
            fichaFormacion,
            'Título de origen'
        ],

        ultimo: [
            fichaFormacion,
            'Título del último grado'
        ],

        cedula_origen_numero: [
            fichaFormacion,
            'Cédula profesional de origen'
        ],

        cedula_ultimo_grado_numero: [
            fichaFormacion,
            'Cédula profesional del último grado'
        ]
    };

    function localizarEtiqueta(panel, texto) {

        if (!panel) return null;

        return Array.from(
            panel.querySelectorAll('dt')
        ).find(dt => dt.textContent.trim() === texto) || null;
    }

    // Localizar todos los destinos antes de mover controles.
    const enlaces = campos.map(campo => {

        const grupo = campo.closest('[data-campo-directo]');
        const clave = grupo.dataset.campoDirecto;
        const destino = destinos[clave];

        if (!destino) return null;

        const dt = localizarEtiqueta(
            destino[0],
            destino[1]
        );

        const dd = dt?.nextElementSibling;

        if (!dd || dd.tagName !== 'DD') return null;

        return {
            campo,
            clave,
            grupo,
            dt,
            dd,
            original: null,
            etiquetaOriginal: dt.textContent
        };

    });

    if (enlaces.some(enlace => enlace === null)) {

        const error = form.querySelector(
            '[data-editor-error-integracion]'
        );

        form.hidden = false;
        error.hidden = false;

        guardar.disabled = true;
        lapiz.disabled = true;

        cancelar.addEventListener('click', () => {
            form.hidden = true;
        });

        return;
    }

    enlaces.forEach(enlace => {

        const {
            campo,
            grupo,
            dd
        } = enlace;

        const original = document.createElement('span');

        original.className = 'admin007-valor-original';

        while (dd.firstChild) {
            original.appendChild(dd.firstChild);
        }

        dd.appendChild(original);

        enlace.original = original;

        grupo.classList.add('admin007-en-sitio');
        grupo.hidden = true;

        const label = grupo.querySelector('label');

        campo.setAttribute(
            'aria-label',
            label.textContent.trim()
        );

        label.hidden = true;

        // Conserva el envio POST aunque el control
        // se encuentre fuera del formulario.
        campo.setAttribute('form', form.id);

        dd.appendChild(grupo);

        campo.addEventListener('change', actualizar);
        campo.addEventListener('input', actualizar);

    });

    const protegidos = [];

    // OBS-106-003: solo se marcan como «solo consulta» los datos que NO puede corregir el superusuario desde la ficha
    // (folio, estado, fecha de envío, compromiso y la fecha original de autorización del solicitante).
    const nombresProtegidos = seccion === 'certificacion'
        ? ['Folio', 'Estado', 'Fecha de envío', 'Compromiso de entrega']
        : ['Autorizada por el solicitante'];

    const panelProtegido = seccion === 'certificacion'
        ? fichaSolicitud
        : fichaFormacion;

    nombresProtegidos.forEach(nombre => {

        const dt = localizarEtiqueta(
            panelProtegido,
            nombre
        );

        if (!dt || enlaces.some(e => e.dt === dt)) {
            return;
        }

        const candado = document.createElement('span');

        candado.className = 'admin007-candado';
        candado.title = 'Solo consulta';
        candado.setAttribute('aria-label', 'Solo consulta');

        candado.innerHTML =
            '<svg width="11" height="11" viewBox="0 0 24 24" ' +
            'fill="none" stroke="currentColor" stroke-width="1.8" ' +
            'aria-hidden="true">' +
            '<rect x="5" y="10" width="14" height="11" rx="2"/>' +
            '<path d="M8 10V7a4 4 0 0 1 8 0v3"/>' +
            '</svg>';

        candado.hidden = true;

        dt.appendChild(candado);

        protegidos.push(candado);
    });

    function actualizar() {

        let cantidad = 0;
        let invalido = false;

        // Controles externos al formulario (p. ej. la clave de afiliación del componente de institución).
        document.querySelectorAll('[data-editor-externo="' + seccion + '"]').forEach(externo => {
            if (externo.value.trim() !== (externo.dataset.original ?? '').trim()) cantidad++;
            if (externo.getAttribute('aria-invalid') === 'true') invalido = true;
        });

        enlaces.forEach(enlace => {

            const cambio =
                enlace.campo.value !== enlace.campo.dataset.original;

            enlace.grupo.classList.toggle(
                'editor-modificado',
                cambio
            );

            enlace.dt.classList.toggle(
                'admin007-etiqueta-modificada',
                cambio && !form.hidden
            );

            if (cambio) cantidad++;
        });

        contador.textContent = cantidad === 0
            ? 'Sin cambios'
            : cantidad === 1
                ? '1 campo modificado'
                : cantidad + ' campos modificados';

        // Un solo flujo a la vez: con un panel de corrección con cambios, el formulario directo no se guarda.
        const panelActivo = document.querySelector('[data-panel-edicion="' + seccion + '"][data-sucio="1"]') !== null;
        guardar.disabled = cantidad === 0 || invalido || panelActivo;
        if (panelActivo && cantidad > 0) {
            contador.textContent += ' · termine o cancele la corrección de estudio/modalidad';
        }
    }

    function mostrar(activo) {

        form.hidden = !activo;

        enlaces.forEach(enlace => {

            enlace.original.hidden = activo;
            enlace.grupo.hidden = !activo;
            enlace.campo.disabled = !activo;

            // Organismo de pertenencia y certificacion
            // de la convocatoria no son el mismo concepto.
            if (enlace.clave === 'organismo') {
                enlace.dt.textContent = activo
                    ? 'Organismo de pertenencia'
                    : enlace.etiquetaOriginal;
            }

        });

        protegidos.forEach(candado => {
            candado.hidden = !activo;
        });

        lapiz.setAttribute(
            'aria-expanded',
            String(activo)
        );

        // Avisa a los componentes Vue de la sección (p. ej. la clave de institución) para habilitar/bloquear su captura.
        window.dispatchEvent(new CustomEvent('anfeca:edicion', { detail: { seccion, activo } }));

        actualizar();
    }

    function restaurar() {

        form.reset();

        campos.forEach(campo => {
            campo.value = campo.dataset.original;
        });

        mostrar(false);
    }

    lapiz.disabled = false;

    lapiz.addEventListener('click', () => {

        if (form.hidden) {
            mostrar(true);
        } else {
            restaurar();
        }

    });

    cancelar.addEventListener('click', restaurar);

    form.addEventListener('change', actualizar);
    window.addEventListener('anfeca:panel', actualizar);
    // La clave de afiliación vive fuera del <form> (componente Vue) y su validez cambia después de consultar.
    document.addEventListener('input', evento => {
        if (evento.target.matches?.('[data-editor-externo="' + seccion + '"]')) setTimeout(actualizar, 450);
    });
    new MutationObserver(actualizar).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['aria-invalid'] });

    form.addEventListener('submit', () => {
        const etiqueta = guardar.textContent;
        guardar.disabled = true;
        guardar.textContent = 'Guardando...';
        // Si la respuesta no llega (red caída), el botón se restablece para permitir reintentar; el servidor revierte cualquier fallo.
        setTimeout(() => { guardar.textContent = etiqueta; actualizar(); }, 20000);
    });
    window.addEventListener('pageshow', evento => { if (evento.persisted) { guardar.textContent = 'Guardar cambios'; actualizar(); } });

    mostrar(!form.hidden);

})();
</script>
