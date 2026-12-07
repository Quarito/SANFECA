<script setup>
/*
 * Ficha del solicitante con corrección administrativa de datos personales (declarativa). Reglas de captura de
 * Coordinación (validacionesCaptura.js): nombres en nombre propio, CURP/RFC, teléfonos, correo, calle y números. Si cambia el
 * domicilio se exige validarlo con el catálogo SEPOMEX (código postal, municipio y colonia). Laravel valida y autoriza
 * (EdicionPersonalController); el envío es un formulario nativo con redirección y aviso del servidor.
 */
import { ref, reactive, computed, watch } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import { LIMITES, filtrarEntrada, normalizarSalida, errorCampo } from '../../utilidades/validacionesCaptura.js';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';
import IconoLapiz from './IconoLapiz.vue';

const props = defineProps({
    lectura: { type: Array, required: true },       // [{ etiqueta, valor, ancho }]
    edicion: { type: Object, default: null },        // { url, token, valores:{campo:valor}, etiquetas:{campo:texto} }
    resultado: { type: Object, default: null },
});

const CAMPOS = [['nombres', 'Nombre(s)', true], ['apellido_paterno', 'Apellido paterno'], ['apellido_materno', 'Apellido materno'], ['curp', 'CURP'], ['rfc', 'RFC'],
    ['genero', 'Género'], ['correo_electronico', 'Correo electrónico', true], ['telefono_particular', 'Teléfono de casa'], ['telefono_celular', 'Teléfono celular'],
    ['calle', 'Calle', true], ['numero_exterior', 'Número exterior'], ['numero_interior', 'Número interior'], ['entidad_federativa', 'Entidad federativa', true]];
const DOMICILIO = ['calle', 'numero_exterior', 'numero_interior', 'entidad_federativa'];
const OPCIONALES = new Set(['apellido_materno', 'rfc', 'genero', 'telefono_particular', 'telefono_celular', 'numero_exterior', 'numero_interior']);

const editando = ref(false);
const valores = reactive({ ...(props.edicion?.valores ?? {}) });
const originales = { ...(props.edicion?.valores ?? {}) };
const sepomex = reactive({ codigo_postal: '', municipio: '', colonia: '' });
const colonias = ref([]);
const catalogoConsultado = ref(false);
const tocados = reactive({});
const { ocupado, mensaje, estado, enviar } = useEnvioAdministrativo();
const aviso = props.resultado ? `${props.resultado.mensaje}${props.resultado.campos?.length ? ` Campos actualizados: ${props.resultado.campos.join(', ')}.` : ''}` : '';

const errores = computed(() => Object.fromEntries(CAMPOS.map(([c]) => [c, tocados[c] ? errorCampo(c, valores[c]) : ''])));
const modificados = computed(() => CAMPOS.map(([c]) => c).filter((c) => valores[c] !== originales[c]));
const cambioDomicilio = computed(() => modificados.value.some((c) => DOMICILIO.includes(c)));
const faltaObligatorio = computed(() => CAMPOS.some(([c]) => !OPCIONALES.has(c) && !DOMICILIO.includes(c) && String(valores[c] ?? '').trim() === ''));
const erroresValidos = computed(() => CAMPOS.every(([c]) => c === 'genero' || errorCampo(c, valores[c]) === ''));
const sepomexOk = computed(() => !cambioDomicilio.value || (/^\d{5}$/.test(sepomex.codigo_postal) && sepomex.municipio.trim() !== '' && sepomex.colonia.trim() !== ''
    && (!catalogoConsultado.value || colonias.value.some((x) => x.toLowerCase() === sepomex.colonia.trim().toLowerCase()))));
const puedeGuardar = computed(() => editando.value && modificados.value.length > 0 && erroresValidos.value && !faltaObligatorio.value && sepomexOk.value && !ocupado.value);

CAMPOS.forEach(([c]) => watch(() => valores[c], (v) => { const f = filtrarEntrada(c, v ?? ''); if (f !== v) valores[c] = f; }, { flush: 'sync' }));
function escribir(c) { tocados[c] = true; }
function salir(c) { tocados[c] = true; valores[c] = normalizarSalida(c, valores[c]); }

