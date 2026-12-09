<script setup>
/* F17-02 · Seguimiento técnico (solo lectura): estados BO/EN/CO, zonas, once etapas, documentos, acuses y registros. */
import { computed, ref } from 'vue';

const props = defineProps({ seguimiento: { type: Object, required: true } });
const etq = { BO: 'En borrador (BO)', EN: 'Enviadas (EN)', CO: 'Completadas (CO)', SIN_SOLICITUD: 'Sin solicitud' };
const filtroEstado = ref('');
const zonas = computed(() => Object.entries(props.seguimiento.por_zona));
const filas = computed(() => props.seguimiento.filas.filter((f) => !filtroEstado.value || f.estado === filtroEstado.value));
const estados = computed(() => [...new Set(props.seguimiento.filas.map((f) => f.estado))]);
</script>

<template>
    <section class="adm" aria-labelledby="seg-t">
        <h1 id="seg-t">Seguimiento</h1>
        <p class="adm-nota">{{ seguimiento.nota }}</p>
        <div class="adm-tarjetas">
            <article v-for="(n, k) in seguimiento.por_estado" :key="k" class="adm-tarjeta"><span>{{ etq[k] }}</span><strong :data-seg="k">{{ n }}</strong></article>
            <article class="adm-tarjeta"><span>Documentos registrados</span><strong>{{ seguimiento.documentos.registrados }}</strong></article>
            <article class="adm-tarjeta"><span>Acuses (enviadas)</span><strong>{{ seguimiento.acuses.con_acuse ?? '—' }} / {{ seguimiento.acuses.enviadas }}</strong><small v-if="seguimiento.acuses.sin_acuse">{{ seguimiento.acuses.sin_acuse }} sin acuse</small></article>
        </div>
        <div class="adm-columnas">
            <div class="adm-panel"><h2>Las once etapas (registros con la etapa completada)</h2>
                <table class="coord-tabla"><thead><tr><th>Etapa</th><th class="numero">Completadas</th></tr></thead>
                    <tbody><tr v-for="e in seguimiento.etapas" :key="e.clave"><td>{{ e.etapa }}</td><td class="numero">{{ e.completadas }}</td></tr></tbody></table></div>
            <div class="adm-panel"><h2>Solicitudes por zona</h2>
                <table class="coord-tabla"><thead><tr><th>Zona</th><th class="numero">Registros</th></tr></thead>
                    <tbody><tr v-for="[z, n] in zonas" :key="z"><td>{{ z }}</td><td class="numero">{{ n }}</td></tr></tbody></table></div>
        </div>
        <div class="adm-panel adm-ancho" data-bloque="incidencias"><h2>Incidencias operativas ({{ seguimiento.incidencias.datos.length }})</h2>
            <p class="adm-nota">Se calculan en cada consulta; no hay tickets ni almacenamiento propio. Gravedad: {{ seguimiento.incidencias.resumen.alta }} alta(s), {{ seguimiento.incidencias.resumen.media }} media(s).</p>
            <div class="adm-scroll"><table class="coord-tabla"><thead><tr><th>Gravedad</th><th>Incidencia</th><th>Evidencia</th><th>Seguimiento sugerido</th></tr></thead>
                <tbody><tr v-for="(i, n) in seguimiento.incidencias.datos" :key="i.codigo + n" :data-gravedad="i.gravedad"><td>{{ i.gravedad }}</td><td>{{ i.titulo }}</td><td>{{ i.evidencia }}</td><td>{{ i.seguimiento }}</td></tr>
                    <tr v-if="!seguimiento.incidencias.datos.length"><td colspan="4">Sin incidencias operativas.</td></tr></tbody></table></div></div>
        <div class="adm-panel adm-ancho"><h2>Registros ({{ filas.length }})</h2>
            <label>Estado general <select v-model="filtroEstado"><option value="">Todos</option><option v-for="e in estados" :key="e" :value="e">{{ e }}</option></select></label>
            <div class="adm-scroll"><table class="coord-tabla"><thead><tr><th>Folio</th><th>Cuenta</th><th>Zona</th><th>Trámite</th><th>Estado</th><th>Etapa actual</th><th class="numero">Avance</th></tr></thead>
                <tbody><tr v-for="f in filas" :key="f.usuario_id"><td>{{ f.folio ?? '—' }}</td><td>#{{ f.usuario_id }}</td><td>{{ f.zona ?? '—' }}</td><td>{{ f.tipo ?? '—' }}</td><td>{{ f.estado }}</td><td>{{ f.etapa_actual }}</td><td class="numero">{{ f.completadas }}/{{ f.total }} · {{ f.avance }} %</td></tr>
                    <tr v-if="!filas.length"><td colspan="7">Sin registros.</td></tr></tbody></table></div></div>
    </section>
</template>

<style scoped>
.adm h1 { font-size: 1.25rem; color: #8a1c2b; margin: 0 0 4px; } .adm-nota { color: #555; font-size: 13px; margin: 0 0 12px; }
.adm-tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
.adm-tarjeta { background: #fff; border: 1px solid #e3d9da; border-radius: 6px; padding: 12px; display: grid; gap: 4px; } .adm-tarjeta span { font-size: 12px; color: #555; }
.adm-tarjeta strong { font-size: 1.5rem; color: #8a1c2b; } .adm-tarjeta small { color: #777; }
.adm-columnas { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; margin-bottom: 12px; }
.adm-panel { background: #fff; border: 1px solid #e3d9da; border-radius: 6px; padding: 12px; } .adm-panel h2 { font-size: 1rem; margin: 0 0 8px; }
.adm-scroll { overflow-x: auto; margin-top: 8px; }
</style>
