<script setup>
defineProps({ tipo: { type: String, default: 'info' }, texto: { type: String, default: '' } });
</script>

<template>
    <p v-if="texto" class="anfeca-alerta" :class="`anfeca-alerta--${tipo}`" :role="tipo === 'error' ? 'alert' : 'status'">
        {{ texto }}
    </p>
</template>
