<script setup>
/*
 * Tabla de Evaluaciones (H-07, H-08, H-09, H-15). Presentación y captura en Vue; Laravel valida (EvaluacionNumerica),
 * autoriza, bloquea la solicitud y persiste en EVALUACION. La columna Evaluación es EXCLUSIVAMENTE numérica
 * (sin selectores Cumple/No cumple ni Aprobado/No aprobado); el resultado se calcula (≥ mínimo = Aprobado) y nunca se captura.
 * Una entrada inválida se rechaza con mensaje: no se transforma ni se trunca en silencio.
 */
import { reactive, computed } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import ModalDialogo from '../compartidos/ModalDialogo.vue';

const props = defineProps({
    filas: { type: Array, default: () => [] },
    minimo: { type: Number, default: 2000 },
    maximo: { type: Number, default: 5000 },
});

const { ocupado, mensaje, enviar } = useEnvioAdministrativo();
const filas = reactive(props.filas.map((f) => ({ ...f, captura: f.puntuacion === null ? '' : String(f.puntuacion), error: '', aviso: '' })));
const confirmando = reactive({ fila: null });

const formato = (n) => new Intl.NumberFormat('es-MX').format(n);

/** Misma regla que EvaluacionNumerica::validar (Laravel conserva la validación definitiva). */
function errorDe(texto) {
    if (texto === '') return '';
    if (!/^(0|[1-9][0-9]{0,6})$/.test(texto)) return 'Solo números enteros, sin signo, decimales, letras ni separadores.';
    if (Number(texto) > props.maximo) return `No puede exceder ${formato(props.maximo)} puntos.`;
    return '';
}
const resultadoDe = (f) => {
    if (f.evaluada) return f.resultado;
    if (f.requiere_puntuacion === false) return 'Pendiente de dictamen';
    if (f.captura === '' || errorDe(f.captura)) return 'Pendiente';
    return Number(f.captura) >= props.minimo ? 'Aprobado' : 'No aprobado';
};
const clase = (r) => ({ Aprobado: 'ev-aprobado', 'No aprobado': 'ev-no-aprobado', Pendiente: 'ev-pendiente', 'Pendiente de dictamen': 'ev-dictamen' }[r]);
const puedeGuardar = (f) => !f.evaluada && !f.inconsistente && !ocupado.value
    && (f.requiere_puntuacion === false || (f.captura !== '' && !errorDe(f.captura)));

function alEscribir(f) {
    f.error = errorDe(f.captura);   // se informa; no se altera lo escrito
    f.aviso = '';
}

function pedirConfirmacion(f) {
    if (!puedeGuardar(f)) return;
    confirmando.fila = f;
}
async function guardar() {
    const f = confirmando.fila;
    if (!f || f.evaluada) return;   // una fila ya evaluada (solicitud duplicada) no se vuelve a enviar ni a contar
    const r = await enviar(f.urlGuardar, { puntuacion: f.requiere_puntuacion === false ? null : f.captura, confirmacion: true });
    if (r?.ok) {
        const e = r.datos.evaluacion;   // valores RECARGADOS desde PostgreSQL
        const eraPendiente = !f.evaluada;
        Object.assign(f, { evaluada: true, puntuacion: e.puntuacion, captura: e.puntuacion === null ? '' : String(e.puntuacion), resultado: e.resultado, fecha: e.fecha, hora: e.hora, error: '', aviso: r.datos.mensaje });
        // OBS-17.2-08: avisa a los indicadores SOLO tras una respuesta exitosa que cambió el expediente de pendiente a evaluado.
        if (eraPendiente) window.dispatchEvent(new CustomEvent('anfeca:evaluacion-registrada', { detail: { folio: f.folio } }));
    } else {
        f.error = mensaje.value;
    }
    confirmando.fila = null;
}
const total = computed(() => filas.length);
</script>

