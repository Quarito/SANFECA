/*
 * Paneles de corrección administrativa dentro de las fichas del expediente (OBS-106-001/002/010/011).
 * Sustituye las ventanas emergentes y los tres scripts duplicados (modalidad, certificado anterior y estudio académico).
 *
 *  · [data-panel-edicion="<sección>"] permanece oculto hasta que el lápiz de esa ficha activa la edición
 *    (evento «anfeca:edicion» que emite el editor de la ficha) y se oculta al cancelar.
 *  · form[data-ajax-admin] se envía con fetch (JSON), muestra el resultado dentro del propio panel, evita el doble envío y
 *    siempre restablece el botón cuando la operación falla (nunca queda «Guardando…» de forma indefinida).
 *  · Un solo flujo a la vez por sección: mientras un panel tiene cambios sin guardar, el formulario directo de la misma
 *    sección no puede guardarse (y viceversa), para no mezclar operaciones incompatibles.
 */
const SELECTOR_PANEL = '[data-panel-edicion]';

function mensajeDeErrores(datos, respuesta) {
    const detalle = Object.values(datos?.errors || {}).flat().join(' ');
    if (respuesta.status >= 500) {
        return 'No fue posible completar la operación; los cambios no se aplicaron. Actualice el expediente e inténtelo de nuevo; si persiste, informe a la administración del sistema.';
    }

    return detalle || datos?.message
        || (respuesta.status === 409
            ? 'El expediente cambió o no admite esta operación. Actualice la página e inténtelo de nuevo.'
            : respuesta.status === 419
                ? 'La página expiró. Actualice el expediente e inténtelo de nuevo.'
                : respuesta.status === 403
                    ? 'No cuenta con permiso para esta operación.'
                    : 'No fue posible completar la operación. Revise los datos e inténtelo de nuevo.');
}

function formularioDirecto(seccion) {
    return document.querySelector(`form[data-editor-directo="${seccion}"]`);
}

function editorConCambios(seccion) {
    const contador = formularioDirecto(seccion)?.querySelector('[data-editor-contador]');

    return Boolean(contador) && contador.textContent.trim() !== 'Sin cambios';
}

function prepararPanel(panel) {
    const seccion = panel.dataset.panelEdicion;

    window.addEventListener('anfeca:edicion', (evento) => {
        if (evento.detail?.seccion !== seccion) return;
        panel.hidden = !evento.detail.activo;
        if (!evento.detail.activo) {
            panel.querySelectorAll('form').forEach((formulario) => {
                formulario.reset();
                formulario.dispatchEvent(new CustomEvent('panel:reiniciar'));
            });
            delete panel.dataset.sucio;
        }
    });

    panel.addEventListener('input', () => {
        // Cuentan los datos que el administrador captura (archivos, texto, casillas); los filtros y la precarga del buscador no.
        const sucio = Array.from(panel.querySelectorAll('input, textarea'))
            .filter((campo) => !campo.matches('[data-ignorar-sucio]') && campo.type !== 'hidden')
            .some((campo) => campo.type === 'file' ? campo.files?.length > 0
                : campo.type === 'checkbox' ? campo.checked !== campo.defaultChecked
                    : campo.value !== (campo.defaultValue ?? ''));
        if (sucio) panel.dataset.sucio = '1'; else delete panel.dataset.sucio;
        window.dispatchEvent(new CustomEvent('anfeca:panel', { detail: { seccion, sucio } }));
    });

    panel.querySelectorAll('form[data-ajax-admin]').forEach((formulario) => {
        const guardar = formulario.querySelector('[data-guardar]');
        const mensaje = formulario.querySelector('[data-mensaje]');
        const etiqueta = guardar?.textContent;
        let ocupado = false;

        formulario.addEventListener('submit', async (evento) => {
            evento.preventDefault();
            if (ocupado || !formulario.reportValidity()) return;

            if (editorConCambios(seccion)) {
                mensaje.hidden = false;
                mensaje.dataset.estado = 'error';
                mensaje.textContent = 'Guarde o cancele primero los cambios de los campos de la ficha; no se mezclan dos operaciones.';
                return;
            }

            ocupado = true;
            guardar.disabled = true;
            guardar.textContent = 'Guardando…';
            mensaje.hidden = false;
            mensaje.dataset.estado = 'info';
            mensaje.textContent = formulario.dataset.mensajeProceso || 'Validando el expediente…';

            try {
                const respuesta = await fetch(formulario.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: new FormData(formulario),
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const datos = (respuesta.headers.get('content-type') || '').includes('application/json')
                    ? await respuesta.json() : null;

                if (!respuesta.ok) throw new Error(mensajeDeErrores(datos, respuesta));
                if (!datos) throw new Error('Respuesta inesperada. Actualice el expediente.');

                mensaje.dataset.estado = 'exito';
                mensaje.textContent = 'Corrección guardada. Actualizando el expediente…';
                window.location.reload();
            } catch (error) {
                mensaje.dataset.estado = 'error';
                mensaje.textContent = error instanceof TypeError
                    ? 'No fue posible comunicarse con el servidor. Revise la conexión e inténtelo de nuevo.'
                    : error.message;
            } finally {
                // Solo permanece bloqueado tras un éxito (la página se recarga); ante cualquier fallo se puede reintentar.
                if (mensaje.dataset.estado !== 'exito') {
                    ocupado = false;
                    guardar.disabled = false;
                    guardar.textContent = etiqueta;
                }
            }
        });
    });
}

export function iniciarPanelesEdicion() {
    document.querySelectorAll(SELECTOR_PANEL).forEach(prepararPanel);
}
