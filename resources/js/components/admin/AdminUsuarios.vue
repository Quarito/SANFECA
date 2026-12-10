<script setup>
/*
 * F17-02 · Usuarios del módulo técnico. Presentación e interacción en Vue; validaciones, autorización, reautenticación y auditoría en Laravel.
 * Solo se capturan: nombre, apellidos, CURP, RFC, correo, contraseña y confirmación, perfil y (regional) zona e institución.
 * Las contraseñas nunca se muestran, se guardan ni se envían a otro lugar que no sea la operación solicitada.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import ModalDialogo from '../compartidos/ModalDialogo.vue';
import { tokenCsrf } from '../../composables/useEnvioAdministrativo.js';

const props = defineProps({
    urls: { type: Object, required: true }, puedeGestionar: Boolean, perfiles: { type: Array, default: () => [] },
    zonas: { type: Array, default: () => [] }, instituciones: { type: Array, default: () => [] },
});

const filtros = reactive({ q: '', rol: '', estatus: '', autorizacion: '', pagina: 1, por_pagina: '25' });
const lista = ref({ datos: [], meta: { total: 0, ultima_pagina: 1 } });
const cargando = ref(false);
const aviso = ref({ tipo: '', texto: '' });
const detalle = ref(null);
const detalleAbierto = ref(false);
const detalleCargando = ref(false);
const detalleError = ref('');
let consultaDetalle = 0;
const modal = reactive({ tipo: '', cuenta: null, errores: {}, ocupado: false, general: '' });
const reauth = reactive({ abierto: false, password: '', error: '', ocupado: false, pendiente: null });
const alta = reactive({ perfil: 'superusuario', nombre: '', paterno: '', materno: '', curp: '', rfc: '', correo: '', password: '', password_confirmation: '', zona: '', institucion: '' });
const edicion = reactive({ nombre: '', paterno: '', materno: '', zona: '', institucion: '' });
const clave = reactive({ password: '', password_confirmation: '' });
const institucionesZona = computed(() => props.instituciones.filter((i) => String(i.zona) === String(alta.zona || edicion.zona)));

async function api(url, { metodo = 'GET', cuerpo = null } = {}) {
    const r = await fetch(url, { method: metodo, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': tokenCsrf(), ...(cuerpo ? { 'Content-Type': 'application/json' } : {}) }, body: cuerpo ? JSON.stringify(cuerpo) : null });
    const datos = await r.json().catch(() => ({}));
    return { ok: r.ok, estado: r.status, datos };
}
const aplanar = (d) => Object.fromEntries(Object.entries(d?.errors || {}).map(([k, v]) => [k, v.join(' ')]));

async function cargar() {
    cargando.value = true;
    const p = new URLSearchParams(); Object.entries(filtros).forEach(([k, v]) => { if (v !== '' && v !== null) p.set(k, v); });
    const r = await api(`${props.urls.datos}?${p}`);
    if (r.ok) lista.value = r.datos; else aviso.value = { tipo: 'error', texto: r.datos.message || 'No fue posible consultar las cuentas.' };
    cargando.value = false;
}
let espera = null;
watch(() => [filtros.q, filtros.rol, filtros.estatus, filtros.autorizacion, filtros.por_pagina], () => { clearTimeout(espera); espera = setTimeout(() => { filtros.pagina = 1; cargar(); }, 300); });
onMounted(cargar);

async function verDetalle(c) {
    const consulta = ++consultaDetalle;
    detalle.value = null;
    detalleError.value = '';
    detalleCargando.value = true;
    detalleAbierto.value = true;

    try {
        const r = await api(
            props.urls.detalle.replace('{id}', c.id)
        );
        if (consulta !== consultaDetalle) return;

        if (r.ok && r.datos && r.datos.diagnostico && r.datos.permisos) {
            detalle.value = r.datos;
        } else {
            detalleError.value =
                'No fue posible consultar el detalle de la cuenta.';
        }
    } catch {
        if (consulta === consultaDetalle) {
            detalleError.value =
                'No fue posible establecer comunicacion con el servidor.';
        }
    } finally {
        if (consulta === consultaDetalle) {
            detalleCargando.value = false;
        }
    }
}

function cerrarDetalle() {
    consultaDetalle++;
    detalleAbierto.value = false;
    detalleCargando.value = false;
    detalle.value = null;
    detalleError.value = '';
}

function abrir(tipo, cuenta = null) {
    Object.assign(modal, { tipo, cuenta, errores: {}, general: '', ocupado: false });
    if (tipo === 'editar' && cuenta) { const [n, ...a] = cuenta.nombre.split(' '); Object.assign(edicion, { nombre: n, paterno: a.join(' '), materno: '', zona: cuenta.zona ? String(cuenta.zona) : '', institucion: '' }); }
    if (tipo === 'restablecer' || tipo === 'activar') { clave.password = ''; clave.password_confirmation = ''; }
}
function cerrarModal() { if (!modal.ocupado) modal.tipo = ''; }

/** Ejecuta una operación sensible; si el servidor exige reautenticación (423) abre el diálogo y la reintenta al confirmar. */
async function operar(url, cuerpo, alExito) {
    modal.ocupado = true; modal.general = ''; modal.errores = {};
    const r = await api(url, { metodo: 'POST', cuerpo });
    modal.ocupado = false;
    if (r.estado === 423) { reauth.pendiente = () => operar(url, cuerpo, alExito); reauth.password = ''; reauth.error = ''; reauth.abierto = true; return; }
    if (!r.ok) { modal.errores = aplanar(r.datos); modal.general = Object.keys(modal.errores).length ? '' : (r.datos.message || 'No fue posible completar la operación.'); return; }
    modal.tipo = ''; aviso.value = { tipo: 'exito', texto: alExito }; await cargar();
}
async function confirmarReauth() {
    reauth.ocupado = true; reauth.error = '';
    const r = await api(props.urls.reautenticar, { metodo: 'POST', cuerpo: { password: reauth.password } });
    reauth.ocupado = false; reauth.password = '';
    if (!r.ok) { reauth.error = r.datos.message || 'No fue posible confirmar la contraseña.'; return; }
    reauth.abierto = false; const f = reauth.pendiente; reauth.pendiente = null; if (f) await f();
}
const enviarAlta = () => operar(props.urls.alta, { ...alta }, 'Cuenta creada. La persona puede iniciar sesión con la contraseña indicada.');
const op = (c, nombre) => props.urls.operacion.replace('{id}', c.id).replace('{op}', nombre);
const desactivar = () => operar(op(modal.cuenta, 'desactivar'), {}, 'Cuenta desactivada.');
const activar = () => operar(op(modal.cuenta, 'activar'), modal.cuenta.rol === 'coordinador' ? {} : { ...clave }, 'Cuenta activada.');
const restablecer = () => operar(op(modal.cuenta, 'restablecer'), { ...clave }, 'Contraseña restablecida; las sesiones abiertas de esa cuenta dejan de ser válidas.');
const nuevaLiga = () => operar(op(modal.cuenta, 'nueva-liga'), {}, 'Se emitió una nueva liga de activación (se envía por correo si el transporte está disponible).');
const editar = () => operar(op(modal.cuenta, 'editar'), { ...edicion }, 'Datos administrativos actualizados.');
</script>

