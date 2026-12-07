<script setup>
/*
 * Ficha «Formación académica» del expediente con edición directa de la cédula profesional de origen y del último grado y
 * de la adscripción institucional por clave de afiliación; la corrección del título (nivel, área, título, cédula y PDF)
 * se hace con EstudioCorreccion. Declarativo: sin mover nodos. Laravel valida y registra (EdicionFormacionController).
 */
import { ref, reactive, computed } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import { useCampoValidado } from '../../composables/useCampoValidado.js';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';
import IconoLapiz from './IconoLapiz.vue';
import AdscripcionInstitucional from './AdscripcionInstitucional.vue';
import EstudioCorreccion from './EstudioCorreccion.vue';

const props = defineProps({
    solicitudId: { type: Number, required: true },
    estudios: { type: Array, required: true },     // [{ clave, titulo, filas:[{ etiqueta, valor, nota, cedula }] }]
    autorizada: { type: String, default: 'No' },
    institucion: { type: Object, default: null },
    afiliacion: { type: String, default: '' },
    urlInstitucion: { type: String, required: true },
    edicion: { type: Object, default: null },
    resultado: { type: Object, default: null },
});

const editando = ref(false);
const reinicios = ref(0);
const form = ref(null);
const cedulas = reactive({});
const originales = {};
(props.edicion?.cedulas ? Object.entries(props.edicion.cedulas) : []).forEach(([campo, numero]) => { cedulas[campo] = String(numero ?? ''); originales[campo] = String(numero ?? ''); });
const confirmacion = ref(false);
const numeroInstitucion = ref(props.afiliacion);
const estadoInstitucion = ref('');
const { ocupado, mensaje, estado, enviar } = useEnvioAdministrativo();
const campos = Object.fromEntries(Object.keys(cedulas).map((c) => [c, useCampoValidado('cedula', cedulas[c])]));
const aviso = props.resultado ? `${props.resultado.mensaje}${props.resultado.campos?.length ? ` Campos actualizados: ${props.resultado.campos.join(', ')}.` : ''}` : '';

const modificados = computed(() => [...Object.keys(campos).filter((c) => campos[c].valor.value !== originales[c]),
    ...(numeroInstitucion.value !== props.afiliacion ? ['institucion'] : [])]);
const hayErrores = computed(() => Object.values(campos).some((c) => c.error.value) || ['invalida', 'error', 'buscando'].includes(estadoInstitucion.value));
const puedeGuardar = computed(() => editando.value && modificados.value.length > 0 && !hayErrores.value && confirmacion.value && !ocupado.value);

function cancelar() { numeroInstitucion.value = props.afiliacion; reinicios.value++; Object.keys(campos).forEach((c) => campos[c].reiniciar(originales[c])); confirmacion.value = false; estado.value = ''; mensaje.value = ''; editando.value = false; }
async function guardar() {
    if (!puedeGuardar.value) return;
    Object.values(campos).forEach((c) => c.validarAhora());
    const f = new FormData(form.value);   // incluye numero_afiliacion del componente de adscripción (asociado por form=)
    Object.entries(campos).forEach(([c, campo]) => f.set(`datos[${c}]`, campo.valor.value));
    const r = await enviar(props.edicion.url, f);
    if (r?.ok) window.location.reload();
}
</script>

<template>
    <section class="coord-panel exp11-formacion" aria-labelledby="exp11-titulo">
        <h2 id="exp11-titulo" class="admin001-encabezado">
            <span>Formación académica</span>
            <button v-if="edicion" type="button" class="admin001-edicion" data-seccion="formacion_academica" title="Editar formación académica"
                    :aria-expanded="editando" aria-label="Habilitar edición: Formación académica" :disabled="ocupado" @click="editando ? cancelar() : (editando = true)">
                <IconoLapiz />
            </button>
        </h2>
        <AlertaMensaje v-if="aviso" tipo="exito" :texto="aviso" />

        <form id="admin006-directo" ref="form" novalidate @submit.prevent="guardar">
            <input v-if="edicion" type="hidden" name="token" :value="edicion.token">
            <div class="exp11-estudios">
                <section v-for="e in estudios" :key="e.clave" class="exp11-estudio">
                    <h3>{{ e.titulo }}</h3>
                    <dl class="exp11-datos">
                        <div v-for="(fila, i) in e.filas" :key="i">
                            <dt :class="{ 'cv-etiqueta-modificada': editando && fila.campo && campos[fila.campo]?.valor.value !== originales[fila.campo] }">{{ fila.etiqueta }}</dt>
                            <dd>
                                <template v-if="editando && fila.campo && campos[fila.campo]">
                                    <input v-model="campos[fila.campo].valor.value" :name="`datos[${fila.campo}]`" type="text" class="cv-en-sitio" :aria-label="fila.etiqueta"
                                           :class="{ 'cv-modificado': campos[fila.campo].valor.value !== originales[fila.campo] }" :maxlength="campos[fila.campo].maxlength" autocomplete="off"
                                           @input="campos[fila.campo].alEscribir" @blur="campos[fila.campo].alSalir">
                                    <small v-if="campos[fila.campo].error.value" class="cv-error">{{ campos[fila.campo].error.value }}</small>
                                </template>
                                <template v-else>{{ fila.valor }} <small v-if="fila.nota">({{ fila.nota }})</small></template>
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>
            <dl class="exp11-datos exp11-autorizacion">
                <div><dt>Autorizada por el solicitante<span v-if="editando" class="cv-candado" title="Solo consulta" aria-label="Solo consulta">🔒</span></dt><dd>{{ autorizada }}</dd></div>
            </dl>

            <AdscripcionInstitucional :key="reinicios" :institucion-guardada="institucion" :numero-inicial="afiliacion" :url="urlInstitucion"
                                      titulo="Adscripción institucional" form-id="admin006-directo" :bloqueada="!editando" @numero="numeroInstitucion = $event" @estado="estadoInstitucion = $event" />

            <div v-if="editando && edicion" class="cv-edicion-ficha">
                <label class="cv-confirmacion"><input v-model="confirmacion" type="checkbox" name="confirmacion" value="1"> Confirmo que los cambios corresponden a los documentos del expediente.</label>
                <AlertaMensaje v-if="estado === 'error'" tipo="error" :texto="mensaje" />
                <div class="cv-acciones">
                    <span class="cv-contador" role="status">{{ modificados.length === 0 ? 'Sin cambios' : `${modificados.length} campo(s) modificado(s)` }}</span>
                    <button type="button" class="coord-boton secundario" :disabled="ocupado" @click="cancelar">Cancelar</button>
                    <button type="submit" class="coord-boton" :disabled="!puedeGuardar">{{ ocupado ? 'Guardando…' : 'Guardar cambios' }}</button>
                </div>
            </div>
        </form>

        <EstudioCorreccion v-if="editando && edicion?.estudios" :url="edicion.url" :catalogo="edicion.estudios" :solicitud-id="solicitudId" />
    </section>
</template>
