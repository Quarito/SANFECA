<script setup>
/* Edición en sitio de un único estudio. El padre conserva el único formulario y decide la operación de Laravel. */
import { ref, computed, watch } from 'vue';
import { useCampoValidado } from '../../composables/useCampoValidado.js';
const props = defineProps({
    papel: { type: String, required: true },
    catalogo: { type: Object, required: true },
    filas: { type: Array, required: true },
    campoCedula: { type: Object, default: null },
    documentos: { type: Object, default: () => ({}) },
    ocupado: Boolean,
});
const emit = defineEmits(['estado', 'cambio']);
const LIMITE = 40;
const SIN_AREA = 'Sin área asignada';
const norm = v => String(v ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
const registros = computed(() => props.catalogo[props.papel] ?? []);
const idOriginal = String(props.catalogo[`${props.papel}_actual`] ?? '');
const vigente = registros.value.find(e => String(e.id) === idOriginal);
const valorFila = prefijo => props.filas.find(f => f.etiqueta.startsWith(prefijo))?.valor ?? '';
const nivelOriginal = vigente?.nivel ?? props.filas[0]?.valor ?? '';
const areaOriginal = vigente ? (vigente.area || SIN_AREA) : valorFila('Área');
const tituloOriginal = vigente?.titulo ?? valorFila('Título');
const nivel = ref(nivelOriginal), area = ref(areaOriginal), texto = ref(tituloOriginal);
const estudio = ref(vigente ? idOriginal : ''), abierto = ref(false), indice = ref(-1);
const tocado = ref(false);
const propia = useCampoValidado('cedula', '');
const cedula = props.campoCedula ?? propia;
const pdfTitulo = ref(null), pdfCedula = ref(null), motivo = ref('');
const versionArchivos = ref(0);
const especial = computed(() => tocado.value && (nivel.value !== nivelOriginal || area.value !== areaOriginal || texto.value !== tituloOriginal || estudio.value !== idOriginal));
const niveles = computed(() => [...new Set([nivelOriginal, ...registros.value.map(e => e.nivel)].filter(Boolean))]);
const areas = computed(() => [...new Set(registros.value.filter(e => e.nivel === nivel.value).map(e => e.area || SIN_AREA))].sort());
const visibles = computed(() => registros.value.filter(e => e.nivel === nivel.value && (!area.value || (e.area || SIN_AREA) === area.value) && (!texto.value || norm(e.titulo).includes(norm(texto.value)))));
const mostrados = computed(() => visibles.value.slice(0, LIMITE));
const elegido = computed(() => registros.value.find(e => String(e.id) === estudio.value && e.nivel === nivel.value && (e.area || SIN_AREA) === area.value && e.titulo === texto.value));
const archivoOk = f => !!f && f.size > 0 && f.size <= 5 * 1024 * 1024 && (f.type === 'application/pdf' || /\.pdf$/i.test(f.name));
const valido = computed(() => especial.value && !!elegido.value && /^[A-Za-z0-9]{1,20}$/.test(cedula.valor.value) && archivoOk(pdfTitulo.value) && archivoOk(pdfCedula.value) && motivo.value.trim().length >= 10 && motivo.value.length <= 240);
watch([especial, valido], () => emit('estado', { especial: especial.value, valido: valido.value }), { immediate: true });
watch([nivel, area, texto, estudio, () => cedula.valor.value, pdfTitulo, pdfCedula, motivo], () => emit('cambio'));
function limpiarDocumentos() { pdfTitulo.value = null; pdfCedula.value = null; motivo.value = ''; versionArchivos.value++; }
function invalidar() { tocado.value = true; estudio.value = ''; texto.value = ''; abierto.value = false; indice.value = -1; limpiarDocumentos(); }
function cambiarNivel() { area.value = ''; invalidar(); }
function cambiarArea() { invalidar(); }
function elegir(r) { if (estudio.value !== String(r.id)) limpiarDocumentos(); tocado.value = true; nivel.value = r.nivel; area.value = r.area || SIN_AREA; estudio.value = String(r.id); texto.value = r.titulo; abierto.value = false; indice.value = -1; }
function alEscribir() { tocado.value = true; estudio.value = ''; abierto.value = true; indice.value = -1; limpiarDocumentos(); }
function teclas(e) {
    if (e.key === 'Enter') { e.preventDefault(); if (abierto.value && mostrados.value[indice.value]) elegir(mostrados.value[indice.value]); }
    else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); abierto.value = true; const n = mostrados.value.length; if (n) indice.value = (indice.value + (e.key === 'ArrowDown' ? 1 : -1) + n) % n; }
    else if (e.key === 'Escape') { abierto.value = false; e.stopPropagation(); }
}
const sufijo = props.papel === 'origen' ? 'origen' : 'ultimo_grado';
const tarjetas = computed(() => [
    { clave: 'titulo_pdf', doc: props.documentos[`titulo_${sufijo}_archivo`], etiqueta: 'Título profesional', archivo: pdfTitulo.value },
    { clave: 'cedula_pdf', doc: props.documentos[`cedula_${sufijo}_archivo`], etiqueta: 'Cédula profesional', archivo: pdfCedula.value },
]);
function archivo(clave, evento) { const f = evento.target.files?.[0] ?? null; if (clave === 'titulo_pdf') pdfTitulo.value = f; else pdfCedula.value = f; }
function datos() {
    if (!valido.value) return null;
    const f = new FormData();
    f.append('operacion', 'corregir_estudio'); f.append('papel', props.papel);
    f.append('token_estudio', props.catalogo[`token_${props.papel}`] ?? '');
    f.append('estudio', estudio.value); f.append('cedula', cedula.valor.value);
    f.append('titulo_pdf', pdfTitulo.value); f.append('cedula_pdf', pdfCedula.value);
    f.append('motivo', motivo.value.trim()); f.append('confirmacion', '1');
    return f;
}
defineExpose({ datos });
</script>

