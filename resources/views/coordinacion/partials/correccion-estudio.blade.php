@php
    $correccion = $edicionFormacion['correccion_estudio'] ?? [];
@endphp

@if (!empty($correccion['origen_actual']) || !empty($correccion['ultimo_actual']))
{{--
    OBS-106-010/011/012: corrección de estudio académico dentro de la ficha de Formación académica (sin ventana emergente ni
    botón independiente). La habilita el lápiz de la ficha; la lógica compartida vive en resources/js/coordinacion
    (panelEdicion.js y buscadorEstudios.js). Operación atómica en EdicionFormacionController::corregirEstudio.
--}}
<div class="coord-panel-edicion" data-panel-edicion="formacion_academica" id="admin009-estudios" hidden>
    <h3>Corrección de estudio académico</h3>
    <p class="coord-panel-ayuda">Elija el estudio correcto del catálogo institucional y adjunte el título y la cédula que lo acreditan.
        Se conservan los documentos anteriores y la fecha de autorización del solicitante.</p>

    <form method="POST" enctype="multipart/form-data" novalidate
          action="{{ route('coordinacion.solicitudes.formacion.actualizar', $solicitudId) }}"
          data-ajax-admin data-correccion-estudio
          data-mensaje-proceso="Validando la correspondencia académica…"
          data-catalogo='@json($correccion)'>
        @csrf
        <input type="hidden" name="operacion" value="corregir_estudio">
        <input type="hidden" name="token_estudio" data-ignorar-sucio>
        <input type="hidden" name="estudio" data-ignorar-sucio>

        <div class="rejilla">
            <label>Estudio que se corrige
                <select name="papel" data-papel>
                    @if (!empty($correccion['origen_actual']))<option value="origen">Estudios de origen</option>@endif
                    @if (!empty($correccion['ultimo_actual']))<option value="ultimo">Último grado</option>@endif
                </select>
            </label>
            <label>Nivel profesional <select data-nivel></select></label>
            <label>Área académica <select data-area></select></label>

            <div class="buscador ancho-completo">
                <label for="admin009-busqueda">Título profesional</label>
                <input id="admin009-busqueda" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false"
                       aria-controls="admin009-resultados" autocomplete="off" data-busqueda data-ignorar-sucio
                       placeholder="Escriba para buscar el título del catálogo">
                <ul id="admin009-resultados" role="listbox" class="buscador-resultados" data-resultados hidden></ul>
                <small data-detalle-estudio></small> <small data-estado-busqueda></small>
            </div>

            <label>Número de cédula profesional *
                <input type="text" name="cedula" required maxlength="20" pattern="[A-Za-z0-9]+" autocomplete="off">
            </label>
            <label>PDF del título *
                <input type="file" name="titulo_pdf" required accept=".pdf,application/pdf">
            </label>
            <label>PDF de la cédula *
                <input type="file" name="cedula_pdf" required accept=".pdf,application/pdf">
            </label>
            <label class="ancho-completo">Motivo de la corrección *
                <textarea name="motivo" maxlength="240" rows="2" required></textarea>
            </label>
        </div>

        <label class="confirmacion">
            <input type="checkbox" name="confirmacion" value="1" required>
            Confirmo que el título, la cédula y los documentos corresponden a la misma persona y estudio (PDF de máximo 5 MB).
        </label>

        <p class="coord-panel-mensaje" data-mensaje role="alert" aria-live="polite" hidden></p>
        <div class="coord-panel-acciones">
            <button type="submit" class="coord-boton pequeno" data-guardar>Guardar corrección</button>
        </div>
    </form>
</div>
@endif
