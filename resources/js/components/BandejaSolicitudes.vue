<script setup>
import { onMounted, reactive, ref, watch } from 'vue';

const props = defineProps({
    urlApi: { type: String, required: true },
    urlExpediente: { type: String, required: true },
    opciones: { type: Object, required: true }
});

const filtros = reactive({ q: '', estado: '', tipo_tramite: '', certificacion: '', zona: '', institucion: '', area: '', tipo_personal: '' });
const orden = reactive({ campo: 'fecha', direccion: 'desc' });
const pagina = ref(1);
const porPagina = ref(25);

const filas = ref([]);
const meta = ref(null);
const cargando = ref(false);
const error = ref('');

const columnas = [
    { clave: 'folio', etiqueta: 'Folio', orden: 'folio', clase: 'col-folio' },
    { clave: 'nombre', etiqueta: 'Nombre', orden: 'nombre', clase: 'col-nombre' },
    { clave: 'zona', etiqueta: 'Zona', orden: 'zona', clase: 'col-zona' },
    { clave: 'institucion', etiqueta: 'Institución', orden: 'institucion', clase: 'col-institucion' },
    { clave: 'facultad', etiqueta: 'Facultad', clase: 'col-facultad' },
    { clave: 'tramite', etiqueta: 'Tipo de trámite', orden: 'tramite', clase: 'col-tramite' },
    { clave: 'certificacion', etiqueta: 'Organismo de certificación', orden: 'certificacion', clase: 'col-certificacion' },
    { clave: 'area', etiqueta: 'Área de conocimiento', clase: 'col-area' },
    { clave: 'tipo_personal', etiqueta: 'Tipo de personal', clase: 'col-personal' },
    { clave: 'certificado_historico', etiqueta: 'Certificado histórico', clase: 'col-certificado' },
    { clave: 'fecha_envio', etiqueta: 'Fecha de envío', orden: 'fecha', clase: 'col-fecha' },
    { clave: 'estado', etiqueta: 'Estado', orden: 'estado', clase: 'col-estado' }
];

let controlador = null;
let espera = null;

