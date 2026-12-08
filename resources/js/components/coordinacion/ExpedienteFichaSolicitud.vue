<script setup>
/*
 * Ficha «Datos de solicitud» del expediente, con edición DIRECTAMENTE en los campos (sin mover nodos del DOM):
 *  · tipo de trámite y número de certificado histórico → corrección de modalidad o de antecedente (operaciones atómicas
 *    de Laravel con motivo y confirmación);
 *  · organismo de pertenencia, área y tipo de personal → edición directa.
 * Un solo flujo a la vez: no se mezclan cambios directos con una corrección de modalidad/antecedente. Laravel valida,
 * autoriza y registra de forma definitiva; la página se recarga tras guardar para mostrar el estado autorizado.
 */
import { ref, reactive, computed } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import { useCampoValidado } from '../../composables/useCampoValidado.js';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';
import IconoLapiz from './IconoLapiz.vue';

const props = defineProps({
    solicitud: { type: Object, required: true },
    edicion: { type: Object, default: null },      // null = sin permiso de edición
    resultado: { type: Object, default: null },    // flash de la última edición directa
});

const editando = ref(false);
const directo = reactive({
    organismo: String(props.edicion?.directo?.organismo?.actual ?? ''),
    area: String(props.edicion?.directo?.area?.actual ?? ''),
    tipo_personal: String(props.edicion?.directo?.tipo_personal?.actual ?? ''),
});
const original = { ...directo };
const tipoActual = props.solicitud.tipo_tramite;
const tipoNuevo = ref(tipoActual);
const campoNumero = useCampoValidado('numero_certificado', props.solicitud.certificado_historico ?? '');
const numeroOriginal = props.solicitud.certificado_historico ?? '';
const aux = reactive({ inciso: '', liga: '', motivo: '', confirmacion: false });
const { ocupado, mensaje, estado, enviar } = useEnvioAdministrativo();
const confirmacionFormacion = ref(false);
const aviso = ref(props.resultado ? `${props.resultado.mensaje}${props.resultado.campos?.length ? ` Campos actualizados: ${props.resultado.campos.join(', ')}.` : ''}` : '');

const cambiaTipo = computed(() => tipoNuevo.value !== tipoActual);
const cambiaNumero = computed(() => !cambiaTipo.value && tipoActual === 'refrendo' && campoNumero.valor.value !== numeroOriginal);
const operacion = computed(() => (!editando.value ? null : cambiaTipo.value ? 'modalidad' : cambiaNumero.value ? 'antecedente' : null));
const cambiosDirectos = computed(() => Object.keys(directo).filter((k) => directo[k] !== original[k]));
const conflicto = computed(() => operacion.value !== null && cambiosDirectos.value.length > 0);
const mostrarNumero = computed(() => editando.value && tipoNuevo.value === 'refrendo');
const textoTipo = { refrendo: 'Refrendo', inicial: 'Primera vez' };
const modalidadDestino = props.edicion?.modalidad?.destino;

const motivoOk = computed(() => aux.motivo.trim().length >= 10 && aux.motivo.length <= 240);
const numeroOk = computed(() => /^\d{1,7}$/.test(campoNumero.valor.value) && Number(campoNumero.valor.value) > 0);
const puedeGuardar = computed(() => {
    if (!editando.value || ocupado.value || conflicto.value) return false;
    if (operacion.value === 'modalidad') {
        return motivoOk.value && aux.confirmacion
            && (tipoNuevo.value !== 'refrendo' || numeroOk.value)
            && (
                (tipoNuevo.value === 'refrendo' && String(aux.inciso ?? '').trim() !== '')
                || (/^https?:\/\/\S+$/i.test(aux.liga) && aux.liga.length <= 300)
            );
    }
    if (operacion.value === 'antecedente') return motivoOk.value && aux.confirmacion && numeroOk.value;
    return cambiosDirectos.value.length > 0;
});

function cancelar() {
    Object.assign(directo, original); tipoNuevo.value = tipoActual; campoNumero.reiniciar(numeroOriginal);
    Object.assign(aux, { inciso: '', liga: '', motivo: '', confirmacion: false }); estado.value = ''; mensaje.value = ''; editando.value = false;
}

async function guardar() {
    if (!puedeGuardar.value) return;
    let url; let cuerpo;
    if (operacion.value === 'modalidad') {
        url = props.edicion.modalidad.url;
        cuerpo = { token: props.edicion.modalidad.token, modalidad: tipoNuevo.value, motivo: aux.motivo.trim(), confirmacion: true,
            ...(tipoNuevo.value === 'refrendo'
                ? { numero_certificado: campoNumero.valor.value, inciso: aux.inciso }
                : {}),
            ...((tipoNuevo.value === 'inicial'
                || (tipoNuevo.value === 'refrendo' && String(aux.inciso ?? '').trim() === ''))
                ? { liga: aux.liga.trim() } : {}) };
    } else if (operacion.value === 'antecedente') {
        url = props.edicion.antecedente.url;
        cuerpo = { numero_anterior: props.edicion.antecedente.numero_anterior,
            numero_certificado: campoNumero.valor.value, motivo: aux.motivo.trim(), confirmacion: true };
    } else {
        url = props.edicion.directo.url;
        // Formulario (no JSON): el servidor delega cada campo en una solicitud derivada que solo lee datos de formulario.
        cuerpo = new FormData();
        cuerpo.append('token', props.edicion.directo.token);
        cambiosDirectos.value.forEach((k) => cuerpo.append(`datos[${k}]`, directo[k]));
    }
    const r = await enviar(url, cuerpo, { sinSeguir: operacion.value === null });
    if (r?.ok) window.location.reload();   // el expediente se recarga con el estado autorizado y el aviso del servidor
}
</script>

