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
const filas = reactive(props.filas.map((f) => ({ ...f, captura: f.puntuacion === null ? '' : String(f.puntuacion), error: '', aviso: '', archivo: { estado: 'sin_archivo', nombre: '', token: '', error: '' } })));
const entradasArchivo = {};   // referencias a los <input type=file> por folio (no se guarda nada en el navegador)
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
    if (f.ambigua) return 'Evaluaciones históricas múltiples';
    if (f.evidencia_pendiente) return 'Pendiente de evidencia';
    if (f.evaluada) return f.resultado;
    if (f.requiere_puntuacion === false) return 'Pendiente de dictamen';
    if (f.captura === '' || errorDe(f.captura)) return 'Pendiente';
    return Number(f.captura) >= props.minimo ? 'Aprobado' : 'No aprobado';
};
const clase = (r) => ({ Aprobado: 'ev-aprobado', 'No aprobado': 'ev-no-aprobado', Pendiente: 'ev-pendiente', 'Pendiente de dictamen': 'ev-dictamen', 'Pendiente de evidencia': 'ev-pendiente' }[r]);
const evidenciaLista = (f) => f.archivo.estado === 'cargado' && f.archivo.token !== '';
const puedeGuardar = (f) => !f.evaluada && !f.inconsistente && !ocupado.value
    && (f.requiere_puntuacion === false || (f.captura !== '' && !errorDe(f.captura) && evidenciaLista(f)));
const MENSAJE_EVIDENCIA = 'Debes cargar el archivo Excel que respalda la evaluación antes de guardar el puntaje';
const tamanoLegible = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
const textoArchivo = (f) => ({
    sin_archivo: 'Sin archivo Excel', validando: 'Validando archivo…', cargado: `Cargado y validado: ${f.archivo.nombre}`, rechazado: f.archivo.error,
}[f.archivo.estado]);

