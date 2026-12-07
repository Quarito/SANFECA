<script setup>
import { reactive, computed, ref, watch, onMounted } from 'vue';



const props = defineProps({
    tiposPersonalReales: {
        type: Array,
        default: () => []
    },
    areasReales: {
        type: Array,
        default: () => []
    },
    seleccion: {
        type: Object,
        default: () => ({})
    },
    antecedentes: {
        type: Object,
        default: () => ({})
    },
    numeroCertificadoInicial: {
        type: String,
        default: ''
    },
    // OBS-027: { certificaciones: [...], vigentes: [{ tramites, tipos_personal, ... }], borrador } del servidor.
    convocatorias: {
        type: Object,
        default: () => ({})
    },
    tiposPersonalIds: {
        type: Object,
        default: () => ({})
    },
    // H-023: public.organismo_accede_certificacion [{ id, siglas, organismo, activo }] y el de la persona.
    organismos: { type: Array, default: () => [] },
    organismoInicial: { type: [String, Number], default: '' }
});
const organismo = ref(props.organismoInicial === '' || props.organismoInicial === null ? '' : String(props.organismoInicial));

const formulario = reactive({
    // Con una sola certificación con convocatoria (independiente del organismo) se envía sin pedirla.
    certificacion: props.seleccion.certificacion
        ?? ((props.convocatorias.certificaciones ?? []).length === 1 ? props.convocatorias.certificaciones[0] : ''),
    tipo_personal: props.seleccion.tipo_personal ?? '',
    area_certificacion: props.seleccion.area_certificacion ?? ''
});
const numeroCertificadoAnterior = ref(props.numeroCertificadoInicial);
const consultandoCertificado = ref(false);
const mensajeConsulta = ref('');
const tipoMensajeConsulta = ref('error');
const historialConsultado = ref(null);

// ANFECA_CONFIRMACION_CENTRADA_V1
const confirmacionAntecedentes = ref('');
const observacionAntecedentes = ref('');

const mostrarConfirmacionAntecedentes = computed(() => {
    return historialConsultado.value !== null
        && historialConsultado.value.certificacion === formulario.certificacion
        && historialConsultado.value.confirmacion_habilitada === true;
});

watch(historialConsultado, () => {
    confirmacionAntecedentes.value = '';
    observacionAntecedentes.value = '';
    estadoIncidencia.value = '';
    mensajeIncidencia.value = '';
}, { flush: 'sync' });

watch(confirmacionAntecedentes, (valor) => {
    if (valor !== 'no') {
        observacionAntecedentes.value = '';
    }
});

// Notificación a Coordinación (solo avisos internos; el servidor revalida identidad y huella).
const estadoIncidencia = ref('');
const mensajeIncidencia = ref('');
const radioNo = ref(null);

// AUD-11: reportar una inconsistencia aunque el certificado no se pueda verificar (respuesta genérica; sin huella).
const incidenciaHabilitada = ref(false);
const observacionSinVerificar = ref('');
const estadoSinVerificar = ref('');
const mensajeSinVerificar = ref('');
const puedeReportarSinVerificar = computed(
    () => observacionSinVerificar.value.trim().length > 0
        && observacionSinVerificar.value.length <= 300
        && estadoSinVerificar.value !== 'enviando'
        && estadoSinVerificar.value !== 'registrada'
);

