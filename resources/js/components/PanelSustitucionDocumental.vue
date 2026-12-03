<script setup>
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    titulo: String,
    campo: String,
    urlRevision: String,
    urlSustitucion: String
});

const emit = defineEmits([
    'cancelar', 'guardado', 'ocupado', 'sucio'
]);

const actual = ref(null);
const archivo = ref(null);
const motivo = ref('');
const cargando = ref(true);
const enviando = ref(false);
const conflicto = ref(false);
const error = ref('');

const ocupado = computed(() =>
    cargando.value || enviando.value
);

const sucio = computed(() =>
    archivo.value !== null ||
    motivo.value.trim() !== '' ||
    enviando.value
);

const puedeGuardar = computed(() =>
    !ocupado.value &&
    !conflicto.value &&
    actual.value !== null &&
    archivo.value !== null &&
    motivo.value.trim().length > 0 &&
    motivo.value.trim().length <= 240
);

watch(ocupado, v => emit('ocupado', v), {
    immediate: true
});

watch(sucio, v => emit('sucio', v), {
    immediate: true
});

onMounted(async () => {
    try {
        const r = await fetch(props.urlRevision, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        if (!r.ok) throw new Error(
            'Documento no disponible para sustitución.'
        );

        const datos = await r.json();
        const a = datos.actual;

        if (
            !a ||
            a.version?.estado !== 'cargado' ||
            !/^[a-f0-9]{64}$/.test(a.version?.token ?? '') ||
            !Number.isInteger(Number(a.ultimo_evento)) ||
            Number(a.ultimo_evento) < 1 ||
            Number(a.documentacion_id) < 1
        ) {
            throw new Error(
                'No se pudo identificar la versión vigente.'
            );
        }

        actual.value = a;

    } catch (e) {
        conflicto.value = true;
        error.value = e.message;

    } finally {
        cargando.value = false;
    }
});

function seleccionar(e) {
    error.value = '';
    archivo.value = null;

    const f = e.target.files?.[0];

    if (!f) return;

    if (
        !/\.pdf$/i.test(f.name) ||
        f.size <= 0 ||
        f.size > 5 * 1024 * 1024
    ) {
        e.target.value = '';
        error.value = 'Seleccione un PDF válido de máximo 5 MB.';
        return;
    }

    archivo.value = f;
}

async function guardar() {
    if (!puedeGuardar.value) return;

    const csrf = document.querySelector(
        'meta[name="csrf-token"]'
    )?.getAttribute('content');

    if (!csrf) {
        conflicto.value = true;
        error.value = 'Recargue el expediente para comprobar la sesión.';
        return;
    }

    if (!window.confirm(
        '¿Confirma la sustitución del documento?'
    )) return;

    enviando.value = true;
    error.value = '';

    const datos = new FormData();

    datos.append('archivo', archivo.value);
    datos.append('motivo', motivo.value.trim());
    datos.append('token', actual.value.version.token);
    datos.append('ultimo_evento', String(actual.value.ultimo_evento));

    try {
        const r = await fetch(props.urlSustitucion, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf
            },
            body: datos
        });

        const resultado = await r.json().catch(() => ({}));

        if (
            r.ok &&
            Number(resultado.estado_id) === 1 &&
            Number(resultado.documentacion_id) > 0 &&
            Number(resultado.documentacion_id) !==
                Number(actual.value.documentacion_id)
        ) {
            archivo.value = null;
            motivo.value = '';
            enviando.value = false;

            emit('sucio', false);
            emit('ocupado', false);
            emit('guardado');

            return;
        }

        if (r.status === 422) {
            error.value = Object.values(resultado.errors ?? {})
                .flat().join(' ') ||
                resultado.message ||
                'Revise el archivo y el motivo.';

        } else if (r.status === 413) {
            error.value = 'El archivo excede el tamaño permitido.';

        } else {
            conflicto.value = true;

            error.value = r.status === 409
                ? resultado.message || 'El expediente cambió.'
                : r.status === 419
                    ? 'La sesión expiró.'
                    : [401, 403, 404].includes(r.status)
                        ? 'Operación no autorizada o no disponible.'
                        : 'No fue posible confirmar la sustitución.';

            error.value += ' Recargue antes de reintentar.';
        }

    } catch {
        conflicto.value = true;
        error.value = 'Respuesta incierta. Recargue el expediente antes de reintentar.';

    } finally {
        enviando.value = false;
    }
}

function recargar() {
    if (
        !enviando.value &&
        window.confirm('¿Descartar captura y recargar expediente?')
    ) {
        emit('sucio', false);
        emit('ocupado', false);
        window.location.reload();
    }
}
</script>

<template>
    <section class="admin002-formulario"
             aria-labelledby="admin002-titulo"
             :aria-busy="ocupado">

        <h3 id="admin002-titulo">Sustituir: {{ titulo }}</h3>

        <p v-if="cargando" role="status">
            Consultando documento vigente…
        </p>

        <form v-if="actual" @submit.prevent="guardar">

            <p class="admin002-nota">
                Archivo vigente:
                <strong>{{ actual.version.archivo }}</strong>
            </p>

            <fieldset :disabled="ocupado || conflicto">

                <label class="admin002-campo">
                    <span>Nuevo documento PDF *</span>
                    <input type="file"
                           accept=".pdf,application/pdf"
                           required
                           @change="seleccionar">
                    <small>PDF exclusivamente. Máximo 5 MB.</small>
                </label>

                <label class="admin002-campo">
                    <span>Motivo de sustitución *</span>
                    <textarea v-model="motivo"
                              rows="2"
                              maxlength="240"
                              required></textarea>
                    <small class="admin002-contador">
                        {{ motivo.length }} / 240
                    </small>
                </label>

            </fieldset>

            <p class="admin002-nota">
                Se conservará el archivo anterior.
                La nueva versión quedará pendiente de revisión.
            </p>

            <p v-if="campo === 'comprobante_pago_archivo'"
               class="admin002-nota">
                Se actualizará el pago existente sin duplicar registros.
            </p>

            <p v-if="error" role="alert"
               class="anfeca-aviso anfeca-aviso--error">
                {{ error }}
            </p>

            <div class="admin002-acciones">

                <button type="button"
                        class="coord-boton secundario pequeno"
                        :disabled="ocupado"
                        @click="emit('cancelar')">
                    Cancelar
                </button>

                <button v-if="conflicto"
                        type="button"
                        class="coord-boton secundario pequeno"
                        @click="recargar">
                    Recargar expediente
                </button>

                <button type="submit"
                        class="coord-boton pequeno"
                        :disabled="!puedeGuardar">
                    {{ enviando ? 'Guardando…' : 'Guardar sustitución' }}
                </button>

            </div>

        </form>

        <div v-else-if="!cargando">
            <p role="alert">{{ error }}</p>
            <button type="button"
                    class="coord-boton secundario pequeno"
                    @click="emit('cancelar')">
                Cerrar
            </button>
        </div>

    </section>
</template>
