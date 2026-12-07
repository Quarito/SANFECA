<script setup>
/*
 * Corrección de estudio académico (origen o último grado): nivel, área ANTES del título, buscador de títulos del catálogo
 * institucional (ESTUDIO_PROFESIONAL), cédula, PDF del título y de la cédula, motivo y confirmación. Declarativo (sin mover
 * nodos); FormData multipart hacia la operación atómica de Laravel (EdicionFormacionController::corregirEstudio).
 */
import { ref, reactive, computed, watch } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import { useCampoValidado } from '../../composables/useCampoValidado.js';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';

const props = defineProps({
    url: { type: String, required: true },
    catalogo: { type: Object, required: true },   // { origen:[], ultimo:[], origen_actual, ultimo_actual, token_origen, token_ultimo }
    solicitudId: { type: Number, required: true },
});

const LIMITE = 40;
const norm = (v) => String(v ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const SIN_AREA = 'Sin área asignada';
const papeles = [['origen', 'Estudios de origen'], ['ultimo', 'Último grado']].filter(([p]) => props.catalogo[`${p}_actual`]);

const papel = ref(papeles[0]?.[0] ?? 'origen');
const nivel = ref(''); const area = ref(''); const texto = ref('');
const estudio = ref(''); const abierto = ref(false); const indice = ref(-1); const detalle = ref('');
const cedula = useCampoValidado('cedula', '');
const pdfTitulo = ref(null); const pdfCedula = ref(null);
const motivo = ref(''); const confirmacion = ref(false);
const { ocupado, mensaje, estado, enviar } = useEnvioAdministrativo();

const registros = computed(() => props.catalogo[papel.value] ?? []);
const vigente = computed(() => registros.value.find((e) => String(e.id) === String(props.catalogo[`${papel.value}_actual`])));
const niveles = computed(() => [...new Set(registros.value.map((e) => e.nivel))]);
const areas = computed(() => [...new Set(registros.value.filter((e) => !nivel.value || e.nivel === nivel.value).map((e) => e.area || SIN_AREA))].sort());
const visibles = computed(() => registros.value
    .filter((e) => !nivel.value || e.nivel === nivel.value)
    .filter((e) => !area.value || (e.area || SIN_AREA) === area.value)
    .filter((e) => texto.value === '' || norm(e.titulo).includes(norm(texto.value))));
const mostrados = computed(() => visibles.value.slice(0, LIMITE));

function precargar() {
    estudio.value = ''; texto.value = ''; detalle.value = ''; abierto.value = false; indice.value = -1;
    if (vigente.value) { nivel.value = vigente.value.nivel; area.value = ''; elegir(vigente.value); } else { nivel.value = niveles.value[0] ?? ''; area.value = ''; }
}
function elegir(r) {
    nivel.value = r.nivel; area.value = r.area || SIN_AREA; estudio.value = String(r.id); texto.value = r.titulo; abierto.value = false; indice.value = -1;
    detalle.value = String(r.id) === String(props.catalogo[`${papel.value}_actual`]) ? 'Título vigente del expediente.' : `Nivel: ${r.nivel} · Área: ${r.area || SIN_AREA}`;
}
function alEscribirTitulo() { estudio.value = ''; detalle.value = ''; abierto.value = true; indice.value = -1; }
function teclas(e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault(); abierto.value = true;
        const n = Math.max(mostrados.value.length, 1); indice.value = (indice.value + (e.key === 'ArrowDown' ? 1 : -1) + n) % n;
    } else if (e.key === 'Enter' && abierto.value && indice.value >= 0 && mostrados.value[indice.value]) { e.preventDefault(); elegir(mostrados.value[indice.value]); }
    else if (e.key === 'Escape' && abierto.value) { e.stopPropagation(); abierto.value = false; }
}
watch(papel, () => { precargar(); }, { immediate: true });
watch(nivel, () => { if (area.value && !areas.value.includes(area.value)) area.value = ''; });

const errorTitulo = computed(() => (estudio.value === '' ? 'Seleccione un título de la lista de estudios del catálogo.' : ''));
const archivoOk = (f) => f && (f.type === 'application/pdf' || /\.pdf$/i.test(f.name)) && f.size <= 5 * 1024 * 1024;
const puedeGuardar = computed(() => estudio.value !== '' && /^[A-Za-z0-9]{1,20}$/.test(cedula.valor.value) && archivoOk(pdfTitulo.value) && archivoOk(pdfCedula.value)
    && motivo.value.trim().length >= 10 && motivo.value.length <= 240 && confirmacion.value && !ocupado.value);

async function guardar() {
    if (!puedeGuardar.value) return;
    const f = new FormData();
    f.append('operacion', 'corregir_estudio'); f.append('token_estudio', props.catalogo[`token_${papel.value}`] ?? '');
    f.append('estudio', estudio.value); f.append('papel', papel.value); f.append('cedula', cedula.valor.value);
    f.append('titulo_pdf', pdfTitulo.value); f.append('cedula_pdf', pdfCedula.value);
    f.append('motivo', motivo.value.trim()); f.append('confirmacion', '1');
    const r = await enviar(props.url, f);
    if (r?.ok) window.location.reload();
}
const alElegirArchivo = (e, destino) => { destino.value = e.target.files?.[0] ?? null; };
</script>

