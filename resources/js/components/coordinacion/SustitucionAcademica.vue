<script setup>
/*
 * Sustitución de un documento académico del expediente (título o cédula): PDF nuevo, motivo y confirmación. El documento
 * anterior se conserva; Laravel valida, autoriza y audita (SustitucionAcademicaController).
 */
import { ref, reactive, computed } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import ModalDialogo from '../compartidos/ModalDialogo.vue';
import SelectorPdfAdministrativo from '../compartidos/SelectorPdfAdministrativo.vue';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';

const props = defineProps({ url: { type: String, required: true }, token: { type: String, required: true }, etiqueta: { type: String, required: true } });
const abierto = ref(false); const guardado = ref(false); const archivo = ref(null); const motivo = ref(''); const confirmacion = ref(false);
const aviso = ref('');
const auditoriaPendiente = ref(false);
const { ocupado, mensaje, estado, enviar } = useEnvioAdministrativo();
const archivoOk = computed(() => archivo.value && archivo.value.size > 0 && archivo.value.size <= 5 * 1024 * 1024 && (archivo.value.type === 'application/pdf' || /\.pdf$/i.test(archivo.value.name)));
const puede = computed(() => archivoOk.value && motivo.value.trim().length > 0 && motivo.value.length <= 240 && confirmacion.value && !ocupado.value && !guardado.value);

const recargar = () => window.location.reload();
function abrir() { archivo.value = null; motivo.value = ''; confirmacion.value = false; estado.value = ''; mensaje.value = ''; aviso.value = ''; guardado.value = false; abierto.value = true; }
function cerrar() { if (!ocupado.value) abierto.value = false; }
async function guardar() {
    if (!puede.value) return;
    const f = new FormData(); f.append('token', props.token); f.append('archivo', archivo.value); f.append('motivo', motivo.value.trim()); f.append('confirmacion', '1');
    const r = await enviar(props.url, f);
    if (r?.ok) {
        guardado.value = true;
        auditoriaPendiente.value = r.datos.auditoria_registrada !== true;
        aviso.value = auditoriaPendiente.value ? 'Documento guardado, pero no se confirmó la auditoría institucional. Informe al administrador.' : 'Documento académico sustituido correctamente.';
    }
}
</script>

<template>
    <div class="admin008-academico">
        <button type="button" class="coord-boton secundario pequeno" data-academico-abrir @click="abrir">Sustituir</button>
        <ModalDialogo :abierto="abierto" titulo="Sustituir documento académico" :bloqueado="ocupado" @cerrar="cerrar">
            <p><strong>{{ etiqueta }}</strong></p>
            <p>El documento anterior se conservará. Seleccione el PDF correcto e indique el motivo.</p>
            <form novalidate @submit.prevent="guardar">
                <SelectorPdfAdministrativo etiqueta="Nuevo documento PDF" nombre="archivo" :archivo="archivo" :disabled="guardado || ocupado" @change="archivo = $event.target.files?.[0] ?? null" />
                <label class="cv-campo">Motivo de la sustitución <textarea v-model="motivo" name="motivo" maxlength="240" rows="3" required :disabled="guardado"></textarea></label>
                <label class="cv-confirmacion"><input v-model="confirmacion" type="checkbox" name="confirmacion" :disabled="guardado"> Confirmo que el documento corresponde al solicitante y al estudio registrado.</label>
                <AlertaMensaje v-if="aviso" :tipo="auditoriaPendiente ? 'aviso' : 'exito'" :texto="aviso" />
                <AlertaMensaje v-else-if="estado === 'error'" tipo="error" :texto="mensaje" />
                <div class="cv-acciones">
                    <button type="button" class="coord-boton secundario pequeno" :disabled="ocupado" @click="cerrar">Cancelar</button>
                    <button v-if="!guardado" type="submit" class="coord-boton pequeno" :disabled="!puede">{{ ocupado ? 'Guardando...' : 'Guardar sustitución' }}</button>
                    <button v-else type="button" class="coord-boton secundario pequeno" @click="recargar">Actualizar expediente</button>
                </div>
            </form>
        </ModalDialogo>
    </div>
</template>