async function reportarSinVerificar() {
    if (!puedeReportarSinVerificar.value) return;
    estadoSinVerificar.value = 'enviando';
    try {
        const token = document.querySelector('input[name="_token"]')?.value;
        const respuesta = await fetch('/registro/certificacion/antecedentes/incidencia', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ?? '' },
            credentials: 'same-origin',
            body: JSON.stringify({
                numero_certificado: numeroCertificadoAnterior.value.trim(),
                observacion_antecedentes: observacionSinVerificar.value.trim()
            })
        });
        const resultado = await respuesta.json().catch(() => ({}));
        estadoSinVerificar.value = respuesta.ok && resultado.registrada === true ? 'registrada' : 'error';
        mensajeSinVerificar.value = resultado.mensaje
            ?? Object.values(resultado.errors ?? {}).flat()[0]
            ?? 'No fue posible registrar la notificación. Intente nuevamente.';
    } catch (error) {
        estadoSinVerificar.value = 'error';
        mensajeSinVerificar.value = 'No fue posible registrar la notificación. Verifique su conexión e intente nuevamente.';
    }
}
const radioSi = ref(null);
const huellaAntecedentes = computed(() => historialConsultado.value?.huella_antecedentes ?? '');
const incidenciaPendiente = computed(
    () => estadoIncidencia.value === 'registrada' || historialConsultado.value?.incidencia_abierta === true
);

// «No» o incidencia abierta bloquean el avance del formulario (validación nativa; el servidor también bloquea).
watch([confirmacionAntecedentes, incidenciaPendiente, radioNo, radioSi], () => {
    const bloqueo = (confirmacionAntecedentes.value === 'no' || incidenciaPendiente.value)
        ? 'No es posible continuar mientras la información no sea confirmada y atendida por Coordinación.'
        : '';
    radioNo.value?.setCustomValidity(bloqueo);
    radioSi.value?.setCustomValidity(incidenciaPendiente.value ? bloqueo : '');
}, { flush: 'post' });

const puedeNotificar = computed(
    () => confirmacionAntecedentes.value === 'no'
        && observacionAntecedentes.value.trim().length > 0
        && observacionAntecedentes.value.length <= 300
        && estadoIncidencia.value !== 'enviando'
        && estadoIncidencia.value !== 'registrada'
);

async function notificarCoordinacion() {
    if (!puedeNotificar.value) {
        return;
    }

    estadoIncidencia.value = 'enviando';
    mensajeIncidencia.value = '';

    try {
        const token = document.querySelector('input[name="_token"]')?.value;
        const respuesta = await fetch('/registro/certificacion/antecedentes/incidencia', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token ?? ''
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                numero_certificado: numeroCertificadoAnterior.value.trim(),
                observacion_antecedentes: observacionAntecedentes.value.trim(),
                huella_antecedentes: huellaAntecedentes.value,
                organismo: organismo.value === '' ? null : Number(organismo.value)
            })
        });
        const resultado = await respuesta.json().catch(() => ({}));

        if (respuesta.ok && resultado.registrada === true) {
            estadoIncidencia.value = 'registrada';
            mensajeIncidencia.value = resultado.mensaje;
        } else {
            estadoIncidencia.value = 'error';
            mensajeIncidencia.value = resultado.mensaje
                ?? Object.values(resultado.errors ?? {}).flat()[0]
                ?? 'No fue posible registrar la notificación. Intente nuevamente.';
        }
    } catch (error) {
        estadoIncidencia.value = 'error';
        mensajeIncidencia.value = 'No fue posible registrar la notificación. Verifique su conexión e intente nuevamente.';
    }
}


let versionConsulta = 0;
let actualizandoCertificacionHistorica = false;

watch(
    [numeroCertificadoAnterior, () => formulario.certificacion],
    () => {
        if (actualizandoCertificacionHistorica) {
            return;
        }

        versionConsulta++;
        historialConsultado.value = null;
        mensajeConsulta.value = '';
        consultandoCertificado.value = false;
    },
    { flush: 'sync' }
);

// Recuperar automáticamente la validación al regresar.
onMounted(async () => {
    if (numeroCertificadoAnterior.value.trim()) {
        await consultarCertificadoAnterior();
    }
});

// OBS-027: las opciones provienen de las convocatorias vigentes en PostgreSQL (nunca de una lista fija).
const certificaciones = props.convocatorias.certificaciones ?? [];

const certificacionBloqueada = computed(() => {
    return historialConsultado.value !== null;
});

// OBS-018: con certificado histórico validado, el área es la del certificado y no se modifica.
const areaBloqueada = computed(() => {
    return historialConsultado.value !== null && !!historialConsultado.value.area;
});