<template>
    <div class="exp115-estudio">
        <div class="exp115-campo"><label :for="`exp115-nivel-${papel}`">{{ filas[0]?.etiqueta || 'Nivel profesional' }}:</label>
            <select :id="`exp115-nivel-${papel}`" v-model="nivel" :disabled="ocupado" @change="cambiarNivel"><option v-for="n in niveles" :key="n" :value="n">{{ n }}</option></select>
        </div>
        <div class="exp115-campo"><label :for="`exp115-area-${papel}`">Área académica:</label>
            <select :id="`exp115-area-${papel}`" v-model="area" :disabled="ocupado" @change="cambiarArea"><option value="">Todas las áreas</option><option v-if="area && !areas.includes(area)" :value="area">{{ area }}</option><option v-for="a in areas" :key="a" :value="a">{{ a }}</option></select>
        </div>
        <div class="exp115-campo exp115-buscador"><label :for="`exp115-titulo-${papel}`">Título profesional:</label>
            <div class="exp115-control">
                <input :id="`exp115-titulo-${papel}`" v-model="texto" :disabled="ocupado" type="text" role="combobox" aria-autocomplete="list" :aria-expanded="abierto" :aria-controls="`exp115-resultados-${papel}`" autocomplete="off" placeholder="Buscar título del catálogo" @focus="abierto = true" @blur="abierto = false" @input="alEscribir" @keydown="teclas">
                <ul v-if="abierto" :id="`exp115-resultados-${papel}`" role="listbox" class="exp115-resultados">
                    <li v-for="(r, i) in mostrados" :key="r.id" role="option" :aria-selected="i === indice" :class="{ activa: i === indice }" @mousedown.prevent="elegir(r)">{{ r.titulo }}</li>
                    <li v-if="!mostrados.length" role="status">Sin coincidencias.</li>
                </ul>
                <small v-if="especial && !elegido" class="cv-error">Seleccione un título del catálogo.</small>
            </div>
        </div>
        <div v-if="campoCedula || especial" class="exp115-campo"><label :for="`exp115-cedula-${papel}`">Número de cédula profesional:</label>
            <div><input :id="`exp115-cedula-${papel}`" v-model="cedula.valor.value" :disabled="ocupado" :maxlength="20" autocomplete="off" @input="cedula.alEscribir" @blur="cedula.alSalir"><small v-if="cedula.error.value" class="cv-error">{{ cedula.error.value }}</small></div>
        </div>
        <div v-else class="exp115-campo"><span>Cédula profesional:</span><strong>{{ valorFila('Cédula profesional') || 'Sin registrar' }}</strong></div>
        <div v-if="especial" class="exp115-pruebas">
            <div v-for="t in tarjetas" :key="t.clave" class="exp115-pdf">
                <svg viewBox="0 0 24 28" width="18" height="22" fill="none" stroke="#a51c30" stroke-width="1.5" aria-hidden="true"><path d="M4 1h10l6 6v20H4zM14 1v7h6M7 13h10M7 17h10M7 21h7"/></svg>
                <strong>{{ t.etiqueta }}</strong>
                <a v-if="t.doc?.url" :href="t.doc.url" :data-ver="t.doc.campo" :data-etiqueta="t.doc.etiqueta" :data-descarga="t.doc.descarga" class="exp115-boton" target="_blank" rel="noopener">Ver</a>
                <label class="exp115-boton exp115-archivo">{{ t.archivo || t.doc?.url ? 'Actualizar' : 'Añadir' }}
                    <input :key="`${t.clave}-${versionArchivos}`" type="file" accept=".pdf,application/pdf" :aria-label="`Adjuntar PDF de ${t.etiqueta}`" :disabled="ocupado" @change="archivo(t.clave, $event)">
                </label>
                <small class="exp115-nombre">{{ t.archivo?.name || 'PDF requerido · máximo 5 MB' }}</small>
                <small v-if="t.archivo && !archivoOk(t.archivo)" class="cv-error exp115-nombre">Seleccione un PDF válido de máximo 5 MB.</small>
            </div>
            <label class="cv-campo">Motivo de la corrección *<textarea v-model="motivo" :disabled="ocupado" rows="2" maxlength="240" required placeholder="Indique el motivo (10 a 240 caracteres)"></textarea></label>
        </div>
    </div>
