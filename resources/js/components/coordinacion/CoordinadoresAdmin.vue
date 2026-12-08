<script setup>
/*
 * Administración de coordinadores regionales (alta, edición, cambio de institución/zona, activación, reactivación,
 * nueva liga y recuperación). Laravel valida, autoriza y envía la liga de activación (24 h, un solo uso); aquí solo
 * se captura y se muestra el resultado. Nunca se muestra una contraseña.
 */
import { ref, reactive, computed, watch } from 'vue';
import { useEnvioAdministrativo } from '../../composables/useEnvioAdministrativo.js';
import { LIMITES, filtrarEntrada, normalizarSalida, errorCampo } from '../../utilidades/validacionesCaptura.js';
import ModalDialogo from '../compartidos/ModalDialogo.vue';
import AlertaMensaje from '../compartidos/AlertaMensaje.vue';
import AdscripcionInstitucional from './AdscripcionInstitucional.vue';

const props = defineProps({
    coordinadores: { type: Array, default: () => [] },
    total: { type: Number, default: 0 },
    zonas: { type: Array, default: () => [] },       // [{ numero, nombre }]
    busqueda: { type: String, default: '' },
    urlListado: { type: String, required: true },
    urlRegistrar: { type: String, required: true },
    urlInstitucion: { type: String, required: true },
    estadoActivo: { type: String, default: '' },
    estadoInactivo: { type: String, default: '' },
});

// COORD-08: solo presentación; los códigos de autorización permanecen intactos.
function etiquetaEstado(c) {
    if (c.estado === props.estadoActivo) return 'Activa';
    if (c.estado === props.estadoInactivo) return 'Inactiva';
    const texto = String(c.estado_texto ?? c.estado ?? '').trim().toLocaleLowerCase('es-MX');
    if (texto === 'autorizado') return 'Autorizada';
    if (texto === 'bloqueado') return 'Bloqueada';
    return texto ? texto[0].toLocaleUpperCase('es-MX') + texto.slice(1) : 'Sin información';
}

/* ---------- alta ---------- */
const ETIQUETAS = [['nombre', 'Nombre(s)'], ['paterno', 'Apellido paterno'], ['materno', 'Apellido materno'], ['curp', 'CURP'], ['rfc', 'RFC'], ['telefono', 'Teléfono celular'], ['correo', 'Correo electrónico']];
const OPCIONALES = new Set(['materno', 'telefono']);
const alta = reactive({ abierto: false, registrado: false, formulario: { zona: '', confirmacion: false }, tocados: {} });
const valoresAlta = reactive(Object.fromEntries(ETIQUETAS.map(([c]) => [c, ''])));
const formAlta = ref(null);
const envioAlta = useEnvioAdministrativo();

const erroresAlta = computed(() => Object.fromEntries(ETIQUETAS.map(([c]) => [c, alta.tocados[c]
    ? (!OPCIONALES.has(c) && valoresAlta[c] === '' ? 'Campo obligatorio.' : errorCampo(c, valoresAlta[c])) : ''])));
const altaValida = computed(() => ETIQUETAS.every(([c]) => (OPCIONALES.has(c) || valoresAlta[c] !== '') && errorCampo(c, valoresAlta[c]) === '')
    && alta.formulario.zona !== '' && alta.formulario.confirmacion);

ETIQUETAS.forEach(([c]) => watch(() => valoresAlta[c], (v) => { const f = filtrarEntrada(c, v); if (f !== v) valoresAlta[c] = f; }, { flush: 'sync' }));
function escribir(c) { alta.tocados[c] = true; }
function salir(c) { alta.tocados[c] = true; valoresAlta[c] = normalizarSalida(c, valoresAlta[c]); }
function abrirAlta() {
    if (alta.registrado) { window.location.reload(); return; }
    ETIQUETAS.forEach(([c]) => { valoresAlta[c] = ''; }); alta.tocados = {}; alta.formulario.zona = ''; alta.formulario.confirmacion = false;
    envioAlta.mensaje.value = ''; envioAlta.estado.value = ''; alta.abierto = true;
}
function cerrarAlta() { if (envioAlta.ocupado.value) return; if (alta.registrado) { window.location.reload(); return; } alta.abierto = false; }
function proponerZona(d) { const n = String(d.zona || '').match(/\d+/)?.[0]; if (n && alta.formulario.zona === '') alta.formulario.zona = n; }
const mensajeAlta = ref('');
async function registrar() {
    ETIQUETAS.forEach(([c]) => salir(c));
    if (!altaValida.value || alta.registrado) return;
    const r = await envioAlta.enviar(props.urlRegistrar, new FormData(formAlta.value));
    if (r?.ok) {
        alta.registrado = true;
        mensajeAlta.value = r.datos.enlace_enviado
            ? 'Coordinador registrado. Se envió una liga de activación a su correo (vigente 24 horas, un solo uso).'
            : 'Coordinador registrado, pero no fue posible enviar el correo. Use «Enviar nueva liga».';
    }
}

