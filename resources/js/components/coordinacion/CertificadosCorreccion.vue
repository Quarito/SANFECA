<script setup>
/*
 * Corrección administrativa de folio y años de un certificado operativo acreditado y de sus refrendos acumulados.
 * Solo superusuario (Laravel autoriza). Motivo y confirmación obligatorios; versión del registro para evitar
 * sobrescrituras; las solicitudes vinculadas se señalan para revisión (nunca se cancelan).
 */
import { ref, reactive, computed } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import { useCampoValidado } from '../../composables/useCampoValidado.js';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';

const props = defineProps({
    url: { type: String, required: true },
    version: { type: String, required: true },
    folio: { type: String, required: true },
    anio: { type: [String, Number], required: true },
    refrendos: { type: Array, default: () => [] },   // [{ id, numero, anio }]
    calculo: { type: Object, default: () => ({}) },
    ejercicio: { type: Number, required: true },
    periodicidad: { type: Number, default: 3 },
});

const base = reactive({ folio: String(props.folio), anio: String(props.anio), refrendos: Object.fromEntries(props.refrendos.map((r) => [r.id, String(r.anio)])) });
const folioActual = ref(base.folio);
const versionActual = ref(props.version);
const editando = ref(false);
const campoFolio = useCampoValidado('numero_certificado', base.folio);
const anioCert = ref(base.anio);
const aniosRef = reactive({ ...base.refrendos });
const motivo = ref('');
const confirmado = ref(false);
const aviso = ref('');
const solicitudes = ref([]);
const { ocupado, mensaje, estado: resultado, enviar } = useEnvioAdministrativo();

const serie = computed(() => [anioCert.value, ...props.refrendos.map((r) => aniosRef[r.id])]);
const valorAnios = computed(() => serie.value.map(Number));
const aniosValidos = computed(() => serie.value.every((v) => /^\d{4}$/.test(v) && Number(v) >= 1900 && Number(v) <= props.ejercicio)
    && valorAnios.value.every((v, i) => i === 0 || v > valorAnios.value[i - 1]));
const folioValido = computed(() => /^\d{1,7}$/.test(campoFolio.valor.value) && Number(campoFolio.valor.value) > 0);
const hayCambios = computed(() => campoFolio.valor.value !== base.folio || anioCert.value !== base.anio
    || props.refrendos.some((r) => aniosRef[r.id] !== base.refrendos[r.id]));
const siguiente = computed(() => (aniosValidos.value ? valorAnios.value[valorAnios.value.length - 1] + props.periodicidad : null));
const vigenciaTexto = computed(() => (siguiente.value === null ? '' : siguiente.value <= props.ejercicio ? 'Periodicidad cumplida por año calendario.' : 'Periodicidad aún no cumplida.'));
const errorLocal = computed(() => (!folioValido.value ? 'Capture un folio válido.' : !aniosValidos.value ? 'Capture años válidos en orden cronológico.' : ''));
const puedeGuardar = computed(() => editando.value && aniosValidos.value && folioValido.value && hayCambios.value
    && motivo.value.trim().length >= 5 && motivo.value.length <= 300 && confirmado.value && !ocupado.value);

function cancelar() {
    campoFolio.reiniciar(base.folio); anioCert.value = base.anio;
    props.refrendos.forEach((r) => { aniosRef[r.id] = base.refrendos[r.id]; });
    motivo.value = ''; confirmado.value = false; editando.value = false;
}

async function guardar() {
    if (!puedeGuardar.value) return;
    const r = await enviar(props.url, {
        folio_operativo: campoFolio.valor.value, anio: Number(anioCert.value),
        refrendos: Object.fromEntries(props.refrendos.map((x) => [x.id, Number(aniosRef[x.id])])),
        motivo: motivo.value.trim(), version: versionActual.value, confirmacion: true,
    });
    if (r?.ok) {
        base.folio = campoFolio.valor.value; base.anio = anioCert.value;
        props.refrendos.forEach((x) => { base.refrendos[x.id] = aniosRef[x.id]; });
        folioActual.value = base.folio;
        versionActual.value = r.datos.version ?? versionActual.value;
        solicitudes.value = r.datos.solicitudes_revision ?? [];
        aviso.value = r.datos.mensaje;
        motivo.value = ''; confirmado.value = false; editando.value = false;
    }
}
</script>