const certificacionCoincide = computed(() => {
    const certificacionGuardada =
        props.antecedentes.certificacion_consultada ?? '';

    return certificacionGuardada !== '' &&
        formulario.certificacion === certificacionGuardada;
});

// OBS-027: tipos de personal admitidos por alguna convocatoria vigente de la modalidad en curso (primera vez o
// refrendo, según se haya validado un certificado). Un borrador conserva la lista completa; el servidor valida.
// H-024: se muestran TODOS los tipos activos de PostgreSQL; los que no admite ninguna convocatoria vigente de la
// modalidad en curso quedan visibles pero inhabilitados. El servidor valida de forma definitiva.
const tiposPersonal = computed(() => props.tiposPersonalReales);
const tiposInhabilitados = computed(() => {
    const vigentes = props.convocatorias.vigentes ?? [];
    if (props.convocatorias.borrador || vigentes.length === 0) {
        return new Set();
    }
    const tramite = historialConsultado.value || numeroCertificadoAnterior.value.trim() ? 'refrendo' : 'inicial';
    const admitidos = new Set(vigentes.filter((c) => c.tramites.includes(tramite)).flatMap((c) => c.tipos_personal));

    return new Set(props.tiposPersonalReales.filter((t) => !admitidos.has(props.tiposPersonalIds[t])));
});
watch(tiposInhabilitados, (inhabilitados) => {
    if (inhabilitados.has(formulario.tipo_personal)) {
        formulario.tipo_personal = '';
    }
});

const areasCertificacion = props.areasReales;

async function consultarCertificadoAnterior() {
    const numero = numeroCertificadoAnterior.value.trim();

    mensajeConsulta.value = '';
    tipoMensajeConsulta.value = 'error';
    historialConsultado.value = null;
    incidenciaHabilitada.value = false;
    estadoSinVerificar.value = '';
    mensajeSinVerificar.value = '';
    observacionSinVerificar.value = '';

    if (!numero) {
        mensajeConsulta.value = 'Ingrese un número de certificado.';
        return;
    }

    
    consultandoCertificado.value = true;
const versionActual = ++versionConsulta;

    try {
        const token = document.querySelector(
            'input[name="_token"]'
        )?.value;

        const respuesta = await fetch(
            '/registro/certificacion/consultar',
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token ?? ''
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    numero_certificado: numero
                })
            }
        );

        const resultado = await respuesta.json();
	if (versionActual !== versionConsulta) {
    return;
}
        if (!respuesta.ok) {
            mensajeConsulta.value =
                resultado.mensaje ??
                'No fue posible realizar la consulta.';
            return;
        }

        if (
	    resultado.encontrado &&
	    certificaciones.includes(resultado.historial?.certificacion)
	) {
	       actualizandoCertificacionHistorica = true;

		formulario.certificacion = resultado.historial.certificacion;

		if (resultado.historial.area) {
		    formulario.area_certificacion = resultado.historial.area;
		}

		actualizandoCertificacionHistorica = false;

		historialConsultado.value = resultado.historial;
		tipoMensajeConsulta.value = 'exito';
		mensajeConsulta.value = resultado.mensaje;

		consultandoCertificado.value = false;
	} else {
	    tipoMensajeConsulta.value = 'error';
            incidenciaHabilitada.value = resultado.incidencia_habilitada === true;
            mensajeConsulta.value =
                resultado.mensaje ??
                'No fue posible verificar un certificado con los datos proporcionados.';
	}

    } catch (error) {
        mensajeConsulta.value =
            'Ocurrió un error de comunicación. Intente nuevamente.';
    } finally {
    if (versionActual === versionConsulta) {
        consultandoCertificado.value = false;
    		}
	}
}


</script>

<template>
    <div class="certificacion-vue">