/* ---------- administración ---------- */
const admin = reactive({ abierto: false, terminado: false, c: null, operacion: 'editar', zona: '', motivo: '', confirmacion: false, nombre: '', paterno: '', materno: '' });
const formAdmin = ref(null);
const envioAdmin = useEnvioAdministrativo();
const mensajeAdmin = ref('');
const OPERACIONES = [['editar', 'Editar datos y adscripción'], ['restablecer', 'Recuperar acceso (enviar liga)'], ['nueva_liga', 'Enviar nueva liga'], ['desactivar', 'Desactivar cuenta'], ['activar', 'Activar cuenta']];
const habilitada = (op) => {
    if (!admin.c) return false;
    if (['restablecer', 'nueva_liga', 'desactivar'].includes(op)) return admin.c.estado === props.estadoActivo;
    if (op === 'activar') return admin.c.estado === props.estadoInactivo;
    return true;
};
const esEdicion = computed(() => admin.operacion === 'editar');
const adminValida = computed(() => admin.motivo.trim().length >= 10 && admin.motivo.length <= 240 && admin.confirmacion
    && (!esEdicion.value || (admin.nombre.trim() !== '' && admin.paterno.trim() !== '' && admin.zona !== '')));
function abrirAdmin(c) {
    Object.assign(admin, { abierto: true, terminado: false, c, operacion: 'editar', zona: c.zona ? String(c.zona) : '', motivo: '', confirmacion: false, nombre: c.nombre ?? '', paterno: c.paterno ?? '', materno: c.materno ?? '' });
    envioAdmin.mensaje.value = ''; envioAdmin.estado.value = ''; mensajeAdmin.value = '';
}
function cerrarAdmin() { if (envioAdmin.ocupado.value) return; if (admin.terminado) { window.location.reload(); return; } admin.abierto = false; }
async function aplicar() {
    if (!adminValida.value || admin.terminado) return;
    const r = await envioAdmin.enviar(admin.c.url, new FormData(formAdmin.value));
    if (r?.ok) {
        admin.terminado = true;
        mensajeAdmin.value = r.datos.enlace_enviado === true
            ? 'Operación realizada. Se envió una liga de activación al correo (vigente 24 horas, un solo uso).'
            : r.datos.enlace_enviado === false
                ? 'Operación realizada, pero no fue posible enviar el correo. Use «Enviar nueva liga».'
                : 'Operación realizada correctamente.';
    }
}
</script>

