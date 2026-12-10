<script setup>
/*
 * Reportes de coordinación (Fase 18 · Bloque B). Presentación en Vue; Laravel valida los filtros, resuelve el alcance por zona y entrega los datos.
 * Los filtros mostrados dependen del reporte (solo los que tienen soporte en el modelo). La exportación usa EXACTAMENTE los mismos filtros que la pantalla.
 */
import { reactive, ref, computed, onMounted } from 'vue';

const props = defineProps({
    opciones: { type: Object, required: true },
    urlApi: { type: String, required: true },
    urlExportar: { type: String, required: true },
});

const tipo = ref('solicitudes');
const vacio = () => ({ q: '', folio: '', convocatoria: '', institucion: '', zona: '', area: '', tipo_tramite: '', articulo: '', tipo_personal: '', certificacion: '', estado: '', situacion: '', estado_evaluacion: '', resultado: '', fecha_desde: '', fecha_hasta: '' });
const filtros = reactive(vacio());
const aplicados = ref(vacio());   // los filtros del último «Buscar»: paginación y exportación los conservan
const porPagina = ref(25);
const datos = ref({ encabezados: [], filas: [], meta: null });
const cargando = ref(false); const error = ref(''); const exportando = ref(false);

const activos = computed(() => props.opciones.filtros_por_tipo[tipo.value] || []);
const mostrar = (campo) => activos.value.includes(campo);

