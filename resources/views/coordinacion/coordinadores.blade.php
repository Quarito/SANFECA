@extends('coordinacion.layout')

@section('contenido')

<style>
    .coord028 {
        font-size: 13px;
    }

    .coord028-resumen {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 10px;
        margin-bottom: 14px;
    }

    .coord028-tarjeta {
        border: 1px solid #ddd;
        border-radius: 6px;
        padding: 12px;
        background: #fff;
    }

    .coord028-numero {
        font-size: 25px;
        color: #315b7d;
        font-weight: 600;
    }

    .coord028-tabla {
        width: 100%;
        border-collapse: collapse;
    }

    .coord028-tabla th,
    .coord028-tabla td {
        border-bottom: 1px solid #ddd;
        padding: 9px;
        text-align: left;
    }

    .coord028-tabla th {
        background: #edf3f9;
    }

    .coord028-busqueda {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin: 12px 0;
    }

    .coord028-busqueda input {
        min-width: 180px;
        padding: 6px 8px;
        font-size: 13px;
    }
</style>

<section class="coord028">

    <h2 style="color:#a51c30">
        Coordinadores de zona
    </h2>

    <p>Administración de cuentas y alcance regional.</p>

    <div class="coord028-resumen">

        <div class="coord028-tarjeta">
            <div>Zonas oficiales</div>
            <div class="coord028-numero">
                {{ count($zonasOficiales) }}
            </div>
        </div>

        <div class="coord028-tarjeta">
            <div>Cuentas de coordinación registradas</div>
            <div class="coord028-numero">{{ $total }}</div>
        </div>

    </div>

    <form method="GET" class="coord028-busqueda">

        <input type="search"
               name="buscar"
               maxlength="150"
               value="{{ $busqueda }}"
               aria-label="Buscar coordinador"
               placeholder="Nombre o correo electrónico">

        <button type="submit" class="coord-boton">
            Buscar
        </button>

        <a href="{{ route('coordinacion.coordinadores') }}"
           class="coord-boton secundario">
            Limpiar
        </a>

    </form>

    <div style="overflow-x:auto">

        <table class="coord028-tabla">

            <thead>
                <tr>
                    <th>Núm.</th>
                    <th>Nombre completo</th>
                    <th>Correo electrónico</th>
                    <th>Estado de cuenta</th>
                    <th>Alcance regional</th>
