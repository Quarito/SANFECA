<script setup>
import { ref, watch, computed } from 'vue';
const props = defineProps({ etiqueta: { type: String, default: 'Nuevo documento PDF' }, nombre: { type: String, default: 'archivo' }, archivo: { default: null }, disabled: Boolean });
const emit = defineEmits(['change']);
const entrada = ref(null);
const error = computed(() => props.archivo && (props.archivo.size <= 0 || props.archivo.size > 5 * 1024 * 1024 || !(props.archivo.type === 'application/pdf' || /\.pdf$/i.test(props.archivo.name))));
watch(() => props.archivo, v => { if (!v && entrada.value) entrada.value.value = ''; });
function seleccionar(e) { emit('change', e); }
</script>
<template>
    <div class="exp118-selector">
        <span class="exp118-etiqueta">{{ etiqueta }}</span>
        <label class="exp118-carga" :class="{'exp118-deshabilitada': disabled}">
            <svg width="22" height="25" viewBox="0 0 24 28" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M4 1h10l6 6v20H4zM14 1v7h6M12 22V11m-4 4 4-4 4 4"/></svg>
            <span class="exp118-texto"><strong>{{ archivo ? archivo.name : 'Seleccionar documento PDF' }}</strong><small>PDF exclusivamente · Máximo 5 MB</small></span>
            <span class="exp118-accion">{{ archivo ? 'Cambiar' : 'Añadir' }}</span>
            <input ref="entrada" type="file" :name="nombre" accept=".pdf,application/pdf" :aria-label="etiqueta" :disabled="disabled" required @change="seleccionar">
        </label>
        <small v-if="error" class="exp118-error" role="alert">Seleccione un PDF válido de máximo 5 MB.</small>
    </div>
</template>
<style scoped>
.exp118-selector { display:grid; gap:3px; margin:5px 0 8px; min-width:0; }
.exp118-etiqueta { font-size:13px; }
.exp118-carga { position:relative; display:flex; align-items:center; gap:9px; padding:7px 10px; border:1px solid #d6a1aa; border-radius:5px; color:#a51c30; background:#fffafa; cursor:pointer; min-width:0; }
.exp118-carga:focus-within { outline:2px solid #a51c30; outline-offset:2px; }
.exp118-carga svg { flex:none; }
.exp118-texto { display:grid; gap:2px; flex:1; min-width:0; overflow-wrap:anywhere; font-size:13px; }
.exp118-texto small { color:#555; font-size:11px; }
.exp118-accion { border:1px solid #bd6675; border-radius:4px; padding:3px 8px; font-size:12px; flex:none; }
.exp118-carga input { position:absolute !important; inset:0; width:100% !important; height:100% !important; opacity:0; cursor:pointer; margin:0 !important; }
.exp118-deshabilitada { opacity:.6; cursor:default; }
.exp118-error { color:#a51c30; font-size:12px; }
</style>
