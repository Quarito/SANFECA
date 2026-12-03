<script setup>
/**
 * Revision documental sobre los estados institucionales.
 *
 * Conserva el visor existente. El resultado se registra
 * mediante el identificador del documento, su version
 * y el ultimo evento confirmado por Laravel.
 */
import { computed, ref, watch } from 'vue';

const props = defineProps({
    urlBase: { type: String, required: true },
    campo: { type: String, required: true },
    detalle: { type: Object, required: true }
});

const emit = defineEmits([
    'sucio', 'guardado', 'actualizar'
]);

const resultado = ref(null);
const observacion = ref('');
const enviando = ref(false);
const error = ref('');
const conflicto = ref(false);

const actual = computed(() => props.detalle.actual);

const opciones = [
    { id: 3, etiqueta: 'Validado' },
    { id: 2, etiqueta: 'Rechazado' }
];

const exigeObservacion = computed(() =>
    resultado.value === 2 ||
    (
        actual.value.estado_id !== 1 &&
        resultado.value !== null &&
        resultado.value !== actual.value.estado_id
    )
);

const sucio = computed(() =>
    resultado.value !== null ||
    observacion.value.trim() !== '' ||
    enviando.value
);

watch(sucio, valor => emit('sucio', valor), {
    immediate: true
});

watch(() => props.detalle, () => {
    resultado.value = null;
    observacion.value = '';
    error.value = '';
    conflicto.value = false;
});

function claseEstado(id) {
    return ({
        1: 'por_revisar',
        2: 'no_valido',
        3: 'validado'
    })[id] ?? 'por_revisar';
}

function etiquetaEstado(id) {
    return ({
        1: 'Por revisar',
        2: 'Rechazado',
        3: 'Validado'
    })[id] ?? 'No disponible';
}

async function registrar() {
    if (enviando.value || conflicto.value) return;

    error.value = '';

    if (![2, 3].includes(resultado.value)) {
        error.value = 'Seleccione un resultado.';
        return;
    }

    if (
        exigeObservacion.value &&
        !observacion.value.trim()
    ) {
        error.value = 'Indique el motivo u observación.';
        return;
    }

    enviando.value = true;

    try {
        const respuesta = await fetch(
            `${props.urlBase}/${props.campo}/revisiones`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector(
                        'meta[name="csrf-token"]'
                    )?.getAttribute('content') ?? ''
                },
                body: JSON.stringify({
                    estado_id: resultado.value,
                    observacion: observacion.value.trim(),
                    token: actual.value.version.token,
                    ultimo_evento: actual.value.ultimo_evento
                })
            }
        );

        const datos = await respuesta.json()
            .catch(() => ({}));

        if (
            respuesta.ok &&
            datos.actual &&
            datos.actual.estado_id === resultado.value
        ) {
            resultado.value = null;
            observacion.value = '';
            enviando.value = false;
            emit('sucio', false);
            emit('guardado', datos);
            return;
        }

        if (respuesta.status === 409) {
            conflicto.value = true;
            error.value = datos.message ??
                'La información cambió. Actualice los datos.';
        } else if (respuesta.status === 419) {
            error.value =
                'La sesión expiró. Inicie sesión nuevamente.';
        } else if (respuesta.status === 422) {
            error.value = Object.values(datos.errors ?? {})
                .flat().join(' ') ||
                'Revise la información capturada.';
        } else if ([401, 403, 404].includes(respuesta.status)) {
            error.value =
                'La operación no está disponible o no está autorizada.';
        } else {
            error.value =
                'No fue posible confirmar el registro.';
        }
    } catch {
        conflicto.value = true;
        error.value =
            'No se pudo confirmar la respuesta del servidor. Actualice los datos antes de reintentar.';
    } finally {
        enviando.value = false;
    }
}
</script>

