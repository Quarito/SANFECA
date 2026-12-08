<script setup>
defineProps({ ligas: { type: Array, default: () => [] } });
function urlSegura(valor) {
    try {
        const u = new URL(valor);
        return ['https:', 'http:'].includes(u.protocol) ? u.href : null;
    } catch { return null; }
}
</script>
<template>
    <div v-if="ligas.length" class="exp117-ligas">
        <div v-for="(liga, i) in ligas" :key="i" class="exp117-linea">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7 .5l4-4a5 5 0 0 0-7-7l-2 2M14 11a5 5 0 0 0-7-.5l-4 4a5 5 0 0 0 7 7l2-2"/></svg>
            <strong>Liga de evidencias:</strong>
            <span v-if="ligas.length > 1">{{ liga.etiqueta }} ·</span>
            <a v-if="liga.estado === 'disponible' && urlSegura(liga.url)" :href="urlSegura(liga.url)" target="_blank" rel="noopener noreferrer" :aria-label="'Consultar evidencias: ' + liga.etiqueta">Consultar evidencias ↗</a>
            <span v-else>{{ liga.estado === 'registrada' ? 'Registrada' : 'Pendiente o no disponible' }}</span>
        </div>
    </div>
</template>
<style scoped>
.exp117-ligas { margin: 5px 0; font-size: 12px; line-height: 1.4; }
.exp117-linea { display: flex; align-items: center; flex-wrap: wrap; gap: 5px; }
.exp117-linea svg, .exp117-linea a { color: #225b8a; }
.exp117-linea a { text-decoration: underline; font-weight: 600; }
.exp117-linea a:focus-visible { outline: 2px solid #225b8a; outline-offset: 2px; }
</style>
