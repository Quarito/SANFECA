@php
    $actual = \App\Http\Controllers\Coordinacion\EdicionPersonalController::valores($contacto);
    $refrendoProtegido = $detalle->tipo_tramite === 'refrendo';
    $errorPersonal = $errors->admin007->any();
@endphp

<style>
    #admin007-personal[hidden],
    #admin007-sepomex[hidden],
    #admin007-aviso[hidden] {
        display: none !important;
    }

    #admin007-personal {
        font-size: 13px;
        margin: 10px 0 14px;
    }

    #admin007-personal .admin007-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 12px;
    }

    #admin007-personal .admin007-completo {
        grid-column: 1 / -1;
    }

    #admin007-personal label {
        display: block;
        font-size: 13px;
        font-weight: 500;
        margin-bottom: 4px;
    }

    #admin007-personal input,
    #admin007-personal select {
        display: block;
        width: 100%;
        min-height: 36px;
        padding: 7px 9px;
        border: 1px solid #a5a5a5;
        border-radius: 5px;
        box-sizing: border-box;
        color: #202020;
        background: #fff;
        font-size: 14px;
    }

    #admin007-personal input:focus,
    #admin007-personal select:focus {
        outline: 2px solid #a51c30;
        outline-offset: 1px;
    }

    #admin007-personal input[readonly] {
        color: #555;
        background: #f2f2f2;
    }

    #admin007-personal .admin007-modificado input,
    #admin007-personal .admin007-modificado select {
        border: 2px solid #a51c30;
    }

    #admin007-personal .admin007-modificado label {
        color: #a51c30;
    }

    .coord-ficha-solicitante .admin007-acciones {
        display: flex;
        justify-content: flex-end;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        margin-top: 14px;
    }

    .coord-ficha-solicitante .admin007-acciones button {
        min-height: 36px;
        font-size: 13px;
    }

    #admin007-aviso {
        position: fixed;
        right: 22px;
        bottom: 22px;
        z-index: 1200;
        width: min(420px, calc(100vw - 44px));
        background: #fff;
        color: #222;
        border: 1px solid #d0d0d0;
        border-left: 5px solid #a51c30;
        padding: 16px;
        border-radius: 6px;
        box-shadow: 0 4px 18px #0002;
        font-size: 14px;
    }

    @media (max-width: 600px) {
        #admin007-personal .admin007-grid {
            grid-template-columns: 1fr;
        }
    }

    /* ADMIN-007.3: distribucion compacta */

    #admin007-personal {
        margin: 6px 0 8px;
    }

    #admin007-personal .admin007-grid {
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 6px 8px;
    }

    #admin007-personal [data-admin007-grupo] {
        grid-column: span 2;
        min-width: 0;
    }

    #admin007-personal label {
        font-size: 12px;
        margin-bottom: 2px;
        line-height: 1.25;
    }

    #admin007-personal label small {
        font-size: 10px;
    }

    #admin007-personal input,
    #admin007-personal select {
        height: 28px;
        min-height: 28px;
        padding: 3px 6px;
        font-size: 13px;
        border-radius: 4px;
    }

    #admin007-personal [data-admin007-grupo]:has(#admin007-curp),
    #admin007-personal [data-admin007-grupo]:has(#admin007-correo_electronico) {
        grid-column: span 4;
    }

    .coord-ficha-solicitante .admin007-acciones {
        margin-top: 8px;
        gap: 6px;
    }

    .coord-ficha-solicitante .admin007-acciones button {
        min-height: 30px;
        padding: 4px 10px;
        font-size: 12px;
    }

    #admin007-sepomex .admin007-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    @media (max-width: 1000px) {
        #admin007-personal [data-admin007-grupo] {
            grid-column: span 3;
        }

        #admin007-personal [data-admin007-grupo]:has(#admin007-curp),
        #admin007-personal [data-admin007-grupo]:has(#admin007-correo_electronico) {
            grid-column: span 6;
        }
    }

    @media (max-width: 600px) {
        #admin007-personal [data-admin007-grupo] {
            grid-column: 1 / -1;
        }

        #admin007-sepomex .admin007-grid {
            grid-template-columns: 1fr;
        }
    }


    #admin007-personal [data-admin007-grupo] label {
        min-height: 15px;
        display: flex;
        align-items: center;
        gap: 4px;
    }

    #admin007-personal [data-admin007-grupo] label svg {
        flex-shrink: 0;
    }

    .coord-ficha-solicitante .admin007-acciones[hidden] {
        display: none !important;
    }