<th>Acciones</th>
                </tr>
            </thead>

            <tbody>

            @forelse ($coordinadores as $c)

                <tr>
                    <td>
                        {{ $coordinadores->firstItem() + $loop->index }}
                    </td>

                    <td>
                        {{ trim(implode(' ', [
                            $c->nombre,
                            $c->paterno,
                            $c->materno
                        ])) }}
                    </td>

                    <td>{{ $c->correo }}</td>

                    <td>
                        @if ($estadoActivo !== null
                            && (string) $c->estado ===
                               (string) $estadoActivo)
                            Activa
                        @else
                            {{ $c->estado }}
                        @endif
                    </td>

                    <td>
        @php
            $region = $resolucionZonas->deInstitucion(
                $c->institucion !== null
                    ? (int) $c->institucion : null
            );
        @endphp

        @if ($region->clasificada() && empty($region->advertencias))
            {{ $region->etiqueta }}
        @else
            Sin asignación regional válida
        @endif
    </td>
                    <td>
                        <button type="button"
                                class="coord-boton secundario"
                                data-coord-administrar
                                data-url="{{ route('coordinacion.coordinadores.administrar', $c->id) }}"
                                data-nombre="{{ $c->nombre }}"
                                data-paterno="{{ $c->paterno }}"
                                data-materno="{{ $c->materno }}"
                                data-correo="{{ $c->correo }}"
                                data-zona="{{ $region->numero }}"
                                data-institucion="{{ $c->institucion }}"
                                data-estado="{{ $c->estado }}">
                            Administrar
                        </button>
                    </td>
                </tr>

            @empty

                <tr>
                    <td colspan="6">
                        No se encontraron coordinadores registrados.
                    </td>
                </tr>

            @endforelse

            </tbody>

        </table>

    </div>

    <div style="margin-top:12px">
        {{ $coordinadores->links() }}
    </div>

    <button type="button"
            class="coord-boton"
            id="coord028-abrir">
        + Registrar coordinador
    </button>

    <dialog id="coord028-alta"
            style="width:min(780px,94vw);
                   padding:18px;border:1px solid #bbb;
                   border-radius:8px">

        <h3 style="color:#a51c30;margin-top:0">
            Registrar coordinador de zona
        </h3>

        <form method="POST"
              action="{{ route('coordinacion.coordinadores.registrar') }}"
              id="coord028-formulario">

            @csrf

            <div class="coord028-campos">

                @foreach ([
                    'nombre' => 'Nombre(s)',
                    'paterno' => 'Apellido paterno',
                    'materno' => 'Apellido materno',
                    'curp' => 'CURP',
                    'rfc' => 'RFC',
                    'telefono' => 'Teléfono celular',
                    'correo' => 'Correo electrónico',
                ] as $campo => $etiqueta)

                    <label>
                        {{ $etiqueta }}

                        <input
                            name="{{ $campo }}"
                            type="{{ $campo === 'correo' ? 'email' : 'text' }}"
                            @required(!in_array($campo, ['materno','telefono']))
                            maxlength="{{ [
                                'curp'=>18,
                                'rfc'=>13,
                                'telefono'=>10,
                                'paterno'=>60,
                                'materno'=>60,
                            ][$campo] ?? 150 }}"
                            autocomplete="off">
                    </label>

                @endforeach

                <label>
                    Zona asignada

                    <select name="zona" required>
                        <option value="">Seleccionar</option>

                        @foreach ($zonasOficiales as $n => $z)
                            <option value="{{ $n }}">
                                Zona {{ $n }} - {{ $z['nombre'] }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label style="grid-column:1/-1">
                    Institución de adscripción

                    <select name="institucion" required>
                        <option value="">
                            Seleccione primero la zona
                        </option>
                    </select>
                </label>

                <label>
                    Rol

                    <input value="Coordinador" readonly>
                </label>

                <label>
                    Contraseña inicial

                    <input value="Generación automática" readonly>
                </label>

            </div>

            <p>
                La cuenta tendrá acceso regional únicamente
                cuando disponga de los privilegios autorizados.
            </p>

            <label>
                <input type="checkbox"
                       name="confirmacion"
                       value="1"
                       required>

                Confirmo la identidad y adscripción
                institucional del coordinador.
            </label>

            <p id="coord028-mensaje" role="alert"></p>

            <div id="coord028-credenciales" hidden>

                <h4>Credenciales generadas</h4>

                <p>
                    Entregue esta contraseña por un medio seguro.
                    No volverá a mostrarse.
                </p>

                <label>
                    Usuario
                    <input id="coord028-usuario" readonly>
                </label>

                <label>
                    Contraseña inicial
                    <input id="coord028-password"
                           readonly autocomplete="off">
                </label>

            </div>

            <div style="display:flex;justify-content:flex-end;
                        gap:8px;margin-top:12px">

                <button type="button"
                        class="coord-boton secundario"
                        id="coord028-cerrar">
                    Cancelar
                </button>

                <button type="submit"
                        class="coord-boton"
                        id="coord028-guardar">
                    Registrar coordinador
                </button>

            </div>

        </form>

    </dialog>

    <style>
        .coord028-campos {
            display:grid;
            grid-template-columns:repeat(3,minmax(0,1fr));
            gap:10px;
        }

        .coord028-campos input,
        .coord028-campos select,
        #coord028-credenciales input {
            display:block;
            width:100%;
            box-sizing:border-box;
            margin-top:4px;
            padding:6px;
            font-size:13px;
            border:1px solid #aaa;
            border-radius:4px;
        }

        @media(max-width:650px) {
            .coord028-campos {
                grid-template-columns:1fr;
            }
        }
    </style>

    <script>
    (() => {
        const dialogo = document.getElementById('coord028-alta');
        const form = document.getElementById('coord028-formulario');
        const guardar = document.getElementById('coord028-guardar');
        const cerrar = document.getElementById('coord028-cerrar');
        const mensaje = document.getElementById('coord028-mensaje');
        const credenciales = document.getElementById('coord028-credenciales');
        const instituciones = @json($instituciones);

        let procesando = false;
        let registrado = false;

        form.elements.zona.addEventListener('change', () => {
            const destino = form.elements.institucion;

            destino.replaceChildren(
                new Option('Seleccionar institución', '')
            );

            instituciones
                .filter(i =>
                    Number(i.zona) === Number(form.elements.zona.value)
                )
                .forEach(i => {
                    destino.add(
                        new Option(i.nombre, String(i.id))
                    );
                });
        });

        document.getElementById('coord028-abrir')
            .addEventListener('click', () => {
                if (registrado) {
                    window.location.reload();
                    return;
                }

                form.reset();
                mensaje.textContent = '';
                credenciales.hidden = true;
                dialogo.showModal();
            });

        cerrar.addEventListener('click', () => {
            if (procesando) return;

            if (registrado) {
                document.getElementById('coord028-password').value = '';
                window.location.reload();
                return;
            }

            dialogo.close();
        });

        dialogo.addEventListener('cancel', e => {
            if (procesando || registrado) {
                e.preventDefault();
            }
        });

        form.addEventListener('submit', async e => {
            e.preventDefault();

            if (procesando || registrado || !form.reportValidity()) {
                return;
            }

            procesando = true;
            guardar.disabled = true;
            mensaje.textContent = 'Registrando...';

            try {
                const respuesta = await fetch(form.action, {
                    method:'POST',
                    body:new FormData(form),
                    credentials:'same-origin',
                    headers:{
                        'Accept':'application/json',
                        'X-Requested-With':'XMLHttpRequest'
                    }
                });

                const datos = await respuesta.json();

                if (!respuesta.ok) {
                    throw new Error(
                        Object.values(datos.errors || {}).flat().join(' ')
                        || datos.message
                        || 'No fue posible registrar la cuenta.'
                    );
                }

                registrado = true;

                document.getElementById('coord028-usuario').value =
                    datos.correo;

                document.getElementById('coord028-password').value =
                    datos.contrasena;

                credenciales.hidden = false;

                mensaje.textContent =
                    'Coordinador registrado. Resguarde las credenciales.';

                cerrar.textContent = 'Finalizar';
                guardar.hidden = true;

            } catch(error) {
                mensaje.textContent = error.message;
            } finally {
                procesando = false;

                if (!registrado) {
                    guardar.disabled = false;
                }
            }
        });
    })();
    </script>


