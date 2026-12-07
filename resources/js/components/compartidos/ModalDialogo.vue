<script setup>
import { ref, watch, onMounted, nextTick } from 'vue';

const props = defineProps({ abierto: Boolean, titulo: { type: String, default: '' }, bloqueado: Boolean });
const emit = defineEmits(['cerrar']);
const dialogo = ref(null);

watch(() => props.abierto, async (valor) => {
    await nextTick();
    if (!dialogo.value) return;
    if (valor && !dialogo.value.open) dialogo.value.showModal();
    if (!valor && dialogo.value.open) dialogo.value.close();
});
onMounted(() => { if (props.abierto) dialogo.value?.showModal(); });
// Esc cierra solo si no hay una operación en curso.
const alCancelar = (e) => { if (props.bloqueado) e.preventDefault(); else emit('cerrar'); };
</script>

<template>
    <dialog ref="dialogo" class="cv-dialogo" :aria-label="titulo" @cancel="alCancelar">
        <div class="cv-dialogo-cuerpo">
            <h3 v-if="titulo">{{ titulo }}</h3>
            <slot />
        </div>
    </dialog>
</template>