<!-- CONSULTA DE CERTIFICADO ANTERIOR -->
<section class="consulta-certificado-vue">
    <div class="anfeca-refrendo-titulo">
        <strong><u>Sólo refrendo</u></strong>
    </div>


    

    <div class="consulta-certificado-info">
        <h2>Consulta de certificado anterior</h2>

        <p>
            ¿Cuenta con un número de certificado anterior?
            Ingréselo para consultar sus antecedentes históricos.
        </p>
    </div>


    <div class="consulta-certificado-formulario">

        <div class="anfeca-certificado-encabezado">
            <label for="numero_certificado_anterior">
                Número de certificado
            </label>

            <div
                v-if="mensajeConsulta"
                class="anfeca-aviso-certificado"
                :class="tipoMensajeConsulta === 'exito'
                    ? 'anfeca-aviso-certificado-exito'
                    : 'anfeca-aviso-certificado-error'"
                :role="tipoMensajeConsulta === 'exito' ? 'status' : 'alert'"
            >
                <span class="anfeca-aviso-icono">
                    {{ tipoMensajeConsulta === 'exito' ? '✓' : '!' }}
                </span>

                <span class="anfeca-aviso-texto">
                    {{ mensajeConsulta }}
                </span>
            </div>
        </div>

        <section
            v-if="incidenciaHabilitada && !historialConsultado"
            class="anfeca-confirmacion-antecedentes anfeca-reporte-sin-verificar"
            aria-label="Reportar una inconsistencia"
        >
            <p>¿Considera que hay un error en sus antecedentes de certificación?</p>
            <textarea
                v-model="observacionSinVerificar"
                maxlength="300"
                rows="3"
                placeholder="Describa la inconsistencia…"
                aria-label="Descripción de la inconsistencia"
            ></textarea>
            <small class="anfeca-confirmacion-contador">{{ observacionSinVerificar.length }}/300</small>
            <div class="anfeca-confirmacion-notificar">
                <button type="button" class="boton" :disabled="!puedeReportarSinVerificar" @click="reportarSinVerificar">
                    {{ estadoSinVerificar === 'enviando' ? 'Enviando…' : 'Notificar a Coordinación' }}
                </button>
            </div>
            <p v-if="mensajeSinVerificar" :class="estadoSinVerificar === 'registrada' ? 'anfeca-confirmacion-correcta' : 'anfeca-confirmacion-error'" role="status">
                {{ mensajeSinVerificar }}
            </p>
        </section>

        <div class="consulta-certificado-controles">
            <input
                id="numero_certificado_anterior"
                name="numero_certificado_anterior"
                v-model="numeroCertificadoAnterior"
                type="text"
                autocomplete="off"
                inputmode="numeric"
                pattern="[0-9]{1,7}"
                maxlength="7"
                placeholder="Ingrese hasta 7 dígitos"
                @input="numeroCertificadoAnterior = $event.target.value.replace(/[^0-9]/g, '').slice(0, 7)"
            >

            <button
                type="button"
                class="boton-consultar-certificado"
                :disabled="consultandoCertificado || !numeroCertificadoAnterior.trim()"
                @click="consultarCertificadoAnterior"
            >
                {{ consultandoCertificado ? 'Consultando...' : 'Consultar' }}
            </button>
        </div>

    </div>

