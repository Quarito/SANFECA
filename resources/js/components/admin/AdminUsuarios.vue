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

const filtros = reactive({ q: '', rol: '', estatus: '', pagina: 1, por_pagina: '25' });
const lista = ref({ datos: [], meta: { total: 0, ultima_pagina: 1 } });
const cargando = ref(false);
const aviso = ref({ tipo: '', texto: '' });
const detalle = ref(null);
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
watch(() => [filtros.q, filtros.rol, filtros.estatus, filtros.por_pagina], () => { clearTimeout(espera); espera = setTimeout(() => { filtros.pagina = 1; cargar(); }, 300); });
onMounted(cargar);

async function verDetalle(c) { const r = await api(props.urls.detalle.replace('{id}', c.id)); detalle.value = r.ok ? r.datos : null; if (!r.ok) aviso.value = { tipo: 'error', texto: 'No fue posible consultar el detalle.' }; }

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
            <label>Estatus <select v-model="filtros.estatus"><option value="">Todos</option><option>ACTIVO</option><option>INACTIVO</option><option>DATOS_AUTORIZADOS</option></select></label>
            <button v-if="puedeGestionar" type="button" class="coord-boton" data-accion="alta" @click="abrir('alta')">Nueva cuenta</button>
        </form>

        <div class="adm-scroll"><table class="coord-tabla" aria-busy="cargando">
            <thead><tr><th>#</th><th>Correo</th><th>Nombre</th><th>Perfil</th><th>Estatus</th><th>Zona</th><th>Acciones</th></tr></thead>
            <tbody>
                <tr v-for="c in lista.datos" :key="c.id">
                    <td>{{ c.id }}</td><td>{{ c.correo }}</td><td>{{ c.nombre }}</td><td>{{ c.rol }}</td>
                    <td><span class="coord-insignia" :class="c.habilitada ? 'adm-ok' : 'adm-error'">{{ c.estatus }}</span></td><td>{{ c.zona ?? '—' }}</td>
                    <td class="adm-acciones">
                        <button type="button" class="coord-boton secundario pequeno" @click="verDetalle(c)">Privilegios y diagnóstico</button>
                        <template v-if="puedeGestionar && c.gestionable">
                            <button type="button" class="coord-boton secundario pequeno" @click="abrir('editar', c)">Editar</button>
                            <button v-if="c.habilitada" type="button" class="coord-boton secundario pequeno" @click="abrir('restablecer', c)">Restablecer contraseña</button>
                            <button v-if="c.habilitada" type="button" class="coord-boton secundario pequeno" @click="abrir('desactivar', c)">Desactivar</button>
                            <button v-else type="button" class="coord-boton secundario pequeno" @click="abrir('activar', c)">Activar</button>
                            <button v-if="c.rol === 'coordinador' && c.habilitada" type="button" class="coord-boton secundario pequeno" @click="abrir('nueva-liga', c)">Nueva liga</button>
                        </template>
                    </td>
                </tr>
                <tr v-if="!lista.datos.length"><td colspan="7">Sin cuentas con esos criterios.</td></tr>
            </tbody></table></div>
        <div class="adm-pie"><span>{{ lista.meta.total }} cuenta(s)</span>
            <button type="button" class="coord-boton secundario pequeno" :disabled="filtros.pagina <= 1" @click="filtros.pagina--; cargar()">Anterior</button>
            <span>Página {{ filtros.pagina }} de {{ lista.meta.ultima_pagina }}</span>
            <button type="button" class="coord-boton secundario pequeno" :disabled="filtros.pagina >= lista.meta.ultima_pagina" @click="filtros.pagina++; cargar()">Siguiente</button></div>

        <section v-if="detalle" class="adm-detalle" aria-label="Detalle de la cuenta">
            <h2>Cuenta #{{ detalle.id }} · {{ detalle.rol }} · {{ detalle.estatus }} <button type="button" class="coord-boton secundario pequeno" @click="detalle = null">Cerrar</button></h2>
            <p><strong>Privilegios efectivos:</strong> {{ detalle.privilegios.join(', ') || '(ninguno)' }}</p>
            <p><strong>Diagnóstico de acceso:</strong></p>
            <ul><li v-for="c in detalle.diagnostico.causas" :key="c.codigo"><span class="coord-insignia" :class="c.gravedad === 'alta' ? 'adm-error' : 'adm-aviso'">{{ c.gravedad }}</span> {{ c.mensaje }}</li>
                <li v-if="!detalle.diagnostico.causas.length">Sin causas que impidan el acceso.</li></ul>
        </section>

        <!-- Alta -->
        <ModalDialogo :abierto="modal.tipo === 'alta'" titulo="Nueva cuenta administrativa" :bloqueado="modal.ocupado" @cerrar="cerrarModal">
            <form class="adm-form" @submit.prevent="enviarAlta" autocomplete="off">
                <label>Perfil<select v-model="alta.perfil"><option v-for="p in perfiles" :key="p.valor" :value="p.valor">{{ p.etiqueta }}</option></select></label>
                <label>Nombre(s)<input v-model.trim="alta.nombre" required maxlength="150"><small class="error">{{ modal.errores.nombre }}</small></label>
                <label>Apellido paterno<input v-model.trim="alta.paterno" required maxlength="60"><small class="error">{{ modal.errores.paterno }}</small></label>
                <label>Apellido materno<input v-model.trim="alta.materno" maxlength="60"></label>
                <label>CURP<input v-model.trim="alta.curp" required maxlength="18" style="text-transform: uppercase"><small class="error">{{ modal.errores.curp }}</small></label>
                <label>RFC<input v-model.trim="alta.rfc" required maxlength="13" style="text-transform: uppercase"><small class="error">{{ modal.errores.rfc }}</small></label>
                <label>Correo electrónico<input v-model.trim="alta.correo" type="email" required maxlength="150" autocomplete="off"><small class="error">{{ modal.errores.correo }}</small></label>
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
.adm-scroll { overflow-x: auto; } .adm-acciones { display: flex; gap: 4px; flex-wrap: wrap; }
.adm-pie { display: flex; gap: 10px; align-items: center; margin: 10px 0; font-size: 13px; }
.adm-detalle { background: #fff; border: 1px solid #e3d9da; border-radius: 6px; padding: 12px; margin-top: 12px; } .adm-detalle h2 { font-size: 1rem; }
.adm-form { display: grid; gap: 8px; min-width: min(420px, 85vw); } .adm-form label { display: grid; gap: 3px; font-size: 12px; } .adm-botones { display: flex; gap: 8px; margin-top: 6px; }
.adm-aviso { padding: 8px 12px; border-radius: 4px; margin-bottom: 10px; font-size: 13px; } .adm-aviso.exito { background: #e8f5ea; color: #1e5a26; } .adm-aviso.error { background: #fdecee; color: #8a1c2b; }
.error { color: #b3261e; font-size: 12px; }
.adm-ok { background: #e8f5ea; color: #1e5a26; } .adm-aviso-i { background: #fff3d6; } .adm-error { background: #fdecee; color: #8a1c2b; }
</style>
