<!-- Adscripción institucional de coordinación (OBS-106-007/017/019). Variante del componente InstitucionProcedencia del solicitante con identificadores por instancia y participación en la edición de la ficha. Se mantiene separada para no tocar el módulo de solicitantes en producción (PROD-SOL-001). -->
<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    institucionGuardada: { type: Object, default: null },
    numeroInicial: { type: String, default: '' },
    url: { type: String, default: '' },
    bloqueada: { type: Boolean, default: false },
    // Coordinación (OBS-106-007/019): la sección participa en la edición de la ficha. El valor «editorExterno» es la sección
    // del editor administrativo a la que pertenece; mientras la edición no esté activa el componente es de solo consulta.
    editorExterno: { type: String, default: '' },
    formId: { type: String, default: '' },
    // Valor devuelto por una validación fallida (old input): se conserva lo capturado.
    numeroCapturado: { type: String, default: '' },
    titulo: { type: String, default: 'Institución de Procedencia' },
    // Prefijo de los identificadores cuando hay varias instancias en la misma página (p. ej. alta y edición de coordinadores).
    idBase: { type: String, default: '' },
});

const emit = defineEmits(['encontrada', 'numero', 'estado']);
const id = (nombre) => (props.idBase ? `${props.idBase}-${nombre}` : nombre);
const bloqueoEditor = ref(true);
const bloqueo = computed(() => (props.editorExterno ? bloqueoEditor.value : props.bloqueada));
function alCambiarEdicion(evento) {
    if (evento.detail?.seccion !== props.editorExterno) return;
    bloqueoEditor.value = !evento.detail.activo;
    if (!evento.detail.activo) numero.value = props.numeroInicial;
}
function alEstablecer(evento) {
    if ((evento.detail?.idBase ?? '') === props.idBase) numero.value = String(evento.detail?.numero ?? '');
}
onMounted(() => {
    window.addEventListener('anfeca:institucion-establecer', alEstablecer);
    if (!props.editorExterno) return;
    window.addEventListener('anfeca:edicion', alCambiarEdicion);
    // El formulario puede abrirse ya habilitado (p. ej. tras un rechazo de validación).
    bloqueoEditor.value = document.getElementById(props.formId)?.hidden !== false;
});
onBeforeUnmount(() => {
    window.removeEventListener('anfeca:edicion', alCambiarEdicion);
    window.removeEventListener('anfeca:institucion-establecer', alEstablecer);
});

const numero = ref(props.numeroCapturado || props.numeroInicial);
watch(numero, (valor) => emit('numero', valor.trim()));
const institucion = ref(null);
const estado = ref('');
watch(estado, (valor) => emit('estado', valor));
const aviso = ref('');