<template>
    <section class="coord028">
        <h2 class="coord028-titulo">Coordinadores de zona</h2>
        <p>Administración de cuentas y alcance regional.</p>

        <div class="coord028-resumen">
            <div class="coord028-tarjeta"><div>Zonas oficiales</div><div class="coord028-numero">{{ zonas.length }}</div></div>
            <div class="coord028-tarjeta"><div>Cuentas de coordinación registradas</div><div class="coord028-numero">{{ total }}</div></div>
        </div>

        <form method="GET" :action="urlListado" class="coord028-busqueda">
            <input type="search" name="buscar" maxlength="150" :value="busqueda" aria-label="Buscar coordinador" placeholder="Nombre o correo electrónico">
            <button type="submit" class="coord-boton">Buscar</button>
            <a :href="urlListado" class="coord-boton secundario">Limpiar</a>
        </form>

        <div class="cv-tabla-contenedor">
            <table class="coord028-tabla">
                <thead><tr><th>Núm.</th><th>Nombre completo</th><th>Correo electrónico</th><th>Estado de cuenta</th><th>Alcance regional</th><th>Acciones</th></tr></thead>
                <tbody>
                    <tr v-for="c in coordinadores" :key="c.id">
                        <td>{{ c.numero }}</td>
                        <td>{{ c.nombre_completo }}</td>
                        <td>{{ c.correo }}</td>
                        <td>{{ etiquetaEstado(c) }}</td>
                        <td>{{ c.alcance }}</td>
                        <td><button type="button" class="coord-boton secundario" data-coord-administrar @click="abrirAdmin(c)">Administrar</button></td>
                    </tr>
                    <tr v-if="!coordinadores.length"><td colspan="6">No se encontraron coordinadores registrados.</td></tr>
                </tbody>
            </table>
        </div>

        <button type="button" class="coord-boton" id="coord028-abrir" @click="abrirAlta">+ Registrar coordinador</button>

        <!-- Alta -->
        <ModalDialogo :abierto="alta.abierto" titulo="Registrar coordinador de zona" :bloqueado="envioAlta.ocupado.value || alta.registrado" @cerrar="cerrarAlta">
            <form id="coord028-formulario" ref="formAlta" novalidate @submit.prevent="registrar">
                <div class="coord028-campos">
                    <label v-for="[c, etiqueta] in ETIQUETAS" :key="c" class="cv-campo" :class="{ 'cv-invalido': erroresAlta[c] }">
                        {{ etiqueta }}
                        <input v-model="valoresAlta[c]" :name="c" :type="c === 'correo' ? 'email' : 'text'" autocomplete="off"
                               :required="!OPCIONALES.has(c)" :disabled="alta.registrado" @input="escribir(c)" @blur="salir(c)">
                        <small v-if="erroresAlta[c]" class="cv-error">{{ erroresAlta[c] }}</small>
                    </label>
                    <label class="cv-campo">Zona asignada
                        <select v-model="alta.formulario.zona" name="zona" required :disabled="alta.registrado">
                            <option value="">Seleccionar</option>
                            <option v-for="z in zonas" :key="z.numero" :value="String(z.numero)">Zona {{ z.numero }} - {{ z.nombre }}</option>
                        </select>
                    </label>
                    <div class="cv-completo">
                        <AdscripcionInstitucional id-base="coord028-alta" titulo="Institución de adscripción" :url="urlInstitucion" form-id="coord028-formulario" @encontrada="proponerZona" />
                    </div>
                    <label class="cv-campo">Rol <input value="Coordinador" readonly></label>
                    <div class="cv-campo cv-completo">Acceso <div class="coord028-acceso">Liga por correo (24 h, un solo uso)</div></div>
                </div>
                <p>La cuenta tendrá acceso regional únicamente cuando disponga de los privilegios autorizados.</p>
                <label class="cv-confirmacion"><input v-model="alta.formulario.confirmacion" type="checkbox" name="confirmacion" value="1" :disabled="alta.registrado"> Confirmo la identidad y adscripción institucional del coordinador.</label>
                <AlertaMensaje v-if="alta.registrado" tipo="exito" :texto="mensajeAlta" />
                <AlertaMensaje v-else-if="envioAlta.estado.value === 'error'" tipo="error" :texto="envioAlta.mensaje.value" />
                <div class="cv-acciones">
                    <button type="button" class="coord-boton secundario" :disabled="envioAlta.ocupado.value" @click="cerrarAlta">{{ alta.registrado ? 'Finalizar' : 'Cancelar' }}</button>
                    <button v-if="!alta.registrado" type="submit" class="coord-boton" :disabled="envioAlta.ocupado.value">{{ envioAlta.ocupado.value ? 'Registrando…' : 'Registrar' }}</button>
                </div>
            </form>
        </ModalDialogo>

        <!-- Administración -->
        <ModalDialogo :abierto="admin.abierto" titulo="Administrar coordinador" :bloqueado="envioAdmin.ocupado.value || admin.terminado" @cerrar="cerrarAdmin">
            <form v-if="admin.c" id="coord028-admin-form" ref="formAdmin" novalidate @submit.prevent="aplicar">
                <p>Cuenta: <strong id="coord028-cuenta">{{ admin.c.correo }}</strong></p>
                <label class="cv-campo">Operación
                    <select v-model="admin.operacion" name="operacion" required :disabled="admin.terminado">
                        <option v-for="[v, t] in OPERACIONES" :key="v" :value="v" :disabled="!habilitada(v)">{{ t }}</option>
                    </select>
                </label>
                <fieldset v-show="esEdicion" class="coord028-datos">
                    <div class="coord028-campos">
                        <label class="cv-campo">Nombre(s) <input v-model="admin.nombre" name="nombre" :disabled="!esEdicion || admin.terminado" @blur="admin.nombre = normalizarSalida('nombre', admin.nombre)"></label>
                        <label class="cv-campo">Apellido paterno <input v-model="admin.paterno" name="paterno" :disabled="!esEdicion || admin.terminado" @blur="admin.paterno = normalizarSalida('paterno', admin.paterno)"></label>
                        <label class="cv-campo">Apellido materno <input v-model="admin.materno" name="materno" :disabled="!esEdicion || admin.terminado" @blur="admin.materno = normalizarSalida('materno', admin.materno)"></label>
                        <label class="cv-campo">Zona
                            <select v-model="admin.zona" name="zona" :disabled="!esEdicion || admin.terminado">
                                <option value="">Seleccionar</option>
                                <option v-for="z in zonas" :key="z.numero" :value="String(z.numero)">Zona {{ z.numero }} - {{ z.nombre }}</option>
                            </select>
                        </label>
                        <div class="cv-completo">
                            <AdscripcionInstitucional :key="admin.c.id" id-base="coord028-admin" titulo="Institución de adscripción" :url="urlInstitucion"
                                                      form-id="coord028-admin-form" :numero-inicial="admin.c.afiliacion ?? ''" :bloqueada="!esEdicion || admin.terminado" />
                        </div>
                    </div>
                </fieldset>
                <label class="cv-campo">Motivo de la operación
                    <textarea v-model="admin.motivo" name="motivo" minlength="10" maxlength="240" rows="3" required :disabled="admin.terminado"></textarea>
                </label>
                <label class="cv-confirmacion"><input v-model="admin.confirmacion" type="checkbox" name="confirmacion" value="1" :disabled="admin.terminado"> Confirmo la operación administrativa.</label>
                <AlertaMensaje v-if="admin.terminado" tipo="exito" :texto="mensajeAdmin" />
                <AlertaMensaje v-else-if="envioAdmin.estado.value === 'error'" tipo="error" :texto="envioAdmin.mensaje.value" />
                <div class="cv-acciones">
                    <button type="button" class="coord-boton secundario" :disabled="envioAdmin.ocupado.value" @click="cerrarAdmin">{{ admin.terminado ? 'Finalizar' : 'Cancelar' }}</button>
                    <button v-if="!admin.terminado" type="submit" class="coord-boton" :disabled="envioAdmin.ocupado.value || !adminValida">{{ envioAdmin.ocupado.value ? 'Procesando…' : 'Confirmar operación' }}</button>
                </div>
            </form>
        </ModalDialogo>
    </section>
</template>

<style>
.coord028 { font-size: 13px; }
.coord028-titulo, .coord028 .cv-dialogo-cuerpo > h3 { color: #a51c30; }
.coord028-acceso { margin-top:2px; padding:5px 8px; border:1px solid #a5a5a5; border-radius:4px; background:#f8f8f8; overflow-wrap:anywhere; }
.coord028-resumen { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
.coord028-tarjeta { border: 1px solid #ddd; border-radius: 6px; padding: 12px; background: #fff; }
.coord028-numero { font-size: 25px; color: #315b7d; font-weight: 600; }
.coord028-tabla { width: 100%; border-collapse: collapse; }
.coord028-tabla th, .coord028-tabla td { border-bottom: 1px solid #ddd; padding: 9px; text-align: left; }
.coord028-tabla th { background: #edf3f9; }
.coord028-busqueda { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0; }
.coord028-busqueda input { width: min(100%, 300px); min-width: 0; padding: 6px 8px; font-size: 13px; box-sizing: border-box; }
.coord028-campos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
.coord028-datos { border: 0; padding: 10px 0; }
@media (max-width: 650px) { .coord028-campos { grid-template-columns: 1fr; } }
</style>