</section>


 <div class="columnas-certificacion-vue">

            <!-- COLUMNA 1 · H-023: ORGANISMO (catálogo de PostgreSQL, independiente de convocatorias) -->
            <section class="seccion-certificacion-vue">
                <h2>Organismo</h2>

                <p class="descripcion-certificacion">Seleccione el organismo al que pertenece</p>

                <div class="opciones-certificacion opciones-organismo" role="radiogroup" aria-label="Organismo">
                    <label
                        v-for="opcion in organismos"
                        :key="opcion.id"
                        class="opcion-certificacion"
                        :class="{ inhabilitada: !opcion.activo }"
                        :title="opcion.organismo"
                    >
                        <input
                            v-model="organismo"
                            type="radio"
                            name="organismo"
                            :value="String(opcion.id)"
                            :disabled="!opcion.activo"
                            required
                        >
                        <span>{{ opcion.siglas }}</span>
                    </label>
                </div>

                <!-- La certificación (convocatoria) se conserva con su lógica independiente. -->
                <input
                    v-if="certificacionBloqueada || certificaciones.length === 1"
                    type="hidden"
                    name="certificacion"
                    :value="formulario.certificacion"
                >
                <div v-if="certificaciones.length > 1" class="opciones-certificacion">
                    <label v-for="opcion in certificaciones" :key="opcion" class="opcion-certificacion">
                        <input v-model="formulario.certificacion" type="radio" name="certificacion" :value="opcion"
                               :disabled="certificacionBloqueada" required>
                        <span>{{ opcion }}</span>
                    </label>
                </div>
            </section>

            <!-- COLUMNA 2 -->
            <section class="seccion-certificacion-vue">
                <h2>Personal Académico</h2>

                <div class="campo-certificacion">
                    <label for="tipo_personal">
                        Tipo de Personal Académico
                    </label>

                    <select
                        id="tipo_personal"
                        v-model="formulario.tipo_personal"
                        name="tipo_personal"
                        required
                    >
                        <option value="">
                            Seleccione una opción
                        </option>

                        <option
                            v-for="tipo in tiposPersonal"
                            :key="tipo"
                            :value="tipo"
                            :disabled="tiposInhabilitados.has(tipo)"
                        >
                            {{ tipo }}
                        </option>
                    </select>
                </div>

                <div class="campo-certificacion">
                    <label for="area_certificacion">
                        Área de Certificación Personal
                    </label>

                    <!-- OBS-018: el select bloqueado no se envía; el valor viaja oculto y el servidor lo contrasta. -->
                    <input
                        v-if="areaBloqueada"
                        type="hidden"
                        name="area_certificacion"
                        :value="formulario.area_certificacion"
                    >

                    <select
                        id="area_certificacion"
                        v-model="formulario.area_certificacion"
                        :name="areaBloqueada ? null : 'area_certificacion'"
                        :disabled="areaBloqueada"
                        :aria-describedby="areaBloqueada ? 'area-historica-nota' : null"
                        required
                    >
                        <option value="">
                            Seleccione una opción
                        </option>

                        <option
                            v-for="area in areasCertificacion"
                            :key="area"
                            :value="area"
                        >
                            {{ area }}
                        </option>
                    </select>

                    <p
                        v-if="areaBloqueada"
                        id="area-historica-nota"
                        class="nota-area-historica"
                    >
                        Área registrada en su certificado histórico.
                    </p>
                </div>
            </section>

        </div>

        <!-- ANTECEDENTES HISTÓRICOS DE CERTIFICACIÓN -->
        <section
		v-if="historialConsultado && historialConsultado.certificacion === formulario.certificacion"
            class="antecedentes-certificacion-vue"
            aria-labelledby="titulo-antecedentes"
        >
            <h2 id="titulo-antecedentes">
                Antecedentes históricos de certificación
            </h2>

<div class="lista-antecedentes-vue">
    <article class="registro-antecedente-vue">
        <h3>{{ historialConsultado.certificacion }}</h3>

        <p v-if="historialConsultado.primera_vez">
            <strong>Primera certificación:</strong>
            {{ historialConsultado.primera_vez }}
        </p>

        <p
            v-for="refrendo in historialConsultado.refrendos || []"
            :key="refrendo.numero"
        >
            <strong>
                Refrendo {{ refrendo.numero }}:
            </strong>
            {{ refrendo.anio }}
        </p>
    </article>