<template>
    <section class="adm" aria-labelledby="usr-t">
        <h1 id="usr-t">Usuarios</h1>
        <p class="adm-nota">Cuentas administrativas (superusuario y coordinador regional) y consulta de las demás. Las operaciones sensibles piden confirmar su contraseña y quedan en el registro de auditoría.</p>
        <div v-if="aviso.texto" class="adm-aviso" :class="aviso.tipo" role="status">{{ aviso.texto }}</div>

        <form class="adm-filtros" role="search" @submit.prevent="cargar">
            <label>Buscar <input v-model.trim="filtros.q" type="search" maxlength="100" placeholder="Correo o nombre"></label>
            <label>Perfil <select v-model="filtros.rol"><option value="">Todos</option><option>superusuario</option><option>coordinador</option><option>admin</option><option>solicitante</option></select></label>
            <label>Estado de la cuenta <select v-model="filtros.estatus"><option value="">Todos</option><option>ACTIVO</option><option>INACTIVO</option></select></label>
            <label>Datos personales <select v-model="filtros.autorizacion"><option value="">Todos</option><option value="historica">Autorizados (antecedente histórico)</option></select></label>
            <button v-if="puedeGestionar" type="button" class="coord-boton" data-accion="alta" @click="abrir('alta')">Nueva cuenta</button>
        </form>

        <div class="adm-scroll"><table class="coord-tabla adm-tabla" aria-busy="cargando">
            <thead><tr><th class="adm-c-id">#</th><th>Correo</th><th>Nombre</th><th>Perfil</th><th>Estado de la cuenta</th><th>Datos personales</th><th class="adm-c-zona">Zona</th><th class="adm-c-acc">Acciones</th></tr></thead>
            <tbody>
                <tr v-for="c in lista.datos" :key="c.id">
                    <td>{{ c.id }}</td><td>{{ c.correo }}</td><td>{{ c.nombre }}</td><td>{{ c.rol }}</td>
                    <td><span class="coord-insignia" :class="c.habilitada ? 'adm-ok' : 'adm-error'">{{ c.estatus }}</span></td>
                    <td><span class="adm-datos" :data-autorizacion="c.autorizacion_datos?.codigo">{{ c.autorizacion_datos?.etiqueta ?? '—' }}</span></td><td class="adm-c-zona">{{ c.zona ?? '—' }}</td>
                    <td class="adm-c-acc"><div class="adm-acciones">
                        <button type="button" class="coord-boton secundario pequeno" @click="verDetalle(c)">Permisos y diagnóstico</button>
                        <template v-if="puedeGestionar && c.gestionable">
                            <button type="button" class="coord-boton secundario pequeno" @click="abrir('editar', c)">Editar</button>
                            <button v-if="c.habilitada" type="button" class="coord-boton secundario pequeno" @click="abrir('restablecer', c)">Restablecer contraseña</button>
                            <button v-if="c.habilitada" type="button" class="coord-boton secundario pequeno" @click="abrir('desactivar', c)">Desactivar</button>
                            <button v-else type="button" class="coord-boton secundario pequeno" @click="abrir('activar', c)">Activar</button>
                            <button v-if="c.rol === 'coordinador' && c.habilitada" type="button" class="coord-boton secundario pequeno" @click="abrir('nueva-liga', c)">Nueva liga</button>
                        </template>
                    </div></td>
                </tr>
                <tr v-if="!lista.datos.length"><td colspan="8">Sin cuentas con esos criterios.</td></tr>
            </tbody></table></div>
        <div class="adm-pie"><span>{{ lista.meta.total }} cuenta(s)</span>
            <button type="button" class="coord-boton secundario pequeno" :disabled="filtros.pagina <= 1" @click="filtros.pagina--; cargar()">Anterior</button>
            <span>Página {{ filtros.pagina }} de {{ lista.meta.ultima_pagina }}</span>
            <button type="button" class="coord-boton secundario pequeno" :disabled="filtros.pagina >= lista.meta.ultima_pagina" @click="filtros.pagina++; cargar()">Siguiente</button></div>


        <ModalDialogo
            :abierto="detalleAbierto"
            titulo="Permisos y diagnóstico"
            @cerrar="cerrarDetalle">

            <div class="adm-detalle-modal">

                <p v-if="detalleCargando" role="status">
                    Consultando información de la cuenta...
                </p>

                <p v-else-if="detalleError"
                   class="adm-aviso error" role="alert">
                    {{ detalleError }}
                </p>

                <template v-else-if="detalle">

                    <div class="adm-seccion">
                        <h4>Identificación de la cuenta</h4>
                        <div class="adm-resumen">
                            <div>
                                <small>Cuenta</small>
                                <strong>#{{ detalle.id }}</strong>
                            </div>
                            <div>
                                <small>Perfil</small>
                                <strong>{{ detalle.rol }}</strong>
                            </div>
                            <div>
                                <small>Estado de la cuenta</small>
                                <strong>{{ detalle.estatus }}</strong>
                            </div>
                            <div>
                                <small>Datos personales</small>
                                <strong data-campo="autorizacion-datos">{{ detalle.autorizacion_datos?.etiqueta ?? '—' }}</strong>
                            </div>
                        </div>
                    </div>

                    <div class="adm-seccion" data-seccion="permisos">
                        <h4>Permisos y facultades efectivas</h4>
                        <div class="adm-resumen">
                            <div>
                                <small>Rol institucional</small>
                                <strong>{{ detalle.permisos.rol_institucional }}</strong>
                            </div>
                            <div>
                                <small>Estado de cuenta</small>
                                <strong>{{ detalle.permisos.estado_cuenta.valor }}</strong>
                            </div>
                            <div>
                                <small>Autorización de datos personales</small>
                                <strong>{{ detalle.permisos.autorizacion_datos?.etiqueta ?? '—' }}</strong>
                            </div>
                            <div>
                                <small>Estado de persona</small>
                                <strong>{{ detalle.permisos.estado_persona }}</strong>
                            </div>
                            <div>
                                <small>Alcance</small>
                                <strong>{{ detalle.permisos.alcance }}</strong>
                            </div>
                            <div v-if="detalle.permisos.autorizacion_tecnica.aplica">
                                <small>Autorización técnica</small>
                                <strong>{{ detalle.permisos.autorizacion_tecnica.vigente ? 'Vigente (' + detalle.permisos.autorizacion_tecnica.facultades.join(', ') + ')' : (detalle.permisos.autorizacion_tecnica.registrada ? 'No vigente (' + detalle.permisos.autorizacion_tecnica.motivo + ')' : 'Sin autorización técnica') }}</strong>
                            </div>
                        </div>
                        <h5>Facultades funcionales</h5>
                        <ul class="adm-privilegios" data-lista="facultades">
                            <li v-for="f in detalle.permisos.facultades"
                                :key="f.clave">
                                <strong>{{ f.concedida ? 'Concedida' : 'No concedida' }}:</strong>
                                {{ f.etiqueta }} <small>({{ f.origen }})</small>
                            </li>
                        </ul>
                        <h5>Causas de bloqueo</h5>
                        <ul v-if="detalle.permisos.causas_bloqueo.length"
                            class="adm-privilegios" data-lista="bloqueo">
                            <li v-for="c in detalle.permisos.causas_bloqueo"
                                :key="c.codigo">
                                <strong>{{ c.gravedad }}:</strong> {{ c.mensaje }}
                            </li>
                        </ul>
                        <p v-else>Sin causas de bloqueo.</p>
                        <p class="adm-ayuda">{{ detalle.permisos.nota }}</p>
                    </div>

                    <div class="adm-seccion">
                        <h4>Diagnóstico de acceso</h4>
                        <ul class="adm-privilegios">
                            <li v-for="c in detalle.diagnostico.causas"
                                :key="c.codigo">
                                <strong>{{ c.gravedad }}:</strong>
                                {{ c.mensaje }}
                            </li>
                        </ul>
                        <p v-if="!detalle.diagnostico.causas?.length"
                           class="adm-aviso exito">
                            Sin causas detectadas que impidan el acceso.
                        </p>
                    </div>

                </template>

                <div class="adm-botones">
                    <button type="button"
                            class="coord-boton"
                            @click="cerrarDetalle">
                        Cerrar
                    </button>
                </div>
            </div>
        </ModalDialogo>


        <!-- Alta -->
        <ModalDialogo :abierto="modal.tipo === 'alta'" titulo="Nueva cuenta administrativa" :bloqueado="modal.ocupado" @cerrar="cerrarModal">
            <form class="adm-form" @submit.prevent="enviarAlta" autocomplete="off">
                <p class="adm-ayuda adm-ancho">
                    Complete los datos para habilitar
                    una cuenta administrativa.
                </p>
                <h4 class="adm-titulo-seccion adm-ancho">
                    Perfil y datos personales
                </h4>
                <label>Perfil<select v-model="alta.perfil"><option v-for="p in perfiles" :key="p.valor" :value="p.valor">{{ p.etiqueta }}</option></select></label>
                <label>Nombre(s)<input v-model.trim="alta.nombre" required maxlength="150"><small class="error">{{ modal.errores.nombre }}</small></label>
                <label>Apellido paterno<input v-model.trim="alta.paterno" required maxlength="60"><small class="error">{{ modal.errores.paterno }}</small></label>
                <label>Apellido materno<input v-model.trim="alta.materno" maxlength="60"></label>
                <label>CURP<input v-model.trim="alta.curp" required maxlength="18" style="text-transform: uppercase"><small class="error">{{ modal.errores.curp }}</small></label>
                <label>RFC<input v-model.trim="alta.rfc" required maxlength="13" style="text-transform: uppercase"><small class="error">{{ modal.errores.rfc }}</small></label>
                <h4 class="adm-titulo-seccion adm-ancho">
                    Credenciales de acceso
                </h4>
                <label class="adm-ancho">Correo electrónico<input v-model.trim="alta.correo" type="email" required maxlength="150" autocomplete="off"><small class="error">{{ modal.errores.correo }}</small></label>
                <label>Contraseña (mínimo 12, mayúsculas, minúsculas, números y símbolos)<input v-model="alta.password" type="password" required autocomplete="new-password"><small class="error">{{ modal.errores.password }}</small></label>
                <label>Confirmación de la contraseña<input v-model="alta.password_confirmation" type="password" required autocomplete="new-password"></label>
                <template v-if="alta.perfil === 'coordinador'">
                    <label>Zona<select v-model="alta.zona" required><option value="">Seleccione</option><option v-for="z in zonas" :key="z" :value="String(z)">Zona {{ z }}</option></select><small class="error">{{ modal.errores.zona }}</small></label>
                    <label>Institución de adscripción<select v-model="alta.institucion" required><option value="">Seleccione</option><option v-for="i in institucionesZona" :key="i.id" :value="i.id">{{ i.nombre }}</option></select><small class="error">{{ modal.errores.institucion }}</small></label>
                </template>
                <p v-if="modal.general" class="error" role="alert">{{ modal.general }}</p>
                <div class="adm-botones"><button type="submit" class="coord-boton" :disabled="modal.ocupado">Crear cuenta</button><button type="button" class="coord-boton secundario" :disabled="modal.ocupado" @click="cerrarModal">Cancelar</button></div>
            </form>
        </ModalDialogo>

        <!-- Editar -->
        <ModalDialogo :abierto="modal.tipo === 'editar'" titulo="Editar datos administrativos" :bloqueado="modal.ocupado" @cerrar="cerrarModal">
            <form class="adm-form" @submit.prevent="editar">
                <label>Nombre(s)<input v-model.trim="edicion.nombre" required maxlength="150"><small class="error">{{ modal.errores.nombre }}</small></label>
                <label>Apellido paterno<input v-model.trim="edicion.paterno" required maxlength="60"><small class="error">{{ modal.errores.paterno }}</small></label>
                <label>Apellido materno<input v-model.trim="edicion.materno" maxlength="60"></label>
                <template v-if="modal.cuenta?.rol === 'coordinador'">
                    <label>Zona<select v-model="edicion.zona" required><option value="">Seleccione</option><option v-for="z in zonas" :key="z" :value="String(z)">Zona {{ z }}</option></select></label>
                    <label>Institución<select v-model="edicion.institucion" required><option value="">Seleccione</option><option v-for="i in institucionesZona" :key="i.id" :value="i.id">{{ i.nombre }}</option></select></label>
                </template>
                <p v-if="modal.general" class="error" role="alert">{{ modal.general }}</p>
                <div class="adm-botones"><button type="submit" class="coord-boton" :disabled="modal.ocupado">Guardar</button><button type="button" class="coord-boton secundario" :disabled="modal.ocupado" @click="cerrarModal">Cancelar</button></div>
            </form>
        </ModalDialogo>

        <!-- Restablecer / activar con contraseña -->
        <ModalDialogo :abierto="modal.tipo === 'restablecer' || (modal.tipo === 'activar' && modal.cuenta?.rol !== 'coordinador')" :titulo="modal.tipo === 'activar' ? 'Activar cuenta' : 'Restablecer contraseña'" :bloqueado="modal.ocupado" @cerrar="cerrarModal">
            <form class="adm-form" @submit.prevent="modal.tipo === 'activar' ? activar() : restablecer()" autocomplete="off">
                <label>Nueva contraseña<input v-model="clave.password" type="password" required autocomplete="new-password"><small class="error">{{ modal.errores.password }}</small></label>
                <label>Confirmación<input v-model="clave.password_confirmation" type="password" required autocomplete="new-password"></label>
                <p v-if="modal.general" class="error" role="alert">{{ modal.general }}</p>
                <div class="adm-botones"><button type="submit" class="coord-boton" :disabled="modal.ocupado">Confirmar</button><button type="button" class="coord-boton secundario" :disabled="modal.ocupado" @click="cerrarModal">Cancelar</button></div>
            </form>
        </ModalDialogo>

        <!-- Confirmaciones simples -->
        <ModalDialogo :abierto="['desactivar', 'nueva-liga'].includes(modal.tipo) || (modal.tipo === 'activar' && modal.cuenta?.rol === 'coordinador')" :titulo="modal.tipo === 'desactivar' ? 'Desactivar cuenta' : modal.tipo === 'activar' ? 'Activar cuenta' : 'Nueva liga de activación'" :bloqueado="modal.ocupado" @cerrar="cerrarModal">
            <p>Cuenta <strong>{{ modal.cuenta?.correo }}</strong>. {{ modal.tipo === 'desactivar' ? 'La persona no podrá iniciar sesión hasta que se reactive.' : 'Se emite una liga de un solo uso y 24 horas.' }}</p>
            <p v-if="modal.general" class="error" role="alert">{{ modal.general }}</p>
            <div class="adm-botones"><button type="button" class="coord-boton" :disabled="modal.ocupado" @click="modal.tipo === 'desactivar' ? desactivar() : modal.tipo === 'activar' ? activar() : nuevaLiga()">Confirmar</button><button type="button" class="coord-boton secundario" :disabled="modal.ocupado" @click="cerrarModal">Cancelar</button></div>
        </ModalDialogo>

        <!-- Reautenticación -->
        <ModalDialogo :abierto="reauth.abierto" titulo="Confirme su contraseña" :bloqueado="reauth.ocupado" @cerrar="reauth.abierto = false">
            <form class="adm-form" @submit.prevent="confirmarReauth" autocomplete="off">
                <p>Esta operación es sensible. Escriba su contraseña actual para continuar (válida durante unos minutos).</p>
                <label>Su contraseña<input v-model="reauth.password" type="password" required autocomplete="current-password" data-reauth></label>
                <p v-if="reauth.error" class="error" role="alert">{{ reauth.error }}</p>
                <div class="adm-botones"><button type="submit" class="coord-boton" :disabled="reauth.ocupado">Continuar</button><button type="button" class="coord-boton secundario" :disabled="reauth.ocupado" @click="reauth.abierto = false">Cancelar</button></div>
            </form>
        </ModalDialogo>
    </section>