<dialog id="coord028-administracion"
        style="width:min(680px,94vw);
               padding:18px;border:1px solid #bbb;
               border-radius:8px">

    <h3 style="color:#a51c30">
        Administrar coordinador
    </h3>

    <p id="coord028-cuenta"></p>

    <form id="coord028-admin-form" method="POST">
        @csrf

        <label>
            Operación
            <select name="operacion" required>
                <option value="editar">
                    Editar datos y adscripción
                </option>
                <option value="restablecer">
                    Restablecer contraseña
                </option>
                <option value="desactivar">
                    Desactivar cuenta
                </option>
                <option value="activar">
                    Activar cuenta
                </option>
            </select>
        </label>

        <fieldset id="coord028-admin-datos"
                  style="border:0;padding:10px 0">

            <div class="coord028-campos">

                <label>Nombre(s)
                    <input name="nombre" maxlength="150">
                </label>

                <label>Apellido paterno
                    <input name="paterno" maxlength="60">
                </label>

                <label>Apellido materno
                    <input name="materno" maxlength="60">
                </label>

                <label>Zona
                    <select name="zona">
                        <option value="">Seleccionar</option>

                        @foreach ($zonasOficiales as $n => $z)
                            <option value="{{ $n }}">
                                Zona {{ $n }} - {{ $z['nombre'] }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label style="grid-column:1/-1">
                    Institución
                    <select name="institucion"></select>
                </label>

            </div>
        </fieldset>

        <label>
            Motivo de la operación

            <textarea name="motivo"
                      minlength="10"
                      maxlength="240"
                      rows="3"
                      required
                      style="width:100%;box-sizing:border-box">
            </textarea>
        </label>

        <p>
            <label>
                <input type="checkbox"
                       name="confirmacion"
                       value="1"
                       required>
                Confirmo la operación administrativa.
            </label>
        </p>

        <p id="coord028-admin-mensaje" role="alert"></p>

        <div id="coord028-admin-credenciales" hidden>
            <p>
                Nueva contraseña. Entregar por un medio seguro.
                No volverá a mostrarse.
            </p>

            <input id="coord028-admin-password"
                   readonly autocomplete="off"
                   style="width:100%">
        </div>

        <div style="display:flex;justify-content:flex-end;
                    gap:8px;margin-top:12px">

            <button type="button"
                    class="coord-boton secundario"
                    id="coord028-admin-cerrar">
                Cancelar
            </button>

            <button type="submit"
                    class="coord-boton"
                    id="coord028-admin-guardar">
                Confirmar operación
            </button>

        </div>
    </form>
</dialog>

<script>
(() => {
    const dialogo = document.getElementById(
        'coord028-administracion'
    );

    const form = document.getElementById(
        'coord028-admin-form'
    );

    const campos = document.getElementById(
        'coord028-admin-datos'
    );

    const mensaje = document.getElementById(
        'coord028-admin-mensaje'
    );

    const guardar = document.getElementById(
        'coord028-admin-guardar'
    );

    const cerrar = document.getElementById(
        'coord028-admin-cerrar'
    );

    const password = document.getElementById(
        'coord028-admin-password'
    );

    const credenciales = document.getElementById(
        'coord028-admin-credenciales'
    );

    const instituciones = @json($instituciones);
    const activo = @json($estadoActivo);
    const inactivo = @json(config('anfeca_8088.estatus_usuario.INACTIVO'));

    let estado = '';
    let ocupado = false;
    let terminado = false;

    function cargarInstituciones(seleccionada = '') {
        const lista = form.elements.institucion;

        lista.replaceChildren(
            new Option('Seleccionar institución', '')
        );

        instituciones
            .filter(i =>
                Number(i.zona) === Number(form.elements.zona.value)
            )
            .forEach(i =>
                lista.add(new Option(i.nombre, String(i.id)))
            );

        lista.value = String(seleccionada);
    }

    function actualizarOperacion() {
        const editar = form.elements.operacion.value === 'editar';

        campos.hidden = !editar;
        campos.disabled = !editar;

        ['nombre','paterno','zona','institucion']
            .forEach(n => form.elements[n].required = editar);
    }

    document.querySelectorAll('[data-coord-administrar]')
        .forEach(b => b.addEventListener('click', () => {

            form.reset();

            form.action = b.dataset.url;
            estado = b.dataset.estado;

            form.elements.nombre.value = b.dataset.nombre;
            form.elements.paterno.value = b.dataset.paterno;
            form.elements.materno.value = b.dataset.materno;
            form.elements.zona.value = b.dataset.zona;

            cargarInstituciones(b.dataset.institucion);

            Array.from(form.elements.operacion.options)
                .forEach(o => {
                    o.disabled =
                        (['restablecer','desactivar'].includes(o.value)
                            && estado !== activo)
                        || (o.value === 'activar'
                            && estado !== inactivo);
                });

            document.getElementById(
                'coord028-cuenta'
            ).textContent = b.dataset.correo;

            mensaje.textContent = '';
            password.value = '';
            credenciales.hidden = true;

            actualizarOperacion();
            dialogo.showModal();
        }));

    form.elements.zona.addEventListener(
        'change', () => cargarInstituciones()
    );

    form.elements.operacion.addEventListener(
        'change', actualizarOperacion
    );

    cerrar.addEventListener('click', () => {
        if (ocupado) return;

        password.value = '';

        if (terminado) {
            location.reload();
        } else {
            dialogo.close();
        }
    });

    dialogo.addEventListener('cancel', e => {
        if (ocupado || terminado) e.preventDefault();
    });

    form.addEventListener('submit', async e => {
        e.preventDefault();

        if (ocupado || terminado || !form.reportValidity()) {
            return;
        }

        if (!confirm(
            '¿Confirma la operación seleccionada?'
        )) return;

        ocupado = true;
        guardar.disabled = true;

        mensaje.textContent = 'Procesando...';

        try {
            const respuesta = await fetch(form.action, {
                method:'POST',
                body:new FormData(form),
                credentials:'same-origin',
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
                    || 'Operación no realizada.'
                );
            }

            terminado = true;

            mensaje.textContent =
                'Operación realizada correctamente.';

            if (datos.contrasena) {
                password.value = datos.contrasena;
                credenciales.hidden = false;
            }

            cerrar.textContent = 'Finalizar';
            guardar.hidden = true;

        } catch(error) {
            mensaje.textContent = error.message;
        } finally {
            ocupado = false;
            if (!terminado) guardar.disabled = false;
        }
    });
})();
</script>

</section>

@endsection