<template>
    <form class="cert-edicion" novalidate @submit.prevent="guardar">
        <div class="cert-acciones">
            <strong class="cert-folio">Folio {{ folioActual }}</strong>
            <button v-if="!editando" type="button" class="cert-boton" @click="editando = true">Editar datos</button>
        </div>

        <AlertaMensaje v-if="aviso" tipo="exito" :texto="aviso" />
        <AlertaMensaje v-if="solicitudes.length" tipo="aviso" :texto="`Solicitudes relacionadas para revisión: ${solicitudes.join(', ')}. No se cancelaron ni modificaron automáticamente.`" />

        <label v-if="editando" class="cv-campo cert-campo-folio" :class="{ 'cv-invalido': campoFolio.error.value }">Folio
            <input v-model="campoFolio.valor.value" name="folio_operativo" type="text" inputmode="numeric" :maxlength="campoFolio.maxlength"
                   required @input="campoFolio.alEscribir" @blur="campoFolio.alSalir">
            <small v-if="campoFolio.error.value" class="cv-error">{{ campoFolio.error.value }}</small>
        </label>

        <div class="cv-tabla-contenedor">
            <table class="coord-tabla">
                <thead><tr><th>Evento</th><th>Número</th><th>Año</th></tr></thead>
                <tbody>
                    <tr>
                        <td>Certificación inicial</td><td>—</td>
                        <td><input v-model="anioCert" class="cert-anio" name="anio" type="text" inputmode="numeric" maxlength="4"
                                   aria-label="Año de certificación" :disabled="!editando" required></td>
                    </tr>
                    <tr v-for="r in refrendos" :key="r.id">
                        <td>Refrendo</td><td>{{ r.numero }}</td>
                        <td><input v-model="aniosRef[r.id]" class="cert-anio" :name="`refrendos[${r.id}]`" type="text" inputmode="numeric"
                                   maxlength="4" :aria-label="`Año del refrendo ${r.numero}`" :disabled="!editando" required></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="editando" class="cert-aviso">
            <div class="cert-indicadores">
                <div><span>Siguiente refrendo</span> <strong>{{ calculo.refrendo_correspondiente }}</strong></div>
                <div><span>Año correspondiente</span> <strong>{{ siguiente ?? '—' }}</strong></div>
            </div>
            <p>{{ vigenciaTexto }}</p>
            <label class="cv-campo">Motivo de la corrección *
                <textarea v-model="motivo" name="motivo" class="cert-motivo" minlength="5" maxlength="300"
                          placeholder="Indique el motivo de la corrección." required></textarea>
            </label>
            <label class="cv-confirmacion"><input v-model="confirmado" type="checkbox" name="confirmacion"> Confirmo la corrección administrativa de los datos.</label>
            <AlertaMensaje v-if="errorLocal" tipo="error" :texto="errorLocal" />
            <AlertaMensaje v-if="resultado === 'error'" tipo="error" :texto="mensaje" />
            <div class="cert-acciones">
                <button type="button" class="cert-cancelar" :disabled="ocupado" @click="cancelar">Cancelar</button>
                <button type="submit" class="cert-boton" :disabled="!puedeGuardar">{{ ocupado ? 'Guardando…' : 'Guardar corrección' }}</button>
            </div>
        </div>
    </form>
</template>

<style>
.cert-edicion .cert-anio { width: 88px; max-width: 100%; text-align: center; padding: 5px 8px; border: 1px solid #aab9c9; border-radius: 5px; font-size: 13px; color: #254663; }
.cert-edicion .cert-anio:disabled { border-color: transparent; background: transparent; color: inherit; font-weight: 600; opacity: 1; }
.cert-edicion .cert-motivo { width: 100%; min-height: 65px; padding: 9px; box-sizing: border-box; border: 1px solid #aab9c9; border-radius: 5px; resize: vertical; }
.cert-edicion .cert-acciones { display: flex; align-items: center; justify-content: flex-end; gap: 10px; flex-wrap: wrap; margin: 12px 0; }
.cert-edicion .cert-folio { margin-right: auto; }
.cert-edicion .cert-cancelar { border: 1px solid #bac6d1; background: #fff; color: #365675; padding: 8px 15px; border-radius: 6px; cursor: pointer; }
.cert-edicion button:disabled { opacity: .5; cursor: not-allowed; }
.cert-edicion .cert-aviso { padding: 12px; background: #edf4fa; border-radius: 6px; margin: 12px 0; color: #264967; }
.cert-edicion .cert-campo-folio { max-width: 160px; margin: 6px 0; }
</style>