</template>

<style scoped>
.adm h1 { font-size: 1.25rem; color: #8a1c2b; margin: 0 0 4px; } .adm-nota { color: #555; font-size: 13px; margin: 0 0 12px; }
.adm-filtros { display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin-bottom: 10px; } .adm-filtros label { display: grid; gap: 3px; font-size: 12px; }
.adm-scroll { overflow-x: auto; }
.adm-tabla { width: 100%; table-layout: auto; min-width: 940px; }
.adm-tabla th, .adm-tabla td { vertical-align: middle; padding: 8px 10px; text-align: left; }
.adm-tabla td:nth-child(2) { overflow-wrap: anywhere; min-width: 190px; }
.adm-c-id { width: 44px; } .adm-c-zona { min-width: 84px; } .adm-c-acc { min-width: 276px; }
.adm-tabla tbody tr:nth-child(even) { background: #faf6f6; }
.adm-datos { font-size: 12px; color: #444; } .adm-datos[data-autorizacion="historica"], .adm-datos[data-autorizacion="confirmada"] { color: #1e5a26; }
.adm-acciones { display: grid; grid-template-columns: repeat(2, minmax(124px, 1fr)); gap: 4px 6px; align-items: start; }
.adm-acciones .coord-boton { width: 100%; white-space: normal; text-align: center; }
.adm-pie { display: flex; gap: 10px; align-items: center; margin: 10px 0; font-size: 13px; }
.adm-detalle { background: #fff; border: 1px solid #e3d9da; border-radius: 6px; padding: 12px; margin-top: 12px; } .adm-detalle h2 { font-size: 1rem; }
.adm-form { display: grid; gap: 8px; min-width: min(420px, 85vw); } .adm-form label { display: grid; gap: 3px; font-size: 12px; } .adm-botones { display: flex; gap: 8px; margin-top: 6px; }
.adm-aviso { padding: 8px 12px; border-radius: 4px; margin-bottom: 10px; font-size: 13px; } .adm-aviso.exito { background: #e8f5ea; color: #1e5a26; } .adm-aviso.error { background: #fdecee; color: #8a1c2b; }
.error { color: #b3261e; font-size: 12px; }
.adm-ok { background: #e8f5ea; color: #1e5a26; } .adm-aviso-i { background: #fff3d6; } .adm-error { background: #fdecee; color: #8a1c2b; }

/* F17.1 - Mejoras visuales exclusivas del Admin */
.adm :deep(dialog.cv-dialogo) {
    position: fixed;
    inset: 0;
    margin: auto;
    width: min(760px, 94vw);
    max-width: 94vw;
    max-height: 90vh;
    padding: 0;
    border: 1px solid #ddd0d2;
    border-radius: 14px;
    background: #fff;
    color: #27313b;
    box-shadow: 0 16px 50px #0003;
    overflow: auto;
}

.adm :deep(dialog.cv-dialogo::backdrop) {
    background: rgba(25, 20, 22, .48);
}

.adm :deep(.cv-dialogo-cuerpo) {
    padding: 24px;
}

.adm :deep(.cv-dialogo-cuerpo > h3) {
    color: #a51e32;
    font-size: 20px;
    font-weight: 600;
    margin: 0 0 18px;
    padding-bottom: 12px;
    border-bottom: 2px solid #a51e32;
}

.adm .adm-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 18px;
    min-width: 0;
}

.adm .adm-form label {
    display: grid;
    align-content: start;
    gap: 6px;
    font-size: 13px;
    font-weight: 500;
    color: #34404b;
}

.adm .adm-form input,
.adm .adm-form select,
.adm .adm-filtros input,
.adm .adm-filtros select {
    box-sizing: border-box;
    width: 100%;
    min-height: 38px;
    border: 1px solid #bfc5cc !important;
    border-radius: 6px;
    padding: 8px 10px;
    background: #fff;
    color: #26313c;
    font-size: 13px;
}

.adm .adm-form input:focus,
.adm .adm-form select:focus,
.adm .adm-filtros input:focus,
.adm .adm-filtros select:focus {
    border-color: #a51e32 !important;
    outline: 2px solid #a51e3233;
    outline-offset: 1px;
}

.adm .adm-ancho,
.adm .adm-form > p,
.adm .adm-form > .adm-botones {
    grid-column: 1 / -1;
}

.adm .adm-titulo-seccion {
    color: #a51e32;
    font-size: 14px;
    font-weight: 600;
    padding: 8px 0;
    margin: 0;
    border-bottom: 1px solid #e6d9db;
}

.adm .adm-ayuda {
    color: #64707b;
    font-size: 13px;
    margin: 0;
}

.adm .adm-botones {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding-top: 14px;
    margin-top: 8px;
    border-top: 1px solid #e6d9db;
}

.adm .adm-botones button {
    min-width: 100px;
    min-height: 36px;
    border-radius: 6px;
}

.adm .adm-seccion {
    padding: 14px;
    margin-bottom: 12px;
    border: 1px solid #e5dadd;
    border-radius: 8px;
    background: #fcfafb;
}

.adm .adm-seccion h4 {
    font-weight: 600;
    color: #a51e32;
    margin: 0 0 10px;
}

.adm .adm-seccion h5 { margin: 10px 0 4px; font-size: .9rem; }
.adm .adm-resumen {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.adm .adm-resumen small,
.adm .adm-resumen strong {
    display: block;
    overflow-wrap: anywhere;
}

.adm .adm-privilegios {
    list-style: disc;
    padding-left: 22px;
    font-size: 13px;
    line-height: 1.8;
}

.adm .adm-acciones {
    gap: 4px 6px;
    align-items: start;
}

@media (max-width: 600px) {
    .adm .adm-form,
    .adm .adm-resumen {
        grid-template-columns: 1fr;
    }

    .adm :deep(.cv-dialogo-cuerpo) {
        padding: 16px;
    }
}

</style>