function consulta(f, pagina = 1) {
    const p = new URLSearchParams();
    activos.value.forEach((c) => { const v = f[c]; if (v !== '' && v !== null && v !== undefined) p.set(c, v); });
    p.set('pagina', String(pagina)); p.set('por_pagina', String(porPagina.value));
    return p;
}
async function cargar(pagina = 1) {
    cargando.value = true; error.value = '';
    try {
        const r = await fetch(`${props.urlApi}/${tipo.value}?${consulta(aplicados.value, pagina)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!r.ok) {
            const j = await r.json().catch(() => ({}));
            throw new Error(Object.values(j.errors || {}).flat().join(' ') || j.message || 'No fue posible consultar el reporte.');
        }
        datos.value = await r.json();
    } catch (e) { error.value = e.message; datos.value = { encabezados: [], filas: [], meta: null }; } finally { cargando.value = false; }
}
function buscar() { aplicados.value = { ...filtros }; cargar(1); }
function limpiar() { Object.assign(filtros, vacio()); aplicados.value = vacio(); cargar(1); }
function cambiarTipo(t) { if (t === tipo.value) return; tipo.value = t; Object.assign(filtros, vacio()); aplicados.value = vacio(); datos.value = { encabezados: [], filas: [], meta: null }; cargar(1); }
const urlExcel = computed(() => { const p = consulta(aplicados.value); p.delete('pagina'); p.delete('por_pagina'); return `${props.urlExportar}/${tipo.value}/exportar?${p}`; });
function exportar() { exportando.value = true; window.location.assign(urlExcel.value); setTimeout(() => { exportando.value = false; }, 2500); }
const etiquetaTipo = (k) => props.opciones.tipos.find((t) => t.valor === k)?.etiqueta || k;
onMounted(() => cargar(1));
</script>

<template>
  <div class="coord-bandeja reportes-coordinacion">
    <div class="reportes-selector" role="tablist" aria-label="Tipo de reporte">
      <button v-for="t in opciones.tipos" :key="t.valor" type="button" role="tab" class="coord-boton" :class="{ secundario: tipo !== t.valor }"
              :aria-selected="tipo === t.valor" :data-tipo="t.valor" @click="cambiarTipo(t.valor)">{{ t.etiqueta }}</button>
    </div>

    <form class="coord-filtros" role="search" @submit.prevent="buscar">
      <label v-if="mostrar('q')" class="coord-filtro-busqueda">Nombre o institución<input v-model.trim="filtros.q" type="search" maxlength="100" placeholder="Nombre, institución o folio"></label>
      <label v-if="mostrar('folio')">Folio<input v-model.trim="filtros.folio" type="number" min="1" inputmode="numeric"></label>
      <label v-if="mostrar('convocatoria')">Convocatoria<select v-model="filtros.convocatoria"><option value="">Todas</option><option v-for="o in opciones.convocatorias" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('zona')">Zona<select v-model="filtros.zona"><option value="">Todas en su alcance</option><option v-for="o in opciones.zonas" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('institucion')">Institución<select v-model="filtros.institucion"><option value="">Todas</option><option v-for="o in opciones.instituciones" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('area')">Área de conocimiento<select v-model="filtros.area"><option value="">Todas</option><option v-for="o in opciones.areas" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('tipo_tramite')">Modalidad / trámite<select v-model="filtros.tipo_tramite"><option value="">Todas</option><option v-for="o in opciones.tramites" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('articulo')">Artículo<select v-model="filtros.articulo"><option value="">Todos</option><option v-for="o in opciones.articulos" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('tipo_personal')">Tipo de personal académico<select v-model="filtros.tipo_personal"><option value="">Todos</option><option v-for="o in opciones.tipos_personal" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('certificacion')">Organismo de certificación<select v-model="filtros.certificacion"><option value="">Todos</option><option v-for="o in opciones.certificaciones" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('estado')">Estado general<select v-model="filtros.estado"><option value="">Todos</option><option v-for="o in opciones.estados" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('situacion')">Situación del registro<select v-model="filtros.situacion"><option value="">Todas</option><option v-for="o in opciones.situaciones" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('estado_evaluacion')">Estado de la evaluación<select v-model="filtros.estado_evaluacion"><option value="">Todos</option><option v-for="o in opciones.estados_evaluacion" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('resultado')">Resultado<select v-model="filtros.resultado"><option value="">Todos</option><option v-for="o in opciones.resultados" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option></select></label>
      <label v-if="mostrar('fecha_desde')">Fecha desde<input v-model="filtros.fecha_desde" type="date"></label>
      <label v-if="mostrar('fecha_hasta')">Fecha hasta<input v-model="filtros.fecha_hasta" type="date"></label>
      <label>Por página<select v-model.number="porPagina" @change="cargar(1)"><option :value="10">10</option><option :value="25">25</option><option :value="50">50</option></select></label>
      <div class="reportes-acciones">
        <button type="submit" class="coord-boton" :disabled="cargando">Buscar</button>
        <button type="button" class="coord-boton secundario" :disabled="cargando" @click="limpiar">Limpiar</button>
      </div>
    </form>

    <div class="coord-resumen" aria-live="polite">
      <span v-if="cargando" class="coord-insignia neutra" role="status">Cargando resultados…</span>
      <template v-else-if="datos.meta">
        <span class="coord-insignia neutra" data-total>Resultados: {{ datos.meta.total }}</span>
        <span v-if="datos.meta.total" class="coord-rango">Mostrando {{ datos.meta.desde }}–{{ datos.meta.hasta }} de {{ datos.meta.total }}</span>
      </template>
      <button type="button" class="coord-boton reportes-exportar" :disabled="cargando || exportando || !datos.meta || !datos.meta.total" :title="`Exportar a Excel todos los resultados filtrados del reporte de ${etiquetaTipo(tipo)}`" @click="exportar">
        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 19h16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
        Exportar a Excel
      </button>
    </div>

    <div v-if="error" class="anfeca-aviso anfeca-aviso--error" role="alert">{{ error }}</div>

    <div class="coord-tabla-contenedor" :aria-busy="cargando">
      <table class="coord-tabla">
        <thead><tr><th v-for="(h, i) in datos.encabezados" :key="i" scope="col" :class="{ 'col-num': i === 0 }">{{ h }}</th></tr></thead>
        <tbody>
          <tr v-for="(f, i) in datos.filas" :key="i"><td v-for="(c, j) in f" :key="j" :class="{ 'col-num': j === 0 }">{{ c === null || c === '' ? '—' : c }}</td></tr>
          <tr v-if="!cargando && datos.meta && !datos.filas.length"><td :colspan="datos.encabezados.length || 1" data-sin-resultados>No se encontraron resultados con los filtros seleccionados.</td></tr>
        </tbody>
      </table>
    </div>

    <nav v-if="datos.meta && datos.meta.ultima_pagina > 1" class="coord-paginacion" aria-label="Paginación del reporte">
      <button type="button" class="coord-boton secundario" :disabled="cargando || datos.meta.pagina <= 1" @click="cargar(datos.meta.pagina - 1)">Anterior</button>
      <span>Página {{ datos.meta.pagina }} de {{ datos.meta.ultima_pagina }}</span>
      <button type="button" class="coord-boton secundario" :disabled="cargando || datos.meta.pagina >= datos.meta.ultima_pagina" @click="cargar(datos.meta.pagina + 1)">Siguiente</button>
    </nav>
  </div>
</template>

<style scoped>
.reportes-selector { display: flex; gap: 8px; margin-bottom: 12px; flex-wrap: wrap; }
.reportes-acciones { display: flex; gap: 8px; align-items: flex-end; }
.reportes-exportar { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; }
.coord-paginacion { display: flex; gap: 12px; align-items: center; justify-content: center; margin-top: 12px; }
</style>