</style>

@if (session('admin007_resultado'))
    <div id="admin007-aviso" role="status">

        <strong>{{ session('admin007_resultado.mensaje') }}</strong>

        @if (session('admin007_resultado.campos'))
            <p style="color:#a51c30;margin-top:8px">
                Campos actualizados:
                {{ implode(', ', session('admin007_resultado.campos')) }}.
            </p>
        @endif

        <button type="button"
                id="admin007-cerrar-aviso"
                class="coord-boton secundario">
            Cerrar
        </button>

    </div>
@endif

<form method="POST"
      id="admin007-personal"
      action="{{ route('coordinacion.solicitudes.personal.actualizar', $solicitudId) }}"
      @unless($errorPersonal) hidden @endunless>

    @csrf

    <input type="hidden"
           name="token"
           value="{{ \App\Http\Controllers\Coordinacion\EdicionPersonalController::token($contacto, $solicitudId) }}">

    @if ($errorPersonal)
        <div role="alert" style="color:#a51c30;margin-bottom:10px">
            @foreach (array_unique($errors->admin007->all()) as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <p style="margin:0 0 6px">
        Modifique los datos necesarios.
        En refrendos, la identidad corregida deberá
        corresponder al certificado anterior.
    </p>

    <div class="admin007-grid">

        @foreach ([
            'nombres' => ['Nombre(s)',150,true],
            'apellido_paterno' => ['Apellido paterno',60,false],
            'apellido_materno' => ['Apellido materno',60,false],
            'curp' => ['CURP',18,false],
            'rfc' => ['RFC',13,false],
            'genero' => ['Género',1,false],
            'correo_electronico' => ['Correo electrónico',150,true],
            'telefono_particular' => ['Teléfono de casa',10,false],
            'telefono_celular' => ['Teléfono celular',10,false],
            'calle' => ['Calle',170,true],
            'numero_exterior' => ['Número exterior',6,false],
            'numero_interior' => ['Número interior',4,false],
            'entidad_federativa' => ['Entidad federativa',85,true],
        ] as $campo => [$etiqueta,$maximo,$completo])

            @php
                $protegido = false;

                $valor = $errorPersonal
                    ? old('datos.'.$campo, $actual[$campo])
                    : $actual[$campo];
            @endphp

            <div class="{{ $completo ? 'admin007-completo' : '' }}"
                 data-admin007-grupo>

                <label for="admin007-{{ $campo }}">
                    {{ $etiqueta }}

                    @if ($protegido)
                        <svg width="11" height="11"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="#666"
                         stroke-width="1.8"
                         style="vertical-align:middle"
                         role="img"
                         aria-label="Solo consulta">
                        <title>Solo consulta</title>
                        <rect x="5" y="10" width="14" height="11" rx="2"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                    </svg>
                    @endif
                </label>

                @if ($campo === 'genero')

                    <select id="admin007-{{ $campo }}"
                            name="datos[{{ $campo }}]"
                            data-original="{{ $actual[$campo] }}">

                        <option value=""
                            @selected($valor === '')>
                            Sin especificar
                        </option>

                        <option value="F"
                            @selected($valor === 'F')>
                            Femenino
                        </option>

                        <option value="M"
                            @selected($valor === 'M')>
                            Masculino
                        </option>

                    </select>

                @else

                    <input id="admin007-{{ $campo }}"
                           name="datos[{{ $campo }}]"
                           value="{{ $protegido ? $actual[$campo] : $valor }}"
                           data-original="{{ $actual[$campo] }}"
                           maxlength="{{ $maximo }}"
                           type="{{ $campo === 'correo_electronico' ? 'email' : 'text' }}"
                           @if (str_starts_with($campo,'telefono_'))
                               inputmode="numeric"
                           @endif
                           @readonly($protegido)>

                @endif

            </div>

        @endforeach

    </div>

    <fieldset id="admin007-sepomex"
              hidden disabled
              style="border:1px solid #ddd;padding:12px;margin-top:12px">

        <legend>Validar domicilio corregido</legend>

        <div class="admin007-grid">

            @foreach ([
                'codigo_postal' => ['Código postal',5],
                'municipio' => ['Alcaldía o municipio',150],
                'colonia' => ['Colonia',150],
            ] as $campo => [$etiqueta,$maximo])

                <div>

                    <label for="admin007-{{ $campo }}">
                        {{ $etiqueta }}
                    </label>

                    <input id="admin007-{{ $campo }}"
                           name="{{ $campo }}"
                           value="{{ $errorPersonal ? old($campo) : '' }}"
                           maxlength="{{ $maximo }}"
                           required>

                </div>

            @endforeach

        </div>

        <p style="font-size:12px;margin-top:8px">
            Estos datos permiten validar el domicilio mediante SEPOMEX.
        </p>

    </fieldset>

    <div class="admin007-acciones">

        <span id="admin007-contador"
              role="status"
              style="color:#a51c30;margin-right:auto">
            Sin cambios
        </span>

        <button type="button"
                id="admin007-cancelar"
                class="coord-boton secundario">
            Cancelar
        </button>

        <button type="submit"
                id="admin007-guardar"
                class="coord-boton"
                disabled>
            Guardar cambios
        </button>

    </div>

</form>

<script>
(() => {

    const aviso = document.getElementById('admin007-aviso');
    const cerrarAviso = document.getElementById('admin007-cerrar-aviso');

    cerrarAviso?.addEventListener('click', () => {
        aviso.hidden = true;
    });

    const form = document.getElementById('admin007-personal');

    const lapiz = document.querySelector(
        '[data-seccion="datos_personales"]'
    );

    if (!form || !lapiz) return;

    const ficha = form.closest('.coord-ficha-solicitante');

    const lectura = ficha.querySelectorAll(
        '[data-admin007-lectura]'
    );

    const datosLectura = ficha.querySelector('.coord-datos');

    if (datosLectura) {
        ficha.insertBefore(form, datosLectura);
    }

    const campos = Array.from(
        form.querySelectorAll('[data-original]')
    );

    const domicilio = [
        'admin007-calle',
        'admin007-numero_exterior',
        'admin007-numero_interior',
        'admin007-entidad_federativa'
    ];

    const sepomex = document.getElementById('admin007-sepomex');
    const guardar = document.getElementById('admin007-guardar');
    const cancelar = document.getElementById('admin007-cancelar');
    const contador = document.getElementById('admin007-contador');

    const acciones = form.querySelector('.admin007-acciones');

    if (acciones) {

        acciones.querySelectorAll('button').forEach(boton => {
            boton.setAttribute('form', form.id);
        });

        ficha.appendChild(acciones);
    }

    function actualizarEstado() {

        let cantidad = 0;
        let cambioDomicilio = false;

        campos.forEach(campo => {

            const cambio =
                !campo.readOnly &&
                campo.value !== campo.dataset.original;

            campo.closest('[data-admin007-grupo]')
                .classList.toggle('admin007-modificado', cambio);

            if (cambio) {
                cantidad++;

                if (domicilio.includes(campo.id)) {
                    cambioDomicilio = true;
                }
            }

        });

        sepomex.hidden = !cambioDomicilio;
        sepomex.disabled = !cambioDomicilio;

        contador.textContent = cantidad === 0
            ? 'Sin cambios'
            : cantidad === 1
                ? '1 campo modificado'
                : cantidad + ' campos modificados';

        guardar.disabled = cantidad === 0;
    }

    function mostrarEdicion(activo) {

        form.hidden = !activo;

        if (acciones) acciones.hidden = !activo;

        lectura.forEach(elemento => {

            elemento.style.display = activo ? 'none' : '';

        });

        lapiz.setAttribute(
            'aria-expanded',
            String(activo)
        );

        if (activo) actualizarEstado();
    }

    function restaurar() {

        campos.forEach(campo => {
            campo.value = campo.dataset.original;
        });

        sepomex.querySelectorAll('input').forEach(campo => {
            campo.value = '';
        });

        actualizarEstado();
        mostrarEdicion(false);
    }

    lapiz.disabled = false;

    lapiz.addEventListener('click', () => {

        if (form.hidden) {
            mostrarEdicion(true);
        } else {
            restaurar();
        }

    });

    form.addEventListener('input', actualizarEstado);
    form.addEventListener('change', actualizarEstado);

    cancelar.addEventListener('click', restaurar);

    form.addEventListener('submit', () => {
        guardar.disabled = true;
        guardar.textContent = 'Guardando...';
    });

    mostrarEdicion(!form.hidden);

})();
</script>