</div>
        </section>

        <!-- Confirmacion centrada exclusivamente para refrendo -->
        <section
            v-if="mostrarConfirmacionAntecedentes"
            class="anfeca-confirmacion-antecedentes"
            aria-labelledby="pregunta-confirmacion-antecedentes"
        >
            <p id="pregunta-confirmacion-antecedentes">
                ¿La información de certificación que se presenta es correcta?
            </p>

            <div
                class="anfeca-confirmacion-opciones"
                role="radiogroup"
                aria-labelledby="pregunta-confirmacion-antecedentes"
            >
                <label>
                    <input
                        ref="radioSi"
                        v-model="confirmacionAntecedentes"
                        type="radio"
                        name="confirmacion_antecedentes"
                        value="si"
                        required
                    >
                    Sí
                </label>

                <label>
                    <input
                        ref="radioNo"
                        v-model="confirmacionAntecedentes"
                        type="radio"
                        name="confirmacion_antecedentes"
                        value="no"
                        required
                    >
                    No
                </label>
            </div>

            <div
                v-if="confirmacionAntecedentes === 'no'"
                class="anfeca-confirmacion-observacion"
            >
                <label for="observacion_antecedentes">
                    Indique la información que requiere corrección.
                </label>

                <textarea
                    id="observacion_antecedentes"
                    name="observacion_antecedentes"
                    v-model="observacionAntecedentes"
                    maxlength="300"
                    rows="3"
                    required
                    placeholder="Escriba su observación..."
                ></textarea>

                <small class="anfeca-confirmacion-contador">
                    {{ observacionAntecedentes.length }}/300
                </small>
            </div>

            <input type="hidden" name="huella_antecedentes" :value="huellaAntecedentes">

            <div v-if="confirmacionAntecedentes === 'no'" class="anfeca-confirmacion-notificar">
                <button
                    type="button"
                    class="boton"
                    :disabled="!puedeNotificar"
                    @click="notificarCoordinacion"
                >
                    {{ estadoIncidencia === 'enviando' ? 'Enviando…' : 'Notificar a Coordinación' }}
                </button>
            </div>

            <p
                v-if="mensajeIncidencia"
                :class="estadoIncidencia === 'registrada' ? 'anfeca-confirmacion-correcta' : 'anfeca-confirmacion-error'"
                role="status"
            >
                {{ mensajeIncidencia }}
            </p>

            <p
                v-else-if="incidenciaPendiente"
                class="anfeca-confirmacion-error"
                role="status"
            >
                Su notificación a Coordinación está pendiente de atención. No podrá continuar hasta que se resuelva.
            </p>

            <p
                v-if="confirmacionAntecedentes === 'si' && !incidenciaPendiente"
                class="anfeca-confirmacion-correcta"
                role="status"
            >
                Información confirmada.
            </p>
        </section>

    </div>
</template>

<style scoped>

.anfeca-confirmacion-antecedentes {
    grid-column: 1 / -1;
    box-sizing: border-box;
    width: min(100%, 620px);
    margin: 18px auto 12px;
    padding: 12px 18px;
    border: 1px solid #d9d9d9;
    border-radius: 6px;
    background: #f8f8f8;
    text-align: center;
    font-size: 13px;
    justify-self: center;
}

.anfeca-confirmacion-antecedentes > p {
    margin: 0 0 8px;
    font-weight: 600;
}

.anfeca-confirmacion-opciones {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 32px;
}

.anfeca-confirmacion-opciones label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
}

.anfeca-confirmacion-opciones input {
    width: auto;
    margin: 0;
    accent-color: #a90000;
}

.anfeca-confirmacion-observacion {
    width: 100%;
    margin: 12px auto 0;
}

.anfeca-confirmacion-observacion label {
    display: block;
    margin-bottom: 6px;
}

.anfeca-confirmacion-observacion textarea {
    box-sizing: border-box;
    width: 100%;
    min-height: 65px;
    padding: 8px;
    border: 1px solid #bbb;
    border-radius: 5px;
    font: inherit;
    resize: vertical;
}

.anfeca-confirmacion-contador {
    display: block;
    text-align: right;
    color: #666;
    font-size: 11px;
}

.anfeca-confirmacion-notificar {
    margin-top: 10px;
    text-align: center;
}

.anfeca-confirmacion-antecedentes .anfeca-confirmacion-error {
    margin: 8px 0 0;
    color: #a90000;
    font-size: 12px;
}

.anfeca-confirmacion-antecedentes
.anfeca-confirmacion-correcta {
    margin: 8px 0 0;
    color: #166534;
    font-size: 12px;
}


