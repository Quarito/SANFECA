<button type="button"
        class="coord-boton secundario"
        id="anfeca-historial-acuse"
        data-url="{{ route('coordinacion.solicitudes.acuse.historial', $solicitudId) }}">
    Historial de acuses
</button>

<dialog id="anfeca-dialogo-acuses"
        aria-labelledby="anfeca-titulo-acuses"
        style="width:min(940px,94vw);max-height:90vh;border:1px solid #cbd5e1;border-radius:8px;padding:20px;font-size:13px;">

    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
        <h2 id="anfeca-titulo-acuses" style="margin:0;font-size:16px;">
            Historial de acuses
        </h2>

        <button type="button"
                class="coord-boton secundario"
                data-cerrar-acuses>
            Cerrar
        </button>
    </div>

    <p style="color:#64748b;">
        Solicitud {{ $detalle->folio }}.
        Las versiones anteriores se conservan sin modificaciones.
    </p>

    <div id="anfeca-estado-acuses"
         role="status"
         aria-live="polite"></div>

    <div id="anfeca-listado-acuses"
         style="overflow:auto;max-height:240px;"></div>

    <iframe id="anfeca-pdf-acuse"
            title="Visor del acuse de recepción"
            hidden
            style="width:100%;height:48vh;border:1px solid #dbe2ea;margin-top:12px;">
    </iframe>
</dialog>

<script>
(() => {
    const boton = document.getElementById(
        'anfeca-historial-acuse'
    );

    const dialogo = document.getElementById(
        'anfeca-dialogo-acuses'
    );

    const listado = document.getElementById(
        'anfeca-listado-acuses'
    );

    const estado = document.getElementById(
        'anfeca-estado-acuses'
    );

    const visor = document.getElementById(
        'anfeca-pdf-acuse'
    );

    if (!boton || !dialogo || !listado || !estado || !visor) {
        return;
    }

    let consulta = null;

    const agregarFila = (titulo, detalle, url, vigente) => {

        const fila = document.createElement('div');

        fila.style.cssText =
            'display:flex;align-items:center;justify-content:space-between;'
            + 'gap:12px;padding:10px 4px;border-bottom:1px solid #e2e8f0;';

        const informacion = document.createElement('div');

        const nombre = document.createElement('strong');

        nombre.textContent = titulo;

        informacion.append(nombre);

        if (vigente) {

            const marca = document.createElement('span');

            marca.textContent = ' · Vigente';
            marca.style.color = '#166534';

            informacion.append(marca);
        }

        const descripcion = document.createElement('div');

        descripcion.textContent = detalle;
        descripcion.style.color = '#64748b';
        descripcion.style.marginTop = '4px';

        informacion.append(descripcion);

        const ver = document.createElement('button');

        ver.type = 'button';
        ver.className = 'coord-boton secundario';
        ver.textContent = 'Ver PDF';

        ver.addEventListener('click', () => {

            const destino = new URL(
                url,
                window.location.href
            );

            if (destino.origin !== window.location.origin) {
                estado.textContent = 'Referencia no permitida.';
                return;
            }

            visor.src = destino.href;
            visor.hidden = false;
        });

        fila.append(informacion, ver);
        listado.append(fila);
    };

    boton.addEventListener('click', async () => {

        if (consulta) {
            consulta.abort();
        }

        consulta = new AbortController();

        const actual = consulta;

        listado.replaceChildren();
        visor.hidden = true;
        visor.removeAttribute('src');

        estado.textContent = 'Consultando historial…';

        if (!dialogo.open) {
            dialogo.showModal();
        }

        try {

            const respuesta = await fetch(
                boton.dataset.url,
                {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                    },
                    signal: actual.signal,
                }
            );

            if (!respuesta.ok) {
                throw new Error('Historial no disponible');
            }

            const historial = await respuesta.json();

            if (actual.signal.aborted) {
                return;
            }

            estado.textContent = historial.pendiente
                ? 'Existe una actualización pendiente del acuse.'
                : '';

            for (const version of historial.versiones) {

                const fecha = new Date(
                    version.fecha
                ).toLocaleString(
                    'es-MX',
                    {timeZone: 'America/Mexico_City'}
                );

                const responsable = version.actor === null
                    ? 'Generación del sistema'
                    : 'Usuario administrativo ID ' + version.actor;

                agregarFila(
                    'Versión ' + version.version,
                    fecha + ' · ' + version.motivo
                        + ' · ' + responsable,
                    version.url,
                    version.vigente
                );
            }

            if (historial.legado) {

                agregarFila(
                    'Acuse previo al versionado',
                    'Documento conservado sin modificar.',
                    historial.legado.url,
                    false
                );
            }

            if (
                !historial.versiones.length
                && !historial.legado
            ) {

                estado.textContent =
                    'Todavía no existen versiones almacenadas.';
            }

        } catch (error) {

            if (error.name !== 'AbortError') {

                estado.textContent =
                    'No fue posible consultar el historial.';
            }
        }
    });

    dialogo.querySelector(
        '[data-cerrar-acuses]'
    ).addEventListener(
        'click',
        () => dialogo.close()
    );

    dialogo.addEventListener('close', () => {

        if (consulta) {
            consulta.abort();
        }

        visor.removeAttribute('src');
        visor.hidden = true;
    });

})();
</script>