async function cargar() {
    controlador?.abort();
    controlador = new AbortController();
    cargando.value = true;
    error.value = '';

    const parametros = new URLSearchParams();
    Object.entries(filtros).forEach(([k, v]) => { if (v !== '') parametros.set(k, v); });
    parametros.set('orden', orden.campo);
    parametros.set('direccion', orden.direccion);
    parametros.set('pagina', String(pagina.value));
    parametros.set('por_pagina', String(porPagina.value));

    try {
        const r = await fetch(`${props.urlApi}?${parametros}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: controlador.signal
        });
        if (!r.ok) {
            throw new Error(r.status === 403 ? 'Filtro fuera de su alcance.' : `HTTP ${r.status}`);
        }
        const json = await r.json();
        filas.value = json.datos;
        meta.value = json.meta;
    } catch (e) {
        if (e.name !== 'AbortError') {
            error.value = e.message.startsWith('HTTP') ? 'No fue posible obtener las solicitudes.' : e.message;
            filas.value = [];
        }
    } finally {
        cargando.value = false;
    }
}

function ordenar(campo) {
    if (!campo) return;
    if (orden.campo === campo) {
        orden.direccion = orden.direccion === 'asc' ? 'desc' : 'asc';
    } else {
        orden.campo = campo;
        orden.direccion = campo === 'fecha' || campo === 'folio' ? 'desc' : 'asc';
    }
    pagina.value = 1;
    cargar();
}

function indicadorOrden(campo) {
    if (orden.campo !== campo) return '';
    return orden.direccion === 'asc' ? '▲' : '▼';
}

function limpiar() {
    Object.keys(filtros).forEach(k => { filtros[k] = ''; });
    pagina.value = 1;
    cargar();
}

function irA(n) {
    pagina.value = n;
    cargar();
}

watch(() => ({ ...filtros, por: porPagina.value }), () => {
    clearTimeout(espera);
    espera = setTimeout(() => { pagina.value = 1; cargar(); }, 300);
});

onMounted(cargar);
</script>

<template>
    <div class="coord-bandeja">
        <form class="coord-filtros" role="search" @submit.prevent="cargar">
            <label class="coord-filtro-busqueda">
                Buscar
                <input v-model.trim="filtros.q" type="search" maxlength="100"
                       placeholder="Nombre, folio o certificado">
            </label>
            <label>Estado
                <select v-model="filtros.estado">
                    <option value="">Todos</option>
                    <option v-for="o in opciones.estados" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                </select>
            </label>
            <label>Tipo de trámite
                <select v-model="filtros.tipo_tramite">
                    <option value="">Todas</option>
                    <option v-for="o in opciones.tramites" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                </select>
            </label>
            <label>Organismo de certificación
                <select v-model="filtros.certificacion">
                    <option value="">Todas</option>
                    <option v-for="o in opciones.certificaciones" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                </select>
            </label>
            <label>Zona
                <select v-model="filtros.zona">
                    <option value="">Todas en su alcance</option>
                    <option v-for="o in opciones.zonas" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                </select>
            </label>
            <label>Institución
                <select v-model="filtros.institucion">
                    <option value="">Todas</option>
                    <option v-for="o in opciones.instituciones" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                </select>
            </label>
            <label>Área de conocimiento
                <select v-model="filtros.area">
                    <option value="">Todas</option>
                    <option v-for="o in opciones.areas" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                </select>
            </label>
            <label>Tipo de personal académico
                <select v-model="filtros.tipo_personal">
                    <option value="">Todos</option>
                    <option v-for="o in opciones.tipos_personal" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                </select>
            </label>
            <label>Por página
                <select v-model.number="porPagina">
                    <option :value="10">10</option>
                    <option :value="25">25</option>
                    <option :value="50">50</option>
                </select>
            </label>
            <div style="display: flex; align-items: flex-end;">
                <button type="button" class="coord-boton secundario" @click="limpiar">Limpiar filtros</button>
            </div>
        </form>

        <div v-if="meta" class="coord-resumen" aria-live="polite">
            <span class="coord-insignia neutra">Resultados: {{ meta.total }}</span>
            <span v-if="meta.total" class="coord-rango">Mostrando {{ meta.desde }}–{{ meta.hasta }} de {{ meta.total }}</span>
            <span class="coord-insignia borrador">En borrador: {{ meta.por_estado.borrador }}</span>
            <span class="coord-insignia enviado">Enviadas: {{ meta.por_estado.enviado }}</span>
            <span class="coord-insignia enviado">Completadas: {{ meta.por_estado.completado ?? 0 }}</span>
        </div>

        <div v-if="error" class="anfeca-aviso anfeca-aviso--error" role="alert" style="margin-bottom: 10px;">{{ error }}</div>

        <div class="coord-tabla-contenedor" :aria-busy="cargando">
            <table class="coord-tabla">
                <thead>
                    <tr>
                        <th scope="col" class="col-num" title="Consecutivo visual; no es el folio">Núm.</th>
                        <th v-for="c in columnas" :key="c.clave" scope="col" :class="c.clase"
                            :aria-sort="c.orden && orden.campo === c.orden ? (orden.direccion === 'asc' ? 'ascending' : 'descending') : undefined">
                            <button v-if="c.orden" type="button" class="coord-th-boton" @click="ordenar(c.orden)">
                                {{ c.etiqueta }} <span aria-hidden="true">{{ indicadorOrden(c.orden) }}</span>
                            </button>
                            <template v-else>{{ c.etiqueta }}</template>
                        </th>
                        <th scope="col" class="col-acciones">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!cargando && !filas.length">
                        <td :colspan="columnas.length + 2" class="coord-cargando">No hay solicitudes con los criterios seleccionados.</td>
                    </tr>
                    <tr v-for="f in filas" :key="f.folio">
                        <td class="col-num">{{ f.num }}</td>
                        <td class="numero col-folio">{{ f.folio }}</td>
                        <td class="col-nombre">{{ f.nombre || '—' }}</td>
                        <td class="col-zona">
                            <span v-if="f.zona_clasificada">{{ f.zona }}</span>
                            <span v-else class="coord-insignia sin-zona" title="No hay información suficiente para identificar la zona">Sin clasificar</span>
                        </td>
                        <td class="col-institucion">{{ f.institucion || '—' }}</td>
                        <td class="col-facultad">{{ f.facultad || '—' }}</td>
                        <td class="col-tramite">{{ f.tramite }}</td>
                        <td class="col-certificacion">{{ f.certificacion || '—' }}</td>
                        <td class="col-area">{{ f.area || '—' }}</td>
                        <td class="col-personal" :title="f.tipo_personal_descripcion || undefined">{{ f.tipo_personal || '—' }}</td>
                        <td class="col-certificado">{{ f.certificado_historico || '—' }}</td>
                        <td class="col-fecha">{{ f.fecha_envio || '—' }}</td>
                        <td class="col-estado">
                            <span class="coord-insignia" :class="f.estado === 'borrador' ? 'borrador' : 'enviado'">
                                {{ f.estado === 'completado' ? 'Completada' : (f.estado === 'enviado' ? 'Enviada' : 'En borrador') }}
                            </span>
                        </td>
                        <td class="col-acciones"><a :href="`${urlExpediente}/${f.folio}`" class="coord-boton secundario pequeno">Consultar</a></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="meta && meta.ultima_pagina > 1" class="coord-paginacion">
            <span>Página {{ meta.pagina }} de {{ meta.ultima_pagina }}</span>
            <div class="coord-paginacion-botones">
                <button type="button" class="coord-boton secundario" :disabled="meta.pagina <= 1" @click="irA(meta.pagina - 1)">Anterior</button>
                <button type="button" class="coord-boton secundario" :disabled="meta.pagina >= meta.ultima_pagina" @click="irA(meta.pagina + 1)">Siguiente</button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.coord-resumen { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 10px; }
.coord-rango { font-size: 12px; color: #555; }
</style>

<style>
/* COORD-016/017: distribución de columnas y columnas fijas. Especificidad alta para prevalecer sobre coordinacion.css. */
#vue-coordinacion-bandeja { min-width: 0; max-width: 100%; }
.coord-bandeja { min-width: 0; max-width: 100%; }
.coord-bandeja .coord-tabla-contenedor { max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.coord-bandeja table.coord-tabla {
    --w-num: 52px;
    --w-folio: 70px;
    --w-nombre: 220px;
    --fondo-fijo: #fff;
    --fondo-encabezado: var(--anfeca-rosa, #fcf3f3);
    --linea: var(--anfeca-borde, #e6d8da);
    font-size: 13px;
    line-height: 1.3;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
    width: max-content;
    min-width: 100%;
}
.coord-bandeja .coord-tabla th,
.coord-bandeja .coord-tabla td {
    box-sizing: border-box;
    font-size: 13px;
    padding: 6px 8px;
    vertical-align: top;
    text-align: left;
    border-bottom: 1px solid var(--linea);
    overflow-wrap: anywhere;
    white-space: normal;
}
.coord-bandeja .coord-tabla thead th { background: var(--fondo-encabezado); color: var(--anfeca-texto, #26313c); font-weight: 600; }
.coord-bandeja .coord-tabla tbody td { background: var(--fondo-fijo); }
.coord-bandeja .coord-tabla tbody tr:hover td { background: var(--anfeca-rosa, #fcf3f3); }
.coord-bandeja .coord-th-boton { font: inherit; text-align: left; padding: 0; white-space: normal; }

.coord-bandeja .coord-tabla .col-num { width: var(--w-num); min-width: var(--w-num); max-width: var(--w-num); text-align: right; }
.coord-bandeja .coord-tabla .col-folio { width: var(--w-folio); min-width: var(--w-folio); max-width: var(--w-folio); white-space: nowrap; }
.coord-bandeja .coord-tabla .col-nombre { width: var(--w-nombre); min-width: var(--w-nombre); max-width: var(--w-nombre); }
.coord-bandeja .coord-tabla .col-zona { width: 150px; }
.coord-bandeja .coord-tabla .col-institucion { width: 240px; }
.coord-bandeja .coord-tabla .col-facultad { width: 200px; }
.coord-bandeja .coord-tabla .col-tramite { width: 92px; white-space: nowrap; }
.coord-bandeja .coord-tabla .col-certificacion { width: 120px; }
.coord-bandeja .coord-tabla .col-area { width: 200px; }
.coord-bandeja .coord-tabla .col-personal { width: 84px; white-space: nowrap; }
.coord-bandeja .coord-tabla .col-certificado { width: 120px; }
.coord-bandeja .coord-tabla .col-fecha { width: 120px; }
.coord-bandeja .coord-tabla .col-estado { width: 90px; white-space: nowrap; }
.coord-bandeja .coord-tabla .col-acciones { width: 96px; white-space: nowrap; }

/* COORD-017: Núm., Folio y Nombre permanecen visibles al desplazar */
.coord-bandeja .coord-tabla .col-num,
.coord-bandeja .coord-tabla .col-folio,
.coord-bandeja .coord-tabla .col-nombre { position: sticky; z-index: 2; }
.coord-bandeja .coord-tabla .col-num { left: 0; }
.coord-bandeja .coord-tabla .col-folio { left: var(--w-num); }
.coord-bandeja .coord-tabla .col-nombre { left: calc(var(--w-num) + var(--w-folio)); border-right: 2px solid var(--linea); }
.coord-bandeja .coord-tabla thead th.col-num,
.coord-bandeja .coord-tabla thead th.col-folio,
.coord-bandeja .coord-tabla thead th.col-nombre { z-index: 3; }

/* Pantallas pequeñas: solo Núm. y Folio quedan fijos (≈116 px); el nombre se desplaza con la tabla. */
@media (max-width: 720px) {
    .coord-bandeja table.coord-tabla { --w-nombre: 150px; }
    .coord-bandeja .coord-tabla .col-nombre { position: static; border-right: 0; }
}
</style>
