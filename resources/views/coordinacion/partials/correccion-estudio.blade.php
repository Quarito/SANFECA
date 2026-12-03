@php
    $correccion = $edicionFormacion['correccion_estudio'] ?? [];
@endphp

@if (!empty($correccion['origen_actual'])
    || !empty($correccion['ultimo_actual']))

<div id="admin009-estudios" style="margin-top:8px">

    <button type="button"
            class="coord-boton secundario pequeno"
            data-admin009-abrir>
        Corregir estudio académico
    </button>

    <dialog style="width:min(680px,94vw);
                   border:1px solid #bbb;
                   border-radius:8px;
                   padding:18px;
                   font-size:13px">

        <h3 style="margin-top:0;color:#a51c30">
            Corrección integral de estudio académico
        </h3>

        <p>
            Seleccione el estudio correcto y verifique la
            correspondencia del título y la cédula profesional.
        </p>

        <form method="POST"
              enctype="multipart/form-data"
              action="{{ route('coordinacion.solicitudes.formacion.actualizar', $solicitudId) }}">
            @csrf
            <input type="hidden" name="operacion" value="corregir_estudio">
            <input type="hidden" name="token_estudio">

        <div style="display:grid;
                    grid-template-columns:repeat(2,minmax(0,1fr));
                    gap:10px">

            <label>
                Estudio que se corrige

                <select name="papel" data-admin009-papel required>
                    @if (!empty($correccion['origen_actual']))
                        <option value="origen">
                            Estudios de origen
                        </option>
                    @endif

                    @if (!empty($correccion['ultimo_actual']))
                        <option value="ultimo">
                            Último grado
                        </option>
                    @endif
                </select>
            </label>

            <label>
                Nivel profesional
                <select data-admin009-nivel></select>
            </label>

            <label style="grid-column:1/-1">
                Área académica
                <select data-admin009-area></select>
            </label>

            <label style="grid-column:1/-1">
                Buscar título
                <input type="search"
                       data-admin009-busqueda
                       placeholder="Escriba el nombre del título">
            </label>

            <label style="grid-column:1/-1">
                Título profesional
                <select name="estudio" data-admin009-titulo required></select>
            </label>

            <label>
                Número de cédula
                <input type="text" name="cedula" required
                       maxlength="20"
                       pattern="[A-Za-z0-9]+"
                       autocomplete="off">
            </label>

            <label>
                PDF del título
                <input type="file" name="titulo_pdf" required
                       accept=".pdf,application/pdf">
            </label>

            <label>
                PDF de la cédula
                <input type="file" name="cedula_pdf" required
                       accept=".pdf,application/pdf">
            </label>

            <label style="grid-column:1/-1">
                Motivo de la corrección
                <textarea name="motivo" maxlength="240" rows="3" required></textarea>
            </label>

        </div>

        <p>PDF válidos de máximo 5 MB por archivo.</p>

        <label>
            <input type="checkbox"
                   name="confirmacion"
                   value="1"
                   required
                   style="display:inline;width:auto">
            Confirmo que el título, la cédula y los documentos
            corresponden a la misma persona y estudio.
        </label>

        <p data-admin009-mensaje role="alert" hidden></p>

        <div style="display:flex;justify-content:flex-end;gap:8px">
            <button type="button"
                    class="coord-boton secundario pequeno"
                    data-admin009-cerrar>
                Cancelar
            </button>

            <button type="submit"
                    class="coord-boton pequeno"
                    data-admin009-guardar>
                Guardar corrección
            </button>
        </div>

        </form>
    </dialog>

    <style>
        #admin009-estudios dialog label {
            display:block;
            font-size:13px;
        }

        #admin009-estudios dialog select,
        #admin009-estudios dialog input,
        #admin009-estudios dialog textarea {
            display:block;
            width:100%;
            box-sizing:border-box;
            margin-top:4px;
            padding:5px;
            font-size:13px;
            border:1px solid #aaa;
            border-radius:4px;
        }
    </style>

    <script>
    (() => {
        const raiz = document.getElementById('admin009-estudios');
        const dialogo = raiz.querySelector('dialog');

        const catalogo = @json($correccion);
        const form = dialogo.querySelector('form');
        const guardar = form.querySelector('[data-admin009-guardar]');
        const mensaje = form.querySelector('[data-admin009-mensaje]');
        let procesando = false;
        let guardado = false;

        const papel = raiz.querySelector('[data-admin009-papel]');
        const nivel = raiz.querySelector('[data-admin009-nivel]');
        const area = raiz.querySelector('[data-admin009-area]');
        const titulo = raiz.querySelector('[data-admin009-titulo]');
        const busqueda = raiz.querySelector('[data-admin009-busqueda]');

        const normalizar = valor => String(valor ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();

        const registros = () => catalogo[papel.value] || [];

        function opciones(select, valores, etiqueta) {
            select.replaceChildren();

            if (etiqueta) {
                select.add(new Option(etiqueta, ''));
            }

            valores.forEach(valor => {
                select.add(new Option(valor, valor));
            });
        }

        function cargarNiveles() {
            form.elements.token_estudio.value =
                catalogo['token_' + papel.value] || '';

            const niveles = [...new Set(
                registros().map(e => e.nivel)
            )];

            opciones(nivel, niveles);
            cargarAreas();
        }

        function cargarAreas() {
            const areas = [...new Set(
                registros()
                    .filter(e => e.nivel === nivel.value)
                    .map(e => e.area || 'Sin área asignada')
            )].sort();

            opciones(area, areas, 'Todas las áreas');
            cargarTitulos();
        }

        function cargarTitulos() {
            const seleccionado = titulo.value;
            const texto = normalizar(busqueda.value);

            titulo.replaceChildren();
            titulo.add(new Option('Seleccionar título', ''));

            registros()
                .filter(e => e.nivel === nivel.value)
                .filter(e => !area.value ||
                    (e.area || 'Sin área asignada') === area.value)
                .filter(e => normalizar(e.titulo).includes(texto))
                .forEach(e => {
                    titulo.add(
                        new Option(e.titulo, String(e.id))
                    );
                });

            if ([...titulo.options].some(
                o => o.value === seleccionado
            )) {
                titulo.value = seleccionado;
            }
        }

        papel.addEventListener('change', cargarNiveles);
        nivel.addEventListener('change', cargarAreas);
        area.addEventListener('change', cargarTitulos);
        busqueda.addEventListener('input', cargarTitulos);

        raiz.querySelector('[data-admin009-abrir]')
            .addEventListener('click', () => {
                if (guardado) {
                    window.location.reload();
                    return;
                }

                form.reset();
                mensaje.hidden = true;
                busqueda.value = '';
                cargarNiveles();
                dialogo.showModal();
            });

        raiz.querySelector('[data-admin009-cerrar]')
            .addEventListener('click', () => {
                if (!procesando) dialogo.close();
            });

        dialogo.addEventListener('cancel', e => {
            if (procesando) e.preventDefault();
        });

        form.addEventListener('submit', async e => {
            e.preventDefault();

            if (procesando || guardado || !form.reportValidity()) {
                return;
            }

            procesando = true;
            guardar.disabled = true;
            guardar.textContent = 'Guardando...';
            mensaje.hidden = true;

            try {
                const respuesta = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const tipo = respuesta.headers.get('content-type') || '';

                if (!tipo.includes('application/json')) {
                    throw new Error(
                        'Respuesta inesperada. Actualice el expediente.'
                    );
                }

                const datos = await respuesta.json();

                if (!respuesta.ok) {
                    throw new Error(
                        Object.values(datos.errors || {}).flat().join(' ')
                        || datos.message
                        || 'No fue posible guardar la corrección.'
                    );
                }

                guardado = true;
                mensaje.hidden = false;

                mensaje.textContent = datos.auditoria_registrada === false
                    ? 'Corrección guardada. Auditoría no confirmada.'
                    : 'Corrección guardada correctamente.';

                guardar.textContent = 'Guardado';

                const actualizar = document.createElement('button');
                actualizar.type = 'button';
                actualizar.textContent = 'Actualizar expediente';
                actualizar.className = 'coord-boton secundario pequeno';

                actualizar.addEventListener('click', () => {
                    window.location.reload();
                });

                guardar.after(actualizar);

            } catch (error) {
                mensaje.hidden = false;
                mensaje.textContent = error.message;
            } finally {
                procesando = false;

                if (!guardado) {
                    guardar.disabled = false;
                    guardar.textContent = 'Guardar corrección';
                }
            }
        });
    })();
    </script>

</div>

@endif