<template>
    <div class="cv-estudio" id="admin009-estudios">
        <h3>Corrección de estudio académico</h3>
        <p class="coord-panel-ayuda">Elija el estudio correcto del catálogo institucional y adjunte el título y la cédula que lo acreditan. Se conservan los documentos anteriores y la fecha de autorización del solicitante.</p>
        <form novalidate @submit.prevent="guardar">
            <div class="cv-rejilla">
                <label class="cv-campo">Estudio que se corrige
                    <select v-model="papel" name="papel"><option v-for="[v, t] in papeles" :key="v" :value="v">{{ t }}</option></select>
                </label>
                <label class="cv-campo">Nivel profesional
                    <select v-model="nivel"><option v-for="n in niveles" :key="n" :value="n">{{ n }}</option></select>
                </label>
                <label class="cv-campo">Área académica
                    <select v-model="area"><option value="">Todas las áreas</option><option v-for="a in areas" :key="a" :value="a">{{ a }}</option></select>
                </label>
                <div class="cv-campo cv-completo cv-buscador">
                    <label for="admin009-busqueda">Título profesional</label>
                    <input id="admin009-busqueda" v-model="texto" type="text" role="combobox" aria-autocomplete="list" :aria-expanded="abierto" aria-controls="admin009-resultados"
                           autocomplete="off" placeholder="Escriba para buscar el título del catálogo" @focus="abierto = true" @blur="abierto = false" @input="alEscribirTitulo" @keydown="teclas">
                    <ul v-show="abierto" id="admin009-resultados" role="listbox" class="cv-resultados">
                        <li v-for="(r, i) in mostrados" :key="r.id" role="option" :aria-selected="i === indice" :class="{ 'cv-activa': i === indice }" @mousedown.prevent="elegir(r)">{{ r.titulo }}</li>
                        <li v-if="!mostrados.length" class="cv-sin-resultados" role="status">No hay estudios que coincidan con la búsqueda, el nivel y el área seleccionados.</li>
                    </ul>
                    <small v-if="detalle">{{ detalle }}</small>
                    <small v-if="visibles.length > LIMITE"> Se muestran {{ LIMITE }} de {{ visibles.length }} coincidencias; escriba más para acotar.</small>
                    <small v-if="errorTitulo" class="cv-error">{{ errorTitulo }}</small>
                </div>
                <label class="cv-campo" :class="{ 'cv-invalido': cedula.error.value }">Número de cédula profesional *
                    <input v-model="cedula.valor.value" name="cedula" type="text" maxlength="20" autocomplete="off" required @input="cedula.alEscribir" @blur="cedula.alSalir">
                    <small v-if="cedula.error.value" class="cv-error">{{ cedula.error.value }}</small>
                </label>
                <label class="cv-campo">PDF del título *
                    <input type="file" name="titulo_pdf" accept=".pdf,application/pdf" required @change="alElegirArchivo($event, pdfTitulo)">
                </label>
                <label class="cv-campo">PDF de la cédula *
                    <input type="file" name="cedula_pdf" accept=".pdf,application/pdf" required @change="alElegirArchivo($event, pdfCedula)">
                </label>
                <label class="cv-campo cv-completo">Motivo de la corrección *
                    <textarea v-model="motivo" name="motivo" maxlength="240" rows="2" required></textarea>
                </label>
            </div>
            <label class="cv-confirmacion"><input v-model="confirmacion" type="checkbox" name="confirmacion"> Confirmo que el título, la cédula y los documentos corresponden a la misma persona y estudio (PDF de máximo 5 MB).</label>
            <AlertaMensaje v-if="estado === 'error'" tipo="error" :texto="mensaje" />
            <div class="cv-acciones"><button type="submit" class="coord-boton pequeno" :disabled="!puedeGuardar">{{ ocupado ? 'Guardando…' : 'Guardar corrección' }}</button></div>
        </form>
    </div>
</template>

<style>
.cv-estudio { margin-top: 10px; padding-top: 8px; border-top: 1px dashed #bbb; }
.cv-buscador { position: relative; }
.cv-resultados { position: absolute; z-index: 20; left: 0; right: 0; max-height: 220px; overflow: auto; margin: 0; padding: 0; list-style: none; background: #fff; border: 1px solid #a5a5a5; border-radius: 4px; box-shadow: 0 4px 12px #0002; }
.cv-resultados li { padding: 5px 8px; cursor: pointer; font-size: 13px; }
.cv-resultados li:hover, .cv-resultados li.cv-activa { background: #f6e9ec; }
.cv-sin-resultados { color: #666; cursor: default; }
</style>