<template>
    <div class="ev-scroll ev-homologada">
        <table class="ev-tabla coord-tabla" aria-describedby="ev-ayuda">
            <caption id="ev-ayuda" class="ev-ayuda">
                Evaluación numérica: entero de 0 a {{ formato(maximo) }}. Mínimo aprobatorio: {{ formato(minimo) }} puntos. El resultado se calcula automáticamente.
            </caption>
            <thead>
                <tr>
                    <th class="ev-num">Núm.</th>
                    <th>Folio</th>
                    <th>Solicitante / Institución</th>
                    <th>Trámite</th>
                    <th>Evaluación</th>
                    <th>Resultado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="f in filas" :key="f.folio">
                    <td class="ev-num">{{ f.num }}</td>
                    <td>{{ f.folio }}</td>
                    <td><strong>{{ f.solicitante }}</strong><small>{{ f.institucion }}</small></td>
                    <td>{{ f.tramite }}<small>{{ f.area }}</small></td>
                    <td class="ev-celda-evaluacion">
                        <template v-if="f.evaluada">
                            <strong class="ev-puntos">{{ f.puntuacion === null ? 'Sin puntuación' : formato(f.puntuacion) }}</strong>
                            <small>Registrada {{ f.fecha }} {{ f.hora }}</small>
                        </template>
                        <template v-else-if="f.inconsistente">
                            <small class="ev-pendiente">Inconsistencia documental o de datos de refrendo: no evaluable.</small>
                        </template>
                        <template v-else-if="f.requiere_puntuacion === false">
                            <small class="ev-pendiente">Refrendo por artículo 13/14: evaluación sin puntuación.</small>
                        </template>
                        <template v-else>
                            <input
                                v-model="f.captura" type="text" inputmode="numeric" autocomplete="off" class="ev-entrada"
                                :aria-label="`Puntuación del folio ${f.folio}`" :aria-invalid="f.error ? 'true' : 'false'"
                                :disabled="ocupado" placeholder="0–5000" @input="alEscribir(f)" @keydown.enter.prevent="pedirConfirmacion(f)"
                            >
                            <small v-if="f.error" class="ev-error-campo" role="alert">{{ f.error }}</small>
                        </template>
                        <small v-if="f.aviso" class="ev-verde" role="status">{{ f.aviso }}</small>
                    </td>
                    <td><span class="coord-insignia ev-resultado" :class="clase(resultadoDe(f))" :data-resultado="resultadoDe(f)">{{ resultadoDe(f) }}</span></td>
                    <td class="ev-acciones">
                        <div class="ev-acciones-botones">
                            <a :href="f.urlExpediente" class="coord-boton secundario pequeno">Ver expediente</a>
                            <button v-if="!f.evaluada && !f.inconsistente" type="button" class="coord-boton pequeno ev-guardar" :disabled="!puedeGuardar(f)" @click="pedirConfirmacion(f)">Guardar</button>
                        </div>
                    </td>
                </tr>
                <tr v-if="!total"><td colspan="7">No se encontraron expedientes completos.</td></tr>
            </tbody>
        </table>

        <ModalDialogo :abierto="confirmando.fila !== null" titulo="Confirmar evaluación" :bloqueado="ocupado" @cerrar="confirmando.fila = null">
            <template v-if="confirmando.fila">
                <p>
                    Folio <strong>{{ confirmando.fila.folio }}</strong>:
                    <template v-if="confirmando.fila.requiere_puntuacion === false">evaluación <strong>sin puntuación</strong> (artículo 13/14).</template>
                    <template v-else>puntuación <strong>{{ formato(Number(confirmando.fila.captura)) }}</strong> ({{ resultadoDe(confirmando.fila) }}).</template>  Una vez registrada no podrá modificarse desde esta pantalla.
                </p>
                <div class="ev-acciones-modal">
                    <button type="button" class="ev-boton" :disabled="ocupado" @click="guardar">Confirmar y guardar</button>
                    <button type="button" class="ev-boton" :disabled="ocupado" @click="confirmando.fila = null">Cancelar</button>
                </div>
            </template>
        </ModalDialogo>
    </div>
</template>

<style scoped>
/* OBS-04 (homologación visual con el 8097): encabezado, acciones, botones e insignias de resultado. Solo presentación. */
.ev-homologada .ev-tabla thead th { background: #f8f1f2; color: #333; }
.ev-acciones { min-width: 175px; }
.ev-acciones-botones { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
.ev-acciones-botones .coord-boton { white-space: nowrap; text-decoration: none; min-height: 26px; box-sizing: border-box; font-size: 12px; }
.ev-guardar:disabled { opacity: .45; cursor: not-allowed; }
.ev-resultado { display: inline-block; white-space: nowrap; }
.ev-resultado.ev-aprobado { background: #e8f5e9; color: #166534; }
.ev-resultado.ev-no-aprobado { background: #fce8e8; color: #a51c30; }
.ev-resultado.ev-pendiente { background: #fff3d6; color: #946200; }
.ev-resultado.ev-dictamen { background: #eeeeee; color: #555555; }
</style>
