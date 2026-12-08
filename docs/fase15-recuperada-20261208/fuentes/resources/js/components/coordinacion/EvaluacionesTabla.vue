<script setup>
import { reactive } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import ModalDialogo from '../compartidos/ModalDialogo.vue';

const { ocupado, mensaje, enviar } = useEnvioAdministrativo();
const confirmando = reactive({ fila: null });

function puedeGuardar(f) {
    return !f.evaluada
        && !f.inconsistente
        && !f.articulo_pendiente
        && (
            f.requiere_puntuacion === false
            || (
                f.requiere_puntuacion === true
                && f.captura !== ''
                && !error(f)
            )
        )
        && !ocupado.value;
}

async function guardar() {
    const f = confirmando.fila;

    if (!f || !puedeGuardar(f)) return;

    f.errorGuardado = '';

    try {
        const r = await enviar(f.urlGuardar, {
            puntuacion: f.requiere_puntuacion
                ? f.captura : null,
            confirmacion: true,
        });

        if (r?.ok) {
            const e = r.datos.evaluacion;

            f.evaluada = true;
            f.puntuacion = e.puntuacion;
            f.captura = e.puntuacion == null ? '' : String(e.puntuacion);

            confirmando.fila = null;

            window.location.reload();
        } else {
            f.errorGuardado =
                mensaje.value || 'No se pudo registrar la evaluacion.';
        }
    } catch {
        f.errorGuardado = 'No se pudo completar la solicitud.';
    } finally {
        confirmando.fila = null;
    }
}

const props = defineProps({
    filas: { type: Array, default: () => [] },
    minimo: { type: Number, default: 2000 },
});

const filas = reactive(props.filas.map(f => ({
    ...f,
    captura: f.puntuacion == null
        ? ''
        : String(f.puntuacion),
})));

function error(f) {
    if (f.captura === '') return '';

    if (!/^(0|[1-9][0-9]*)$/.test(f.captura)) {
        return 'Capture solamente numeros enteros.';
    }

    if (Number(f.captura) > 2147483647) {
        return 'Valor fuera de capacidad de almacenamiento.';
    }

    return '';
}

function resultado(f) {
    if (f.inconsistente || f.articulo_pendiente) {
        return 'Pendiente';
    }

    if (f.requiere_puntuacion === false) {
        return f.evaluada
            ? 'Pendiente de dictamen'
            : 'Pendiente';
    }

    if (f.captura === '' || error(f)) {
        return 'Pendiente';
    }

    return Number(f.captura) >= props.minimo
        ? 'Aprobado'
        : 'No aprobado';
}

function clase(f) {
    const r = resultado(f);

    if (r === 'Aprobado') return 'ev-aprobado';
    if (r === 'No aprobado') return 'ev-no-aprobado';

    return 'ev-pendiente';
}
</script>

<template>
    <div class="ev-scroll">
        <table class="ev-tabla">
            <thead>
                <tr>
                    <th>N&uacute;m.</th>
                    <th>Folio</th>
                    <th>Solicitante / Instituci&oacute;n</th>
                    <th>Tr&aacute;mite</th>
                    <th>Evaluaci&oacute;n</th>
                    <th>Resultado</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>
                <tr v-for="f in filas" :key="f.folio">
                    <td>{{ f.num }}</td>
                    <td>{{ f.folio }}</td>

                    <td>
                        <strong>{{ f.solicitante }}</strong>
                        <small>{{ f.institucion }}</small>
                    </td>

                    <td>
                        {{ f.tramite_texto }}

                        <small
                            v-if="f.articulo_pendiente"
                            class="ev-no-aprobado"
                        >
                            Inciso pendiente de precisar
                        </small>
                        <small>{{ f.area }}</small>
                    </td>

                    <td>
                        <span v-if="f.requiere_puntuacion === false">
                            No aplica
                        </span>

                        <strong v-else-if="f.evaluada">
                            {{ f.puntuacion ?? '-' }}
                        </strong>

                        <input
                            v-else
                            v-model="f.captura"
                            class="ev-entrada"
                            type="text"
                            inputmode="numeric"
                            autocomplete="off"
                            :disabled="!f.requiere_puntuacion || f.inconsistente || f.articulo_pendiente || ocupado"
                            :aria-label="'Puntos folio ' + f.folio"
                            placeholder="Puntos"
                        >

                        <small
                            v-if="error(f)"
                            class="ev-no-aprobado"
                            role="alert"
                        >
                            {{ error(f) }}
                        </small>
                    </td>

                    <td>
                        <span :class="clase(f)">
                            {{ resultado(f) }}
                        </span>
                    </td>

                    <td>
                        <a :href="f.urlExpediente">
                            Ver expediente
                        </a>

                        <button
                            v-if="!f.evaluada"
                            type="button"
                            class="ev-boton"
                            :disabled="!puedeGuardar(f)"
                            @click="confirmando.fila = f"
                        >
                            Guardar
                        </button>

                        <small v-if="f.inconsistente"
                            class="ev-no-aprobado">
                            Documentacion incompleta.
                        </small>

                        <small v-if="f.errorGuardado"
                            class="ev-no-aprobado"
                            role="alert">
                            {{ f.errorGuardado }}
                        </small>
                    </td>
                </tr>

                <tr v-if="!filas.length">
                    <td colspan="7">
                        No se encontraron expedientes completos.
                    </td>
                </tr>
            </tbody>
        </table>

        <ModalDialogo
            :abierto="confirmando.fila !== null"
            titulo="Confirmar evaluacion"
            :bloqueado="ocupado"
            @cerrar="confirmando.fila = null"
        >
            <template v-if="confirmando.fila">
                <p>
                    Folio: {{ confirmando.fila.folio }}
                </p>
                <p>
                    Puntuacion:
                    {{ confirmando.fila.requiere_puntuacion === false
                        ? 'No aplica'
                        : confirmando.fila.captura }}
                </p>
                <p>
                    Resultado:
                    {{ resultado(confirmando.fila) }}
                </p>
                <p>
                    Una vez registrada, la evaluacion
                    no podra editarse desde esta pantalla.
                </p>

                <button
                    type="button"
                    class="ev-boton"
                    :disabled="ocupado"
                    @click="guardar"
                >
                    Confirmar y guardar
                </button>

                <button
                    type="button"
                    :disabled="ocupado"
                    @click="confirmando.fila = null"
                >
                    Cancelar
                </button>
            </template>
        </ModalDialogo>
    </div>
</template>

<style scoped>
.ev-entrada {
    width: 95px;
    padding: 7px 9px;
    border: 1px solid #b7bec5;
    border-radius: 4px;
    text-align: center;
}

.ev-aprobado {
    color: #166534;
    font-weight: 600;
}

.ev-no-aprobado {
    color: #a51c30;
    font-weight: 600;
}

.ev-pendiente {
    color: #666;
}

.ev-boton:disabled {
    opacity: .5;
    cursor: not-allowed;
}
</style>
