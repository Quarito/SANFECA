<script setup>
/* F17-02 · Incidencias técnicas CALCULADAS (sin tickets ni repositorio nuevo): gravedad, estado, evidencia y seguimiento. */
import { computed, ref } from 'vue';

const props = defineProps({ incidencias: { type: Object, required: true } });
const gravedad = ref('');
const lista = computed(() => props.incidencias.datos.filter((i) => !gravedad.value || i.gravedad === gravedad.value));
</script>

<template>
    <section class="adm" aria-labelledby="inc-t">
        <h1 id="inc-t">Incidencias técnicas</h1>
        <p class="adm-nota">Se calculan a partir de los diagnósticos del sistema en cada consulta; no hay tickets ni almacenamiento propio. La evidencia no contiene contraseñas, hashes, tokens ni datos personales.</p>
        <div class="adm-resumen"><span class="coord-insignia adm-error">Altas: {{ incidencias.resumen.alta }}</span> <span class="coord-insignia adm-aviso">Medias: {{ incidencias.resumen.media }}</span> <span class="coord-insignia adm-ok">Bajas: {{ incidencias.resumen.baja }}</span>
            <label>Gravedad <select v-model="gravedad"><option value="">Todas</option><option value="alta">Alta</option><option value="media">Media</option><option value="baja">Baja</option></select></label></div>
        <div class="adm-scroll"><table class="coord-tabla"><thead><tr><th>Gravedad</th><th>Estado</th><th>Incidencia</th><th>Evidencia</th><th>Seguimiento</th></tr></thead>
            <tbody><tr v-for="(i, n) in lista" :key="i.codigo + n" :data-gravedad="i.gravedad"><td><span class="coord-insignia" :class="i.gravedad === 'alta' ? 'adm-error' : i.gravedad === 'media' ? 'adm-aviso' : 'adm-ok'">{{ i.gravedad }}</span></td><td>{{ i.estado }}</td><td>{{ i.titulo }}<small> · {{ i.codigo }}</small></td><td>{{ i.evidencia }}</td><td>{{ i.seguimiento }}</td></tr>
                <tr v-if="!lista.length"><td colspan="5">Sin incidencias abiertas.</td></tr></tbody></table></div>
    </section>
</template>

<style scoped>
.adm h1 { font-size: 1.25rem; color: #8a1c2b; margin: 0 0 4px; } .adm-nota { color: #555; font-size: 13px; margin: 0 0 12px; }
.adm-resumen { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; } .adm-scroll { overflow-x: auto; }
.adm-ok { background: #e8f5ea; color: #1e5a26; } .adm-aviso { background: #fff3d6; color: #946200; } .adm-error { background: #fdecee; color: #8a1c2b; } small { color: #777; }
</style>