</template>

<style scoped>
.exp115-estudio { padding: 5px 8px; display: grid; gap: 4px; }
.exp115-campo { display: grid; grid-template-columns: minmax(100px, 35%) minmax(0, 1fr); align-items: start; gap: 5px; font-size: 12px; }
.exp115-campo > label, .exp115-campo > span { color: #526477; padding-top: 5px; }
.exp115-campo input, .exp115-campo select { box-sizing: border-box; width: 100%; min-width: 0; min-height: 27px; border: 1px solid #b8cde3; border-radius: 4px; background: #fff; color: #263544; padding: 3px 6px; font-size: 12px; }
.exp115-control { min-width: 0; }
.exp115-buscador { position: relative; }
.exp115-resultados { max-height: 160px; overflow: auto; padding: 0; margin: 2px 0; list-style: none; border: 1px solid #b8cde3; border-radius: 4px; background: white; }
.exp115-resultados li { padding: 4px 6px; cursor: pointer; overflow-wrap: anywhere; }
.exp115-resultados li:hover, .exp115-resultados li.activa { background: #eaf2fa; }
.exp115-pruebas { border-top: 1px solid #d6e3ef; margin-top: 3px; padding-top: 4px; display: grid; gap: 4px; }
.exp115-pdf { display: grid; grid-template-columns: 18px minmax(0,1fr) auto auto; gap: 4px; align-items: center; padding: 3px 0; }
.exp115-pdf strong { font-size: 12px; }
.exp115-boton { border: 1px solid #c9828e; border-radius: 16px; color: #a51c30; background: white; text-decoration: none; padding: 4px 8px; cursor: pointer; font-size: 11px; font-weight: 600; white-space: nowrap; }
.exp115-boton:hover { background: #fff5f7; }
.exp115-archivo { position: relative; overflow: hidden; }
.exp115-archivo input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
.exp115-archivo:focus-within { outline: 2px solid #a51c30; }
.exp115-nombre { grid-column: 2 / -1; overflow-wrap: anywhere; font-size: 10px; }
@media (max-width: 640px) { .exp115-campo { grid-template-columns: 1fr; gap: 1px; } }
</style>
