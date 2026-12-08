<script setup>
/*
 * Ficha «Formación académica» del expediente con edición directa de la cédula profesional de origen y del último grado y
 * de la adscripción institucional; EstudioCorreccion edita nivel, área, título y PDF en el recuadro correspondiente.
 * Un solo formulario y guardado; Laravel conserva sus operaciones y validaciones.
 */
import { ref, reactive, computed, watch } from 'vue';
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
    documentos: { type: Object, default: () => ({}) },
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
const estadoEstudios = reactive({});
const componentes = {};
const campoPorPapel = { origen: 'cedula_origen_numero', ultimo: 'cedula_ultimo_grado_numero' };
function admiteEstudio(e) {
    const c = props.edicion?.estudios;
    return !!(c?.[`${e.clave}_actual`] && c?.[`token_${e.clave}`] && e.filas.some(f => f.etiqueta.startsWith('Cédula profesional')));
}
const especiales = computed(() => Object.keys(estadoEstudios).filter(p => estadoEstudios[p]?.especial));
const conflicto = computed(() => especiales.value.length > 1 || (especiales.value.length === 1 && modificados.value.some(c => c !== campoPorPapel[especiales.value[0]])));
const hayErrores = computed(() => Object.values(campos).some((c) => c.error.value) || ['invalida', 'error', 'buscando'].includes(estadoInstitucion.value));
const puedeGuardar = computed(() => editando.value && !conflicto.value && !hayErrores.value && confirmacion.value && !ocupado.value && (especiales.value.length === 1 ? estadoEstudios[especiales.value[0]]?.valido : modificados.value.length > 0));
watch(modificados, () => { confirmacion.value = false; });
function cancelar() {
    numeroInstitucion.value = props.afiliacion; estadoInstitucion.value = ''; reinicios.value++;
    Object.keys(campos).forEach(c => campos[c].reiniciar(originales[c]));
    Object.keys(estadoEstudios).forEach(p => delete estadoEstudios[p]);
    confirmacion.value = false; estado.value = ''; mensaje.value = ''; editando.value = false;
}
async function guardar() {
    if (!puedeGuardar.value) return;
    if (especiales.value.length === 1) {
        const f = componentes[especiales.value[0]]?.datos();
        if (!f) return;
        const r = await enviar(props.edicion.url, f);
        if (r?.ok) {
            if (r.datos.auditoria_registrada !== true) {
                window.alert('Estudio guardado. No se confirmó la auditoría institucional de esta corrección.');
            }
            window.location.reload();
        }
        return;
    }
    const validos = Object.keys(campos).filter(c => modificados.value.includes(c)).map(c => campos[c].validarAhora());
    if (validos.some(v => !v)) return;
    const f = new FormData(form.value);
    Object.entries(campos).forEach(([c, campo]) => f.set(`datos[${c}]`, campo.valor.value));
    const r = await enviar(props.edicion.url, f, { sinSeguir: true });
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
                    <EstudioCorreccion v-if="editando && admiteEstudio(e)" :key="`${e.clave}-${reinicios}`"
                        :ref="el => { componentes[e.clave] = el; }" :papel="e.clave" :catalogo="edicion.estudios" :filas="e.filas"
                        :campo-cedula="campos[campoPorPapel[e.clave]] || null" :documentos="documentos" :ocupado="ocupado"
                        @estado="estadoEstudios[e.clave] = $event" @cambio="confirmacion = false" />
                    <dl v-else class="exp11-datos">
                        <div v-for="(fila, i) in e.filas" :key="i">
                            <dt :class="{ 'cv-etiqueta-modificada': editando && fila.campo && campos[fila.campo]?.valor.value !== originales[fila.campo] }">{{ fila.etiqueta }}</dt>
                            <dd>
                                <template v-if="editando && fila.campo && campos[fila.campo]">
                                    <input v-model="campos[fila.campo].valor.value" :name="`datos[${fila.campo}]`" type="text" class="cv-en-sitio" :aria-label="fila.etiqueta"
                                           :class="{ 'cv-modificado': campos[fila.campo].valor.value !== originales[fila.campo] }" autocomplete="off"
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
                                      titulo="Adscripción institucional" form-id="admin006-directo" :bloqueada="!editando || ocupado" @numero="numeroInstitucion = $event" @estado="estadoInstitucion = $event" />

            <div v-if="editando && edicion" class="cv-edicion-ficha">
                <label class="cv-confirmacion"><input v-model="confirmacion" type="checkbox" name="confirmacion" value="1"> {{ especiales.length ? 'Confirmo que el título, la cédula y los documentos corresponden a la misma persona y estudio.' : 'Confirmo que los cambios corresponden a los documentos del expediente.' }}</label>
                <AlertaMensaje v-if="conflicto" tipo="aviso" texto="Corrija un solo estudio por guardado. Guarde o cancele primero los cambios de otros campos o de institución." />
                <AlertaMensaje v-if="estado === 'error'" tipo="error" :texto="mensaje" />
                <div class="cv-acciones">
                    <span class="cv-contador" role="status">{{ especiales.length ? 'Corrección de estudio académico' : modificados.length === 0 ? 'Sin cambios' : `${modificados.length} campo(s) modificado(s)` }}</span>
                    <button type="button" class="coord-boton secundario" :disabled="ocupado" @click="cancelar">Cancelar</button>
                    <button type="submit" class="coord-boton" :disabled="!puedeGuardar">{{ ocupado ? 'Guardando…' : 'Guardar cambios' }}</button>
                </div>
            </div>
        </form>

    </section>
</template>
