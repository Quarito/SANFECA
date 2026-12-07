<script setup>
/* Campana de avisos internos de antecedentes pendientes (solo superusuario). Sin correo. */
defineProps({ url: { type: String, required: true }, contador: { type: Number, default: null } });
</script>

<template>
    <a :href="url" class="coord-campana" title="Antecedentes pendientes de atención"
       :aria-label="`Antecedentes pendientes: ${contador ?? 'no disponible'}`">
        <span aria-hidden="true">🔔</span>
        <span class="cv-contador-campana" data-contador-antecedentes>{{ contador ?? '!' }}</span>
    </a>
</template>

<style>
.coord-campana { display: inline-flex; align-items: center; gap: 4px; margin-left: auto; margin-right: 12px; color: inherit; text-decoration: none; }
</style>
