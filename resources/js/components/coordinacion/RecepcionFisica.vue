<script setup>
/*
 * Recepción documental física integrada en el expediente (documentos 6 «Fotografías físicas» y 7 «Comprobante de pago
 * original», estado Completado). Presentación y captura en Vue; Laravel valida, autoriza y registra de forma
 * transaccional e idempotente (ExpedienteController::confirmarRecepcion). No evalúa.
 */
import { ref, computed, reactive } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';

const props = defineProps({
    estado: { type: Object, default: null },
    puedeConfirmar: Boolean,
    error: { type: String, default: null },
    url: { type: String, required: true },
    mensajeInicial: { type: String, default: '' },
});

const actual = ref(props.estado);
const formulario = reactive({ fotografias: false, pago_original: false, confirmacion: false, observacion: '' });
const { ocupado, mensaje, estado: resultado, enviar } = useEnvioAdministrativo();
const exito = ref(props.mensajeInicial);

const documentos = computed(() => Object.entries(actual.value?.documentos ?? {}).map(([tipo, d]) => ({ tipo, ...d })));
const recibidos = computed(() => documentos.value.filter((d) => d.entregado).length);
const completa = computed(() => actual.value?.completada === true);
const recibido = (tipo) => actual.value?.documentos?.[tipo]?.entregado === true;
const puedeEnviar = computed(() => ((formulario.fotografias && !recibido(6)) || (formulario.pago_original && !recibido(7))) && formulario.confirmacion
    && formulario.observacion.length <= 220 && !ocupado.value);

async function confirmar() {
    if (!puedeEnviar.value) return;
    exito.value = '';
    const r = await enviar(props.url, { ...formulario });
    if (r?.ok) {
        actual.value = r.datos.estado;
        exito.value = r.datos.mensaje;
        Object.assign(formulario, { fotografias: false, pago_original: false, confirmacion: false, observacion: '' });
    }
}
</script>

<template>
    <section v-if="estado || error" id="recepcion-fisica" class="coord-panel rf-panel" aria-labelledby="titulo-recepcion-fisica">
        <div class="rf-encabezado">
            <h2 id="titulo-recepcion-fisica">Recepción de documentación física</h2>
            <small v-if="actual" aria-live="polite">{{ recibidos }} de 2 requisitos recibidos</small>
        </div>

        <AlertaMensaje v-if="exito" tipo="exito" :texto="exito" />
        <AlertaMensaje v-if="error" tipo="aviso" :texto="error" />

        <template v-else-if="actual">
            <div class="rf-documentos">
                <article v-for="d in documentos" :key="d.tipo" class="rf-documento" :class="{ 'rf-recibido': d.entregado }">
                    <strong>{{ d.descripcion }}</strong>
                    <span class="rf-insignia">{{ d.entregado ? 'Recibido' : 'Pendiente' }}</span>
                    <small v-if="d.entregado && d.fecha">{{ d.fecha }} {{ d.hora }}</small>
                    <small v-if="d.entregado && d.observacion" class="rf-observacion">{{ d.observacion }}</small>
                </article>
            </div>

            <p v-if="completa" class="rf-completa">Recepción física completada.</p>

            <form v-else-if="puedeConfirmar && actual.enviada" class="rf-formulario" @submit.prevent="confirmar" novalidate>
                <label class="cv-confirmacion"><input type="checkbox" name="fotografias" :disabled="recibido(6) || ocupado" :checked="recibido(6) || formulario.fotografias" @change="formulario.fotografias = $event.target.checked"> {{ recibido(6) ? 'Fotografías físicas recibidas' : 'Recibí las fotografías físicas' }}</label>
                <label class="cv-confirmacion"><input type="checkbox" name="pago_original" :disabled="recibido(7) || ocupado" :checked="recibido(7) || formulario.pago_original" @change="formulario.pago_original = $event.target.checked"> {{ recibido(7) ? 'Comprobante de pago original recibido' : 'Recibí el comprobante de pago original' }}</label>
                <label class="cv-campo">Observación (opcional, máximo 220 caracteres)
                    <input v-model="formulario.observacion" type="text" name="observacion" maxlength="220">
                </label>
                <label class="cv-confirmacion"><input v-model="formulario.confirmacion" type="checkbox" name="confirmacion"> Confirmo la recepción documental.</label>
                <AlertaMensaje v-if="resultado === 'error'" tipo="error" :texto="mensaje" />
                <div class="cv-acciones">
                    <button type="submit" class="coord-boton" :disabled="!puedeEnviar">
                        {{ ocupado ? 'Guardando…' : 'Guardar recepción' }}
                    </button>
                </div>
            </form>
        </template>
    </section>
</template>

<style>
.rf-encabezado h2 { color: #a51c30; }
.rf-observacion { flex-basis:100%; overflow-wrap:anywhere; }
.rf-encabezado { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
.rf-documentos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin: 8px 0; }
.rf-documento { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; border: 1px solid #d9d9d9; border-radius: 6px; padding: 8px 12px; background: #fafafa; font-size: 13px; }
.rf-recibido { border-color: #27804c; background: #f1faf4; }
.rf-insignia { font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 9px; background: #e5e5e5; }
.rf-recibido .rf-insignia { background: #27804c; color: #fff; }
.rf-completa { margin: 6px 0; color: #245c38; font-size: 13px; }
.rf-formulario { display: grid; gap: 4px; max-width: 520px; }
@media (max-width: 640px) { .rf-documentos { grid-template-columns: 1fr; } }
</style>