watch(() => sepomex.codigo_postal, async (cp) => {
    colonias.value = []; catalogoConsultado.value = false;
    if (!/^\d{5}$/.test(cp)) return;
    try {
        const r = await fetch(`/catalogos/codigo-postal/${cp}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!r.ok) return;                      // el servidor valida de forma definitiva
        const d = await r.json(); const m = d.municipios?.[0]; if (!m) return;
        valores.entidad_federativa = m.entidad_federativa.nombre; sepomex.municipio = m.nombre;
        colonias.value = m.colonias.map((x) => x.nombre); catalogoConsultado.value = true;
        if (colonias.value.length === 1) sepomex.colonia = colonias.value[0];
    } catch { /* sin conexión con el catálogo: valida el servidor */ }
});

function cancelar() {
    Object.assign(valores, originales); Object.assign(sepomex, { codigo_postal: '', municipio: '', colonia: '' });
    Object.keys(tocados).forEach((k) => delete tocados[k]); estado.value = ''; mensaje.value = ''; editando.value = false;
}
async function guardar() {
    CAMPOS.forEach(([c]) => salir(c));
    if (!puedeGuardar.value) return;
    const f = new FormData();
    f.append('token', props.edicion.token);
    CAMPOS.forEach(([c]) => f.append(`datos[${c}]`, valores[c] ?? ''));
    if (cambioDomicilio.value) Object.entries(sepomex).forEach(([k, v]) => f.append(k, v));
    const r = await enviar(props.edicion.url, f, { sinSeguir: true });
    if (r?.ok) window.location.reload();
}
</script>

<template>
    <section class="coord-panel coord-ficha coord-ficha-solicitante" aria-labelledby="ficha-solicitante">
        <h2 id="ficha-solicitante" class="admin001-encabezado">
            <span>Ficha del solicitante</span>
            <button v-if="edicion" type="button" class="admin001-edicion" data-seccion="datos_personales" title="Editar datos personales"
                    :aria-expanded="editando" aria-label="Habilitar edición: Ficha del solicitante" :disabled="ocupado" @click="editando ? cancelar() : (editando = true)">
                <IconoLapiz />
            </button>
        </h2>
        <AlertaMensaje v-if="aviso" tipo="exito" :texto="aviso" />

        <dl v-if="!editando" class="coord-datos">
            <div v-for="(f, i) in lectura" :key="i" :class="f.ancho"><dt>{{ f.etiqueta }}</dt><dd>{{ f.valor }}</dd></div>
        </dl>

        <form v-else id="admin007-personal" novalidate @submit.prevent="guardar">
            <p class="cv-ayuda">Modifique los datos necesarios. En refrendos, la identidad corregida deberá corresponder al certificado anterior.</p>
            <div class="cv-rejilla">
                <div v-for="[c, etiqueta, completo] in CAMPOS" :key="c" class="cv-campo" :class="{ 'cv-completo': completo, 'cv-invalido': errores[c] }">
                    <label :for="`admin007-${c}`">{{ etiqueta }}</label>
                    <select v-if="c === 'genero'" :id="`admin007-${c}`" v-model="valores[c]" :name="`datos[${c}]`" :class="{ 'cv-modificado': valores[c] !== originales[c] }">
                        <option value="">Sin especificar</option><option value="F">Femenino</option><option value="M">Masculino</option>
                    </select>
                    <input v-else :id="`admin007-${c}`" v-model="valores[c]" :name="`datos[${c}]`" :type="c === 'correo_electronico' ? 'email' : 'text'" :inputmode="c.startsWith('telefono_') ? 'numeric' : undefined" autocomplete="off"
                           :class="{ 'cv-modificado': valores[c] !== originales[c] }" @input="escribir(c)" @blur="salir(c)">
                    <small v-if="errores[c]" class="cv-error">{{ errores[c] }}</small>
                </div>
            </div>

            <fieldset v-if="cambioDomicilio" id="admin007-sepomex" class="cv-sepomex">
                <legend>Validar domicilio corregido</legend>
                <div class="cv-rejilla">
                    <label class="cv-campo">Código postal <input v-model="sepomex.codigo_postal" name="codigo_postal" maxlength="5" inputmode="numeric" required></label>
                    <label class="cv-campo">Alcaldía o municipio <input v-model="sepomex.municipio" name="municipio" maxlength="150" required></label>
                    <label class="cv-campo cv-completo">Colonia
                        <input v-model="sepomex.colonia" name="colonia" maxlength="150" list="admin007-colonias" required>
                        <datalist id="admin007-colonias"><option v-for="x in colonias" :key="x" :value="x" /></datalist>
                    </label>
                </div>
                <p class="cv-ayuda">Estos datos permiten validar el domicilio mediante SEPOMEX.</p>
            </fieldset>

            <AlertaMensaje v-if="estado === 'error'" tipo="error" :texto="mensaje" />
            <div class="cv-acciones">
                <span class="cv-contador" role="status">{{ modificados.length === 0 ? 'Sin cambios' : modificados.length === 1 ? '1 campo modificado' : `${modificados.length} campos modificados` }}</span>
                <button type="button" class="coord-boton secundario" :disabled="ocupado" @click="cancelar">Cancelar</button>
                <button type="submit" class="coord-boton" :disabled="!puedeGuardar">{{ ocupado ? 'Guardando…' : 'Guardar cambios' }}</button>
            </div>
        </form>
    </section>
</template>

<style>
#admin007-personal { font-size: 13px; margin: 10px 0 14px; }
#admin007-personal .cv-campo label { display: block; font-size: 13px; font-weight: 500; margin-bottom: 4px; }
#admin007-personal input.cv-modificado, #admin007-personal select.cv-modificado { border: 2px solid #a51c30; }
.cv-ayuda { margin: 0 0 6px; font-size: 12px; }
.cv-sepomex { border: 1px solid #ddd; padding: 12px; margin-top: 12px; }
</style>
