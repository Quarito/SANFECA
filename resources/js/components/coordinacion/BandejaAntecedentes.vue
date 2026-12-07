<script setup>
/*
 * Bandeja interna de antecedentes pendientes (superusuario). Atender y resolver con evidencia mediante fetch JSON; la
 * incidencia nunca se cierra sola. Texto siempre escapado por Vue (sin v-html).
 */
import { ref, reactive } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';

const props = defineProps({ incidencias: { type: Array, default: () => [] } });
const lista = ref(props.incidencias);
const evidencias = reactive({});
const aviso = ref('');
const { ocupado, mensaje, estado, enviar } = useEnvioAdministrativo();

async function accion(i, url, cuerpo = {}) {
    aviso.value = '';
    const r = await enviar(url, cuerpo);
    if (r?.ok) { lista.value = r.datos.incidencias; aviso.value = r.datos.mensaje; delete evidencias[i.id]; }
}
const puedeResolver = (i) => (evidencias[i.id] ?? '').trim().length >= 10 && !ocupado.value;
</script>

<template>
    <section class="coord-panel" data-bandeja-antecedentes>
        <AlertaMensaje v-if="aviso" tipo="exito" :texto="aviso" />
        <AlertaMensaje v-if="estado === 'error'" tipo="error" :texto="mensaje" />
        <p v-if="!lista.length">No hay antecedentes pendientes de atención.</p>
        <div v-else class="cv-tabla-contenedor">
            <table class="coord-tabla">
                <thead><tr><th>Solicitante</th><th>Certificación</th><th>Folio</th><th>Observación</th><th>Recibida</th><th>Estado</th><th>Atención</th></tr></thead>
                <tbody>
                    <tr v-for="i in lista" :key="i.id" :data-incidencia="i.id">
                        <td>{{ i.solicitante }}<br><a :href="i.url_registro">Ver registro</a></td>
                        <td>{{ i.certificacion }}<template v-if="i.organismo"> · {{ i.organismo }}</template></td>
                        <td>
                            <template v-if="i.folio"><a v-if="i.url_certificado" :href="i.url_certificado">{{ i.folio }}</a><span v-else>{{ i.folio }}</span>
                                <small v-if="!i.folio_verificado"> (no verificado)</small></template>
                            <template v-else>—</template>
                        </td>
                        <td>{{ i.observacion }}</td>
                        <td>{{ i.creada_en }}</td>
                        <td>{{ i.estado === 'en_atencion' ? 'En atención' : 'Pendiente' }}</td>
                        <td>
                            <button v-if="i.estado === 'pendiente'" type="button" class="coord-boton" :disabled="ocupado" @click="accion(i, i.url_atender)">Atender</button>
                            <form v-else @submit.prevent="accion(i, i.url_resolver, { evidencia: evidencias[i.id] })">
                                <label class="cv-campo">Evidencia de la atención
                                    <textarea v-model="evidencias[i.id]" rows="3" maxlength="1000" required></textarea>
                                </label>
                                <button type="submit" class="coord-boton" :disabled="!puedeResolver(i)">Resolver</button>
                            </form>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