.opciones-organismo { display: flex; flex-direction: row; flex-wrap: wrap; justify-content: center; gap: 6px 22px; }
.opciones-organismo .inhabilitada { opacity: .5; cursor: not-allowed; }

.nota-area-historica {
    margin: 4px 0 0;
    font-size: 12px;
    color: #4a6274;
}

.aviso-certificado {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-top: 14px;
    padding: 14px 16px;
    border: 1px solid;
    border-radius: 8px;
    font-size: 14px;
    line-height: 1.5;
}

.aviso-certificado-icono {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    font-weight: 700;
}

.aviso-certificado-contenido {
    flex: 1;
    min-width: 0;
}

.aviso-certificado-contenido strong {
    display: block;
    margin-bottom: 4px;
}

.aviso-certificado-contenido p {
    margin: 0;
}

.aviso-certificado-exito {
    background: #ecfdf3;
    border-color: #a6e5bd;
    color: #166534;
}

.aviso-certificado-exito .aviso-certificado-icono {
    background: #166534;
    color: #fff;
}

.aviso-certificado-error {
    background: #fff1f2;
    border-color: #fecdd3;
    color: #9f1239;
}

.aviso-certificado-error .aviso-certificado-icono {
    background: #be123c;
    color: #fff;
}

/* ANFECA - Avisos compactos de certificado */

.anfeca-certificado-encabezado {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 10px;
    min-width: 0;
}

.anfeca-certificado-encabezado label {
    margin: 0;
    flex-shrink: 0;
}

.anfeca-aviso-certificado {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 6px 9px;
    border: 1px solid;
    border-radius: 6px;
    font-size: 12px;
    line-height: 1.35;
    max-width: 100%;
    min-width: 0;
    box-sizing: border-box;
}

.anfeca-aviso-icono {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 17px;
    height: 17px;
    border-radius: 50%;
    flex-shrink: 0;
    font-size: 11px;
    font-weight: 700;
}

.anfeca-aviso-texto {
    overflow-wrap: anywhere;
}

.anfeca-aviso-certificado-error {
    background: #fff1f2;
    border-color: #fecdd3;
    color: #9f1239;
}

.anfeca-aviso-certificado-error .anfeca-aviso-icono {
    background: #be123c;
    color: white;
}

.anfeca-aviso-certificado-exito {
    background: #ecfdf3;
    border-color: #a6e5bd;
    color: #166534;
}

.anfeca-aviso-certificado-exito .anfeca-aviso-icono {
    background: #166534;
    color: white;
}

@media (max-width: 768px) {
    .anfeca-certificado-encabezado {
        flex-direction: column;
        align-items: stretch;
    }

    .anfeca-aviso-certificado {
        width: 100%;
    }
}

</style>


<style>
/* ANFECA - Estilos consolidados de consulta de refrendo */

.consulta-certificado-vue {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    column-gap: 20px;
    row-gap: 8px;
    align-items: start;
    padding-top: 12px !important;
    padding-bottom: 12px !important;
}

.consulta-certificado-vue > .anfeca-refrendo-titulo {
    grid-column: 1 / -1;
    width: 100%;
    text-align: center;
    font-size: 14px;
    font-weight: 700;
    color: #a71930;
    margin: 0;
    padding: 0;
    line-height: 1.2;
}

.consulta-certificado-vue > .consulta-certificado-info,
.consulta-certificado-vue > .consulta-certificado-formulario {
    min-width: 0;
    margin-top: 0;
    padding-top: 0;
}

.consulta-certificado-vue .consulta-certificado-info h2 {
    margin-top: 0;
    margin-bottom: 4px;
}

.consulta-certificado-vue .consulta-certificado-info p {
    margin-top: 0;
    margin-bottom: 0;
    line-height: 1.35;
}

.consulta-certificado-vue
.consulta-certificado-formulario label {
    margin-top: 0;
    margin-bottom: 4px;
}

@media (max-width: 768px) {
    .consulta-certificado-vue {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>