<template>
    <section class="coord-panel coord-ficha coord-ficha-solicitud" aria-labelledby="ficha-solicitud">
        <h2 id="ficha-solicitud" class="admin001-encabezado">
            <span>Datos de solicitud</span>
            <button v-if="edicion" type="button" class="admin001-edicion" data-seccion="certificacion" title="Editar datos de solicitud"
                    :aria-expanded="editando" aria-label="Habilitar edición: Datos de solicitud" :disabled="ocupado" @click="editando ? cancelar() : (editando = true)">
                <IconoLapiz />
            </button>
        </h2>

        <AlertaMensaje v-if="aviso" tipo="exito" :texto="aviso" />

        <dl class="coord-datos">
            <div class="exp113-col-1"><dt>Folio</dt><dd>{{ solicitud.folio }}</dd></div>
            <div class="exp113-col-2"><dt>Estado</dt><dd><span class="coord-insignia" :class="solicitud.enviada ? 'enviado' : 'borrador'">{{ solicitud.estado_admin === 'completado' ? 'Completada' : (solicitud.enviada ? 'Enviada' : 'En borrador') }}</span></dd></div>
            <div class="exp113-col-3">
                <dt>Tipo de trámite</dt>
                <dd>
                    <select v-if="editando" v-model="tipoNuevo" class="cv-en-sitio" :class="{ 'cv-modificado': cambiaTipo }" aria-label="Tipo de trámite" name="modalidad">
                        <option :value="tipoActual">{{ textoTipo[tipoActual] }}</option>
                        <option v-if="modalidadDestino" :value="modalidadDestino">{{ textoTipo[modalidadDestino] }}</option>
                    </select>
                    <template v-else>{{ solicitud.tramite_texto }}</template>
                </dd>
            </div>
            <div class="exp113-col-6">
                <dt :class="{ 'cv-etiqueta-modificada': editando && directo.organismo !== original.organismo }">{{ editando ? 'Organismo de pertenencia' : 'Organismo de certificación' }}</dt>
                <dd>
                    <select v-if="editando && edicion?.directo" v-model="directo.organismo" class="cv-en-sitio" :class="{ 'cv-modificado': directo.organismo !== original.organismo }" aria-label="Organismo de pertenencia">
                        <option v-if="!edicion.directo.organismo.opciones.some((o) => String(o.id) === directo.organismo)" :value="directo.organismo">{{ directo.organismo ? 'Valor registrado (conservar)' : 'Sin selección' }}</option>
                        <option v-for="o in edicion.directo.organismo.opciones" :key="o.id" :value="String(o.id)" :disabled="!o.activo">{{ o.etiqueta }}</option>
                    </select>
                    <template v-else>{{ solicitud.organismo_texto }}</template>
                </dd>
            </div>
            <div class="exp113-col-3">
                <dt :class="{ 'cv-etiqueta-modificada': editando && directo.area !== original.area }">Área de conocimiento</dt>
                <dd>
                    <select v-if="editando && edicion?.directo" v-model="directo.area" class="cv-en-sitio" :class="{ 'cv-modificado': directo.area !== original.area }" aria-label="Área de conocimiento">
                        <option v-if="!edicion.directo.area.opciones.some((o) => String(o.id) === directo.area)" :value="directo.area">{{ directo.area ? 'Valor registrado (conservar)' : 'Sin selección' }}</option>
                        <option v-for="o in edicion.directo.area.opciones" :key="o.id" :value="String(o.id)">{{ o.etiqueta }}</option>
                    </select>
                    <template v-else>{{ solicitud.area }}</template>
                </dd>
            </div>
            <div class="exp113-col-3">
                <dt>Núm. de certificado histórico</dt>
                <dd>
                    <template v-if="editando">
                        <label v-if="mostrarNumero" class="cv-campo cv-en-sitio-etiqueta" :class="{ 'cv-invalido': campoNumero.error.value }">
                            <input v-model="campoNumero.valor.value" name="numero_certificado" type="text" inputmode="numeric"
                                   class="cv-en-sitio" :class="{ 'cv-modificado': campoNumero.valor.value !== numeroOriginal }" aria-label="Número de certificado histórico"
                                   autocomplete="off" @input="campoNumero.alEscribir" @blur="campoNumero.alSalir">
                            <small v-if="campoNumero.error.value" class="cv-error">{{ campoNumero.error.value }}</small>
                        </label>
                        <span v-else>No aplica</span>
                    </template>
                    <template v-else>{{ solicitud.tipo_tramite === 'refrendo' ? (solicitud.certificado_historico ?? '—') : 'No aplica' }}</template>
                </dd>
            </div>
            <div class="exp113-col-6">
                <dt :class="{ 'cv-etiqueta-modificada': editando && directo.tipo_personal !== original.tipo_personal }">Tipo de personal</dt>
                <dd>
                    <select v-if="editando && edicion?.directo" v-model="directo.tipo_personal" class="cv-en-sitio" :class="{ 'cv-modificado': directo.tipo_personal !== original.tipo_personal }" aria-label="Tipo de personal académico">
                        <option v-if="!edicion.directo.tipo_personal.opciones.some((o) => String(o.id) === directo.tipo_personal)" :value="directo.tipo_personal">{{ directo.tipo_personal ? 'Valor registrado (conservar)' : 'Sin selección' }}</option>
                        <option v-for="o in edicion.directo.tipo_personal.opciones" :key="o.id" :value="String(o.id)">{{ o.etiqueta }}</option>
                    </select>
                    <template v-else>{{ solicitud.tipo_personal }}</template>
                </dd>
            </div>
            <div class="exp113-col-2"><dt>Fecha de envío<span v-if="editando" class="cv-candado" title="Solo consulta" aria-label="Solo consulta">🔒</span></dt><dd>{{ solicitud.fecha_envio }}</dd></div>
            <div class="exp113-col-4"><dt>Compromiso de entrega<span v-if="editando" class="cv-candado" title="Solo consulta" aria-label="Solo consulta">🔒</span></dt><dd>{{ solicitud.compromiso }}</dd></div>
        </dl>

        <div v-if="editando" class="cv-edicion-ficha">
            <!-- Datos auxiliares de la corrección de modalidad/antecedente: solo lo que no se captura en los campos de la ficha -->
            <template v-if="operacion">
                <div class="cv-rejilla">
                    <label v-if="operacion === 'modalidad' && tipoNuevo === 'refrendo'" class="cv-campo">Artículos 13 y 14
                        <select v-model="aux.inciso" name="inciso">
                            <option value="">No aplica</option>
                            <option v-for="i in edicion.modalidad.incisos" :key="i" :value="i">Inciso {{ i }}</option>
                        </select>
                    </label>
                    <label v-if="operacion === 'modalidad' && (tipoNuevo === 'inicial' || (tipoNuevo === 'refrendo' && String(aux.inciso ?? '').trim() === ''))" class="cv-campo cv-completo">Liga de evidencias *
                        <input v-model="aux.liga" type="url" name="liga" maxlength="300" placeholder="https://" required>
                    </label>
                    <label class="cv-campo cv-completo">Motivo de la corrección *
                        <textarea v-model="aux.motivo" name="motivo" rows="2" minlength="10" maxlength="240" required></textarea>
                    </label>
                </div>
                <p class="coord-panel-ayuda">
                    {{ operacion === 'modalidad'
                        ? 'Se verificarán antecedentes, convocatoria compatible, formación académica y documentos requeridos. El folio, las fechas y el estado de envío permanecen sin cambios.'
                        : 'Se validarán identidad, área de certificación, vigencia y existencia de otros refrendos. El histórico permanece sin modificaciones.' }}
                </p>
                <label class="cv-confirmacion"><input v-model="aux.confirmacion" type="checkbox" name="confirmacion"> Confirmo la corrección administrativa.</label>
            </template>
            <AlertaMensaje v-if="conflicto" tipo="aviso" texto="Guarde o cancele los demás cambios antes de corregir el trámite o certificado." />
            <AlertaMensaje v-if="estado === 'error'" tipo="error" :texto="mensaje" />
            <div class="cv-acciones">
                <span class="cv-contador" role="status">{{ operacion ? 'Corrección de trámite/certificado' : cambiosDirectos.length === 0 ? 'Sin cambios' : `${cambiosDirectos.length} campo(s) modificado(s)` }}</span>
                <button type="button" class="coord-boton secundario" :disabled="ocupado" @click="cancelar">Cancelar</button>
                <button type="button" class="coord-boton" :disabled="!puedeGuardar" @click="guardar">{{ ocupado ? 'Guardando…' : 'Guardar cambios' }}</button>
            </div>
        </div>
    </section>
</template>

<style>
.cv-en-sitio { display: block; width: 100%; min-width: 0; height: 28px; padding: 3px 6px; border: 1px solid #a5a5a5; border-radius: 4px; background: #fff; color: #222; box-sizing: border-box; font-size: 13px; }
.cv-en-sitio:focus { outline: 2px solid #a51c30; outline-offset: 1px; }
.cv-en-sitio.cv-modificado { border: 2px solid #a51c30; }
.cv-etiqueta-modificada { color: #a51c30 !important; }
.cv-candado { margin-left: 4px; font-size: 10px; color: #777; }
.cv-edicion-ficha { margin-top: 8px; }
.cv-contador { margin-right: auto; color: #a51c30; font-size: 12px; }
.cv-en-sitio-etiqueta { margin: 0; }
</style>
