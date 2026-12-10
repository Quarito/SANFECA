<script setup>
/*
 * Indicadores de Evaluaciones (OBS-17.2-08). Antes eran Blade estático y quedaban desactualizados hasta recargar (F5).
 * Se actualizan de inmediato cuando EvaluacionesTabla confirma, con una respuesta EXITOSA del servidor, que un expediente pasó de pendiente a evaluado
 * (evento «anfeca:evaluacion-registrada»). Un error, una cancelación o una solicitud duplicada no emiten el evento, por lo que no mueven los contadores.
 * Los valores iniciales siguen viniendo de PostgreSQL (Laravel); el total de expedientes completos no cambia al evaluar.
 */
import { reactive, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    resumen: { type: Object, default: () => ({ completadas: 0, evaluadas: 0, total: 0 }) },
    urls: { type: Object, default: () => ({}) },
});
const r = reactive({ completadas: Number(props.resumen.completadas) || 0, evaluadas: Number(props.resumen.evaluadas) || 0, total: Number(props.resumen.total) || 0 });
const tarjetas = [['Pendientes de evaluación', 'completadas'], ['Con evaluación registrada', 'evaluadas'], ['Expedientes completos', 'total']];

function alRegistrar() {
    if (r.completadas < 1) return;   // nunca negativo ni incremento sin un pendiente que lo respalde
    r.completadas -= 1;
    r.evaluadas += 1;
}
onMounted(() => window.addEventListener('anfeca:evaluacion-registrada', alRegistrar));
onBeforeUnmount(() => window.removeEventListener('anfeca:evaluacion-registrada', alRegistrar));
</script>

<template>
    <div class="ev-indicadores" aria-live="polite">
        <a v-for="[etiqueta, campo] in tarjetas" :key="campo" class="ev-indicador" :href="urls[campo]" :data-indicador="campo">
            <span>{{ etiqueta }}</span>
            <strong>{{ r[campo] }}</strong>
        </a>
    </div>
</template>