watch(() => [numero.value.trim(), bloqueo.value], ([afiliacion], _, limpiar) => {
    institucion.value = null;
    aviso.value = '';
    estado.value = '';

    if (afiliacion === (props.institucionGuardada?.numero_afiliacion ?? '').trim()) {
        institucion.value = props.institucionGuardada;
        return;
    }

    if (bloqueo.value || !props.url || !afiliacion || afiliacion.length > 7) {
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
                window.dispatchEvent(new CustomEvent('anfeca:institucion', { detail: { idBase: props.idBase, zona: datos.zona_anfeca ?? '' } }));
                emit('encontrada', { zona: datos.zona_anfeca ?? '' });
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

// OBS-025: fila principal en tres columnas (afiliación · institución · zona) y fila complementaria dinámica.
const complementarios = [
    ['escuela_facultad', 'Escuela o facultad'],
    ['campus', 'Campus'],
    ['sede', 'Sede'],
];
const texto = (clave) => String(institucion.value?.[clave] ?? '').trim();
const nombreInstitucion = computed(() => texto('nombre'));
const zona = computed(() => texto('zona_anfeca'));
// Número de zona destacado; el texto completo del catálogo se conserva como descripción.
const numeroZona = computed(() => zona.value.match(/\d+/)?.[0] ?? zona.value);
// Solo los atributos con información: no se reservan espacios ni se muestran vacíos o NULL.
const camposConValor = computed(() => (institucion.value
    ? complementarios.filter(([clave]) => texto(clave) !== '').map(([clave, etiqueta]) => [clave, etiqueta, texto(clave)])
    : []));
</script>

<template>
    <section class="procedencia" :aria-labelledby="id('titulo-procedencia')">
        <h2 :id="id('titulo-procedencia')">{{ titulo }}</h2>

        <div class="procedencia-principal">
            <div class="procedencia-col procedencia-col-afiliacion">
                <label :for="id('numero_afiliacion')">Número de afiliación</label>
                <input
                    :id="id('numero_afiliacion')"
                    v-model="numero"
                    name="numero_afiliacion"
                    type="text"
                    inputmode="text"
                    maxlength="7"
                    autocomplete="off"
                    spellcheck="false"
                    :readonly="bloqueo || !url"
                    :required="!bloqueo && Boolean(url)"
                    :form="formId || undefined"
                    :data-editor-externo="editorExterno || undefined"
                    :data-original="editorExterno ? numeroInicial : undefined"
                    :aria-invalid="['invalida', 'error'].includes(estado) ? 'true' : undefined"
                    :aria-describedby="bloqueo ? undefined : `${id('ayuda-afiliacion')} ${id('aviso-afiliacion')}`"
                >
                <p v-if="!bloqueo && !nombreInstitucion" :id="id('ayuda-afiliacion')" class="procedencia-ayuda">
                    Tal como aparece, con ceros iniciales.
                </p>
                <p :id="id('aviso-afiliacion')" class="procedencia-aviso"
                    :class="{ 'procedencia-error': ['invalida', 'error'].includes(estado), 'procedencia-ok': estado === 'encontrada' }"
                    role="status">
                    <span v-if="estado === 'encontrada'" aria-hidden="true">✓ </span>{{ aviso }}
                </p>
            </div>

            <div class="procedencia-col procedencia-col-institucion">
                <span class="procedencia-etiqueta">Institución</span>
                <span v-if="nombreInstitucion" class="procedencia-nombre">{{ nombreInstitucion }}</span>
                <span v-else class="procedencia-vacio">Capture el número de afiliación</span>
            </div>

            <div class="procedencia-col procedencia-col-zona" v-if="zona">
                <span class="procedencia-etiqueta">Zona ANFECA</span>
                <span v-if="zona" class="procedencia-zona" :title="zona">{{ numeroZona }}</span>
            </div>
        </div>

        <dl v-if="camposConValor.length" class="procedencia-ficha">
            <div v-for="[clave, etiqueta, valor] in camposConValor" :key="clave" class="procedencia-dato">
                <dt>{{ etiqueta }}:</dt>
                <dd>{{ valor }}</dd>
            </div>
        </dl>
    </section>
</template>

<style scoped>
/* OBS-025: contenedor horizontal de ancho completo y altura compacta; azul institucional suave, borde ligero, sin
   sombras ni degradados. Columnas ~25 % · 60 % · 15 % con separadores verticales discretos; apilado en móvil. */
.procedencia {
    width: min(85%, 1080px);
    margin: 10px auto 0;
    box-sizing: border-box;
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

.procedencia-principal {
    display: grid;
    grid-template-columns: minmax(170px, 25fr) minmax(0, 60fr) minmax(90px, 15fr);
    align-items: stretch;
}

.procedencia-col {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
    padding: 0 14px;
}

.procedencia-col:first-child {
    padding-left: 0;
}

.procedencia-col + .procedencia-col {
    border-left: 1px solid #c3d6ea;
}

.procedencia-col-zona {
    align-items: center;
    text-align: center;
}

.procedencia label,
.procedencia-etiqueta {
    color: #163b61;
    font-size: 12px;
    font-weight: 700;
}

.procedencia input {
    width: 100%;
    max-width: 170px;
    box-sizing: border-box;
    border: 1px solid #6c92b7;
    border-radius: 5px;
    padding: 5px 8px;
    background: white;
    color: #102e4c;
    font-variant-numeric: tabular-nums;
    letter-spacing: 0.5px;
}

.procedencia input:focus-visible {
    outline: 2px solid #215d95;
    outline-offset: 2px;
}

.procedencia input[aria-invalid="true"] {
    border-color: #a52535;
}

.procedencia-nombre {
    color: #0f3358;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.procedencia-zona {
    color: #0f3358;
    font-size: 22px;
    font-weight: 700;
    line-height: 1.1;
}

.procedencia-vacio {
    color: #6a8299;
    font-size: 12.5px;
}

.procedencia-ficha {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 22px;
    margin: 7px 0 0;
    padding-top: 6px;
    border-top: 1px solid #c3d6ea;
}

.procedencia-dato {
    display: flex;
    gap: 5px;
    align-items: baseline;
    min-width: 0;
    font-size: 13px;
}

.procedencia-dato dt {
    margin: 0;
    color: #163b61;
    font-weight: 700;
    white-space: nowrap;
}

.procedencia-dato dd {
    margin: 0;
    color: #1d4f7f;
    overflow-wrap: anywhere;
}

.procedencia-ayuda,
.procedencia-aviso {
    margin: 0;
    font-size: 11.5px;
    line-height: 1.3;
}

.procedencia-aviso:empty {
    display: none;
}

.procedencia-ok {
    color: #1f6b3a;
}

.procedencia-error {
    color: #922335;
}

@media (max-width: 720px) {
    .procedencia-principal {
        grid-template-columns: minmax(0, 1fr) auto;
        row-gap: 8px;
    }

    .procedencia-col-afiliacion {
        grid-column: 1 / -1;
        padding: 0;
    }

    .procedencia-col-institucion {
        padding-left: 0;
        border-left: 0 !important;
    }
}
@media (max-width: 768px) { .procedencia { width: 100%; } }
</style>
