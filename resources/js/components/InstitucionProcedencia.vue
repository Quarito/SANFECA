<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    institucionGuardada: { type: Object, default: null },
    numeroInicial: { type: String, default: '' },
    url: { type: String, default: '' },
    bloqueada: { type: Boolean, default: false },
});

const numero = ref(props.numeroInicial);
const institucion = ref(null);
const estado = ref('');
const aviso = ref('');

watch(() => numero.value.trim(), (afiliacion, _, limpiar) => {
    institucion.value = null;
    aviso.value = '';
    estado.value = '';

    if (afiliacion === (props.institucionGuardada?.numero_afiliacion ?? '').trim()) {
        institucion.value = props.institucionGuardada;
        return;
    }

    if (props.bloqueada || !props.url || !afiliacion || afiliacion.length > 7) {
        return;
    }

    const consulta = new AbortController();
    estado.value = 'buscando';
    aviso.value = 'Buscando institución…';

    const espera = setTimeout(async () => {
        try {
            const url = new URL(props.url, window.location.href);
            url.searchParams.set('numero_afiliacion', afiliacion);
            const respuesta = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: consulta.signal,
            });
            const datos = await respuesta.json();

            if (consulta.signal.aborted) return;

            if (respuesta.ok) {
                institucion.value = datos;
                estado.value = 'encontrada';
                aviso.value = 'Institución encontrada.';
            } else if ([404, 409].includes(respuesta.status)) {
                estado.value = 'invalida';
                aviso.value = datos.message;
            } else {
                throw new Error('No se pudo consultar la afiliación.');
            }
        } catch {
            if (consulta.signal.aborted) return;
            estado.value = 'error';
            aviso.value = 'No se pudo consultar la afiliación. Vuelve a capturar el número para reintentar.';
        }
    }, 300);

    limpiar(() => {
        clearTimeout(espera);
        consulta.abort();
    });
}, { immediate: true });

const campos = [
    ['nombre', 'Institución'],
    ['escuela_facultad', 'Escuela o facultad'],
    ['campus', 'Campus'],
    ['sede', 'Sede'],
    ['zona_anfeca', 'Zona ANFECA'],
];
// Ficha dinámica: solo los atributos con información (no se reservan espacios ni se inventan valores).
const camposConValor = computed(() => (institucion.value
    ? campos.filter(([clave]) => String(institucion.value[clave] ?? '').trim() !== '')
        .map(([clave, etiqueta]) => [clave, etiqueta, String(institucion.value[clave]).trim()])
    : []));
</script>

<template>
    <section class="procedencia" aria-labelledby="titulo-procedencia">
        <h2 id="titulo-procedencia">Institución de Procedencia</h2>

        <div class="procedencia-grid">
            <div class="procedencia-campo">
                <label for="numero_afiliacion">Número de Afiliación</label>
                <input
                    id="numero_afiliacion"
                    v-model="numero"
                    name="numero_afiliacion"
                    type="text"
                    maxlength="7"
                    autocomplete="off"
                    spellcheck="false"
                    :readonly="bloqueada || !url"
                    :required="!bloqueada && Boolean(url)"
                    :aria-invalid="estado === 'invalida' ? 'true' : undefined"
                    :aria-describedby="bloqueada ? undefined : 'ayuda-afiliacion aviso-afiliacion'"
                >
                <p v-if="!bloqueada" id="ayuda-afiliacion" class="procedencia-ayuda">
                    Escríbelo tal como aparece, incluidos los ceros iniciales.
                </p>
            </div>
                <dl v-if="camposConValor.length" class="procedencia-ficha">
            <div v-for="[clave, etiqueta, valor] in camposConValor" :key="clave" class="procedencia-dato"
                >
                <dt>{{ etiqueta }}:</dt>
                <dd>{{ valor }}</dd>
            </div>
            </dl>
        </div>

        <p id="aviso-afiliacion" class="procedencia-aviso"
            :class="{ 'procedencia-error': ['invalida', 'error'].includes(estado) }" role="status">
            {{ aviso }}
        </p>
    </section>
</template>

<style scoped>
/* Afiliación a la izquierda y datos en dos columnas, sin reservar campos vacíos. */
.procedencia {
    margin-top: 12px;
    padding: 8px 12px;
    border: 1px solid #b8cde3;
    border-radius: 8px;
    background: #edf4fb;
    color: #163b61;
}

.procedencia h2 {
    margin: 0 0 6px;
    color: #163b61;
    font-size: 15px;
    font-weight: 700;
}

.procedencia-grid {
    display: grid;
    grid-template-columns: minmax(140px, 170px) repeat(2, minmax(0, 1fr));
    gap: 6px 18px;
    align-items: start;
}

.procedencia-campo {
    min-width: 0;
    margin: 0;
}

.procedencia-campo label {
    display: block;
    margin: 0 0 3px;
    color: #163b61;
    font-size: 12.5px;
    font-weight: 700;
}

.procedencia-campo input {
    width: 100%;
    max-width: 180px;
    box-sizing: border-box;
    border: 1px solid #6c92b7;
    border-radius: 5px;
    padding: 5px 8px;
    background: white;
    color: #102e4c;
    font-variant-numeric: tabular-nums;
    letter-spacing: 0.5px;
}

.procedencia-campo input:focus-visible {
    outline: 2px solid #215d95;
    outline-offset: 2px;
}

.procedencia-campo input[aria-invalid="true"] {
    border-color: #a52535;
}

.procedencia-ficha {
    grid-column: 2 / -1;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 4px 14px;
    margin: 0;
    padding-top: 2px;
}

.procedencia-dato {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: baseline;
    min-width: 0;
    font-size: 13px;
    line-height: 1.35;
}

.procedencia-dato dt {
    flex: 0 0 auto;
    margin: 0;
    color: #163b61;
    font-weight: 700;
    white-space: nowrap;
}

.procedencia-dato dd {
    flex: 1 1 auto;
    min-width: 0;
    margin: 0;
    color: #1d4f7f;
    overflow-wrap: anywhere;
}

.procedencia-ayuda,
.procedencia-aviso {
    margin: 4px 0 0;
    font-size: 11.5px;
    line-height: 1.3;
}

.procedencia-aviso:empty {
    display: none;
}

.procedencia-error {
    color: #922335;
}

@media (max-width: 640px) {
    .procedencia-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .procedencia-dato {
        flex-wrap: wrap;
    }
}
@media (max-width: 820px) {
    .procedencia-grid { grid-template-columns: minmax(0, 1fr); }
    .procedencia-ficha { grid-column: 1; }
}
@media (max-width: 560px) {
    .procedencia-ficha { grid-template-columns: minmax(0, 1fr); }
}
</style>