function elegirArchivo(f) { if (!ocupado.value) entradasArchivo[f.folio]?.click(); }
async function alElegir(f, ev) {
    const archivo = ev.target.files?.[0];
    ev.target.value = '';   // permite volver a elegir el mismo archivo
    if (!archivo) return;
    if (f.archivo.token) await descartar(f, false);   // sustituir: el anterior se descarta
    for (let i = 0; i < 40 && ocupado.value; i++) await new Promise((r) => setTimeout(r, 100));   // espera a que termine un envío en curso (p. ej. descartar el archivo anterior)
    f.archivo = { estado: 'validando', nombre: archivo.name, token: '', error: '' };
    const datos = new FormData(); datos.append('excel', archivo);
    const r = await enviar(f.urlEvidencia, datos);
    if (r && r.ok) {
        f.archivo = { estado: 'cargado', nombre: r.datos.evidencia.nombre, token: r.datos.evidencia.token, error: '', tamano: r.datos.evidencia.tamano };
        f.error = '';
    } else {
        f.archivo = { estado: 'rechazado', nombre: archivo.name, token: '', error: mensaje.value || 'El archivo no pudo validarse.' };
    }
}
async function descartar(f, informar = true) {
    const token = f.archivo.token;
    f.archivo = { estado: 'sin_archivo', nombre: '', token: '', error: '' };
    if (token) await enviar(f.urlEvidencia, { token }, { metodo: 'DELETE' });
    if (informar) f.error = '';
}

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
    const r = await enviar(f.urlGuardar, { puntuacion: f.requiere_puntuacion === false ? null : f.captura, confirmacion: true, ...(f.requiere_puntuacion === false ? {} : { evidencia: f.archivo.token }) });
    if (r?.ok) {
        const e = r.datos.evaluacion;   // valores RECARGADOS desde PostgreSQL
        const eraPendiente = !f.evaluada;
        Object.assign(f, { evidencia: { estado: f.requiere_puntuacion === false ? 'no_aplica' : 'registrada', etiqueta: f.requiere_puntuacion === false ? 'No aplica' : 'Evidencia registrada', nombre: f.archivo.nombre }, archivo: { estado: 'sin_archivo', nombre: '', token: '', error: '' }, evaluada: true, puntuacion: e.puntuacion, captura: e.puntuacion === null ? '' : String(e.puntuacion), resultado: e.resultado, fecha: e.fecha, hora: e.hora, error: '', aviso: r.datos.mensaje });
        // OBS-17.2-08: avisa a los indicadores SOLO tras una respuesta exitosa que cambió el expediente de pendiente a evaluado.
        if (eraPendiente) window.dispatchEvent(new CustomEvent('anfeca:evaluacion-registrada', { detail: { folio: f.folio } }));
    } else {
        f.error = mensaje.value;
        if (r && r.estado === 503) { f.evidencia_pendiente = true; f.evidencia = { estado: 'pendiente_confirmacion', etiqueta: 'Evidencia pendiente de confirmación' }; }   // registrada en PostgreSQL pero NO concluida
    }
    confirmando.fila = null;
}
async function reintentarConfirmacion(f) {
    const r = await enviar(f.urlReconciliar, {});
    if (r && r.ok) {
        const e = r.datos.evaluacion;
        Object.assign(f, { evidencia_pendiente: false, evaluada: true, puntuacion: e.puntuacion, captura: String(e.puntuacion), resultado: e.resultado, fecha: e.fecha, hora: e.hora, evidencia: r.datos.evidencia, error: '', aviso: r.datos.mensaje });
        window.dispatchEvent(new CustomEvent('anfeca:evaluacion-registrada', { detail: { folio: f.folio } }));   // solo ahora la evaluación está concluida
    } else {
        f.error = mensaje.value;
    }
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
                            <small v-if="f.evidencia && f.evidencia.estado === 'registrada'" class="ev-evidencia-ok" data-evidencia="registrada">
                                Evidencia Excel registrada <a :href="f.urlEvidencia" class="ev-descarga" download>Descargar</a>
                            </small>
                            <small v-else-if="f.evidencia && f.evidencia.estado === 'historica_sin_evidencia'" class="ev-pendiente" data-evidencia="historica_sin_evidencia">Evaluación histórica sin evidencia Excel</small>
                        </template>
                        <template v-else-if="f.evidencia_pendiente">
                            <small class="ev-pendiente" role="status" data-evidencia="pendiente_confirmacion">Evaluación registrada, pero la confirmación de su evidencia Excel está pendiente: aún NO se considera concluida.</small>
                            <button type="button" class="ev-enlace" :disabled="ocupado" @click="reintentarConfirmacion(f)">Reintentar confirmación</button>
                            <small v-if="f.error" class="ev-error-campo" role="alert">{{ f.error }}</small>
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
                            <span class="ev-carga">
                                <button type="button" class="ev-icono-excel" :class="'ev-' + f.archivo.estado" :disabled="ocupado" :data-estado-archivo="f.archivo.estado"
                                        :aria-label="`Cargar archivo Excel de evidencia del folio ${f.folio}. ${textoArchivo(f)}`" :title="'Cargar archivo Excel (.xlsx) que respalda la evaluación'"
                                        @click="elegirArchivo(f)">
                                    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="2" fill="none" stroke="currentColor" stroke-width="1.6" /><path d="M8 8l8 8M16 8l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg>
                                </button>
                                <input :ref="(el) => { entradasArchivo[f.folio] = el }" type="file" class="ev-archivo-oculto" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                       tabindex="-1" :aria-label="`Archivo Excel del folio ${f.folio}`" @change="alElegir(f, $event)">
                            </span>
                            <small class="ev-estado-archivo" :class="'ev-ea-' + f.archivo.estado" :role="f.archivo.estado === 'rechazado' ? 'alert' : 'status'">{{ textoArchivo(f) }}
                                <button v-if="f.archivo.estado === 'cargado' || f.archivo.estado === 'rechazado'" type="button" class="ev-enlace" :disabled="ocupado" @click="descartar(f)">Quitar</button>
                            </small>
                            <small v-if="f.archivo.estado === 'sin_archivo' && f.captura !== '' && !f.error" class="ev-pendiente" data-requisito-evidencia>{{ MENSAJE_EVIDENCIA }}</small>
                            <small v-if="f.error" class="ev-error-campo" role="alert">{{ f.error }}</small>
                        </template>
                        <small v-if="f.aviso" class="ev-verde" role="status">{{ f.aviso }}</small>
                    </td>
                    <td><span class="coord-insignia ev-resultado" :class="clase(resultadoDe(f))" :data-resultado="resultadoDe(f)">{{ resultadoDe(f) }}</span></td>
                    <td class="ev-acciones">
                        <div class="ev-acciones-botones">
                            <a :href="f.urlExpediente" class="coord-boton secundario pequeno">Ver expediente</a>
                            <button v-if="!f.evaluada && !f.inconsistente && !f.evidencia_pendiente" type="button" class="coord-boton pequeno ev-guardar" :disabled="!puedeGuardar(f)" @click="pedirConfirmacion(f)">Guardar</button>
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
                    <template v-else>puntuación <strong>{{ formato(Number(confirmando.fila.captura)) }}</strong> ({{ resultadoDe(confirmando.fila) }}), respaldada por el archivo <strong>{{ confirmando.fila.archivo.nombre }}</strong>.</template>  Una vez registrada no podrá modificarse desde esta pantalla.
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
.ev-carga { display: inline-flex; align-items: center; margin-left: 6px; vertical-align: middle; }
.ev-icono-excel { background: #fff; border: 1px solid #1d6f42; color: #1d6f42; border-radius: 4px; width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; padding: 0; }
.ev-icono-excel:focus-visible { outline: 3px solid #0b57d0; outline-offset: 2px; }
.ev-icono-excel.ev-cargado { background: #1d6f42; color: #fff; }
.ev-icono-excel.ev-rechazado { border-color: #a51c30; color: #a51c30; }
.ev-icono-excel:disabled { opacity: .5; cursor: not-allowed; }
.ev-archivo-oculto { position: absolute; width: 1px; height: 1px; opacity: 0; overflow: hidden; pointer-events: none; }
.ev-estado-archivo { display: block; }
.ev-ea-cargado { color: #166534; } .ev-ea-rechazado { color: #a51c30; } .ev-evidencia-ok { color: #166534; }
.ev-enlace { background: none; border: 0; color: #0b57d0; text-decoration: underline; cursor: pointer; font-size: inherit; padding: 0 0 0 6px; }
.ev-resultado { display: inline-block; white-space: nowrap; }
.ev-resultado.ev-aprobado { background: #e8f5e9; color: #166534; }
.ev-resultado.ev-no-aprobado { background: #fce8e8; color: #a51c30; }
.ev-resultado.ev-pendiente { background: #fff3d6; color: #946200; }
.ev-resultado.ev-dictamen { background: #eeeeee; color: #555555; }
</style>