<template>
    <div class="rev-panel">
        <h3 class="rev-titulo">Revisión documental</h3>

        <dl class="rev-version">
            <div>
                <dt>Archivo</dt>
                <dd>{{ actual.version.archivo }}</dd>
            </div>
            <div>
            </div>
            <div>
                <dt>Resultado actual</dt>
                <dd>
                    <span class="coord-insignia rev"
                          :class="`rev-${claseEstado(actual.estado_id)}`">
                        {{ etiquetaEstado(actual.estado_id) }}
                    </span>
                </dd>
            </div>
        </dl>

        <fieldset class="rev-opciones" :disabled="enviando || conflicto">
            <legend>Resultado de revisión</legend>

            <label v-for="opcion in opciones" :key="opcion.id">
                <input type="radio"
                       v-model="resultado"
                       :name="`resultado-${campo}`"
                       :value="opcion.id">
                {{ opcion.etiqueta }}
            </label>
        </fieldset>

        <label class="rev-campo">
            <span>
                Observaciones
                {{ exigeObservacion ? '(obligatorias)' : '(opcionales)' }}
            </span>

            <textarea v-model="observacion"
                      rows="3"
                      maxlength="300"
                      :disabled="enviando || conflicto"></textarea>

            <small class="rev-contador">
                {{ observacion.length }} / 300
            </small>
        </label>

        <p v-if="error"
           class="anfeca-aviso anfeca-aviso--error rev-aviso"
           role="alert">
            {{ error }}
        </p>

        <div class="rev-acciones">
            <button v-if="conflicto"
                    type="button"
                    class="coord-boton secundario pequeno"
                    @click="emit('actualizar')">
                Actualizar datos
            </button>

            <button type="button"
                    class="coord-boton"
                    :disabled="enviando || conflicto"
                    @click="registrar">
                {{ enviando ? 'Guardando…' : 'Guardar revisión' }}
            </button>
        </div>

        <details class="rev-historial">
            <summary>
                Historial documental ({{ detalle.historial.length }})
            </summary>

            <div class="coord-tabla-contenedor">
                <table class="coord-tabla">
                    <thead>
                        <tr>
                            <th scope="col">Fecha y hora</th>
                            <th scope="col">Estado</th>
                            <th scope="col">Observación</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="h in detalle.historial" :key="h.id">
                            <td>{{ h.fecha }} {{ h.hora }}</td>
                            <td>{{ h.estado }}</td>
                            <td>{{ h.observacion || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="rev-sub">
                El modelo institucional conserva los estados y sus fechas,
                pero no identifica al revisor de cada evento.
            </p>
        </details>
    </div>
</template>

<style scoped>
.rev-panel { font-size: 13px; }
.rev-titulo { margin: 0 0 8px; font-size: 14px; color: #bd151a; }
.rev-sub { margin: 0; font-size: 12.5px; color: #66717d; }
.rev-version { display: grid; grid-template-columns: max-content 1fr; gap: 3px 10px; margin: 0 0 8px; font-size: 12.5px; }
.rev-version div { display: contents; }
.rev-version dt { color: #66717d; }
.rev-version dd { margin: 0; color: #26313c; word-break: break-word; }
.rev-quien { display: block; color: #66717d; }
.rev-sin-archivo { margin: 0 0 8px; padding: 6px 8px; border-radius: 6px; background: #fff4e0; border: 1px solid #e8c27a; color: #6b4a00; font-size: 12px; }
.rev-opciones { border: 1px solid #e6d8da; border-radius: 8px; padding: 6px 10px; margin: 0 0 6px; display: flex; flex-wrap: wrap; gap: 4px 14px; }
.rev-opciones legend { font-size: 12px; color: #66717d; padding: 0 4px; }
.rev-opciones label { display: inline-flex; gap: 6px; align-items: center; }
.rev-opciones label.inhabilitado { color: #9a9a9a; }
.rev-campo { display: flex; flex-direction: column; gap: 3px; margin-top: 6px; font-size: 12.5px; color: #66717d; }
.rev-campo textarea { font: inherit; font-size: 13px; padding: 6px 8px; border: 1px solid #d6cfcf; border-radius: 6px; resize: vertical; color: #26313c; }
.rev-contador { align-self: flex-end; font-size: 11px; }
.rev-error-campo { margin: 3px 0 0; font-size: 12px; color: #8a1c2b; }
.rev-aviso { margin: 10px 0 0; padding: 8px 10px; font-size: 12.5px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.rev-acciones { display: flex; justify-content: flex-end; gap: 8px; margin: 10px 0; }
.rev-historial { margin-top: 6px; font-size: 12.5px; }
.rev-historial summary { cursor: pointer; color: #bd2434; font-weight: 600; margin-bottom: 6px; }
.rev-motivo { display: block; color: #66717d; }
</style>
