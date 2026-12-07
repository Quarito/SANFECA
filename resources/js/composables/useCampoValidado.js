import { ref, computed, watch } from 'vue';
import { filtrarEntrada, normalizarSalida, errorCampo, LIMITES } from '../utilidades/validacionesCaptura.js';

/** Campo de captura con las reglas de Coordinación: filtra al escribir, normaliza al salir y expone el error. */
export function useCampoValidado(campo, inicial = '') {
    const valor = ref(inicial);
    const editado = ref(false);
    const error = computed(() => (editado.value ? errorCampo(campo, valor.value) : ''));
    // Filtrado síncrono: no depende del orden entre v-model y @input.
    watch(valor, (v) => { const f = filtrarEntrada(campo, v); if (f !== v) valor.value = f; }, { flush: 'sync' });

    return {
        valor,
        error,
        maxlength: LIMITES[campo],
        alEscribir() { editado.value = true; },
        alSalir() { if (editado.value) valor.value = normalizarSalida(campo, valor.value); },
        validarAhora() { editado.value = true; valor.value = normalizarSalida(campo, valor.value); return errorCampo(campo, valor.value) === ''; },
        reiniciar(v = inicial) { valor.value = v; editado.value = false; },
    };
}
