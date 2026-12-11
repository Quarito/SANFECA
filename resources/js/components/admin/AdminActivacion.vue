<script setup>
/*
 * C01 · Activación inicial del perfil técnico. Presentación en Vue; autorización, validaciones y cierre en Laravel (InicializacionAdmin).
 * modo=solicitud: pide el correo institucional. modo=completar: lee el token del FRAGMENTO, lo valida con un POST y pide los datos de la persona.
 * Las contraseñas no se muestran por omisión ni se guardan en el navegador.
 */
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    // ANFECA 1.1.1: «recuperacion» = recuperar el acceso de una cuenta administrativa EXISTENTE (solo contraseña propia; CURP/RFC solo si la autorización firmada los exige).
    flujo: { type: String, default: 'activacion' },
    modo: { type: String, default: 'solicitud' },
    abierta: { type: Boolean, default: true },
    motivo: { type: String, default: '' },
    vence: { type: String, default: '' },
    urlSolicitar: { type: String, default: '' },
    urlSolicitarJson: { type: String, default: '' },
    urlValidar: { type: String, default: '' },
    urlGuardar: { type: String, default: '' },
    urlLogin: { type: String, default: '' },
    csrf: { type: String, default: '' },
});

const fase = ref(props.modo === 'completar' ? 'verificando' : 'formulario');
const token = ref(''); const email = ref('');
const esRecuperacion = computed(() => props.flujo === 'recuperacion'); const requierePersona = ref(false);
const nombre = ref(''); const apellido = ref(''); const materno = ref(''); const curp = ref(''); const rfc = ref('');
const password = ref(''); const confirmacion = ref(''); const mostrar = ref(false);
const textoNoDisponible = computed(() => ({
    recuperacion_no_habilitada: 'La recuperación de acceso administrativo no está habilitada en esta instalación. Consulta a la institución.',
    inicializacion_cerrada: 'La activación inicial ya se realizó y está cerrada.',
    ventana_vencida: 'La ventana de activación inicial concluyó. Si necesita acceso técnico, solicite una nueva autorización institucional.',
  }[props.motivo] || 'La activación inicial no está disponible en este momento. Si necesita acceso técnico, consulte a la institución.'));
const coinciden = computed(() => password.value === confirmacion.value);

// Renovación de enlaces: dos vigencias independientes (autorización institucional 24 h; enlace 30 min). El contador usa la hora del SERVIDOR (desfase calculado al validar);
// nada sensible (contraseñas, token, CURP, RFC) se guarda en localStorage/sessionStorage.
const AVISO_SEGUNDOS = 300;
const expira = ref(0); let desfase = 0; let reloj = null;
const restante = ref(null); const aviso = ref(false); const solicitado = ref(false); const solicitando = ref(false); const falloSolicitud = ref(false);
const contador = computed(() => restante.value === null ? '' : `${String(Math.floor(restante.value / 60)).padStart(2, '0')}:${String(restante.value % 60).padStart(2, '0')}`);
const mensajeEstado = computed(() => ({
    vencido: 'Tu enlace de activación ha vencido. Puedes solicitar uno nuevo para continuar con tu registro administrativo.',
    sustituido: 'Este enlace fue sustituido por uno más reciente. Usa el último enlace recibido o solicita uno nuevo.',
    invalido: 'El enlace no es válido. Puedes solicitar uno nuevo.',
    autorizacion_vencida: 'La autorización institucional de activación concluyó. Solicita a la institución una nueva autorización para continuar.',
    cerrada: 'La activación inicial ya se realizó y está cerrada. Inicia sesión con tu cuenta.',
    consumida: 'Esta autorización ya fue utilizada. Inicia sesión con tu cuenta administrativa.',
    almacen: 'El almacenamiento privado no está disponible en este momento; no se realizó ningún cambio. Intenta más tarde o consulta a la institución.',
    configuracion_incompleta: 'La activación no está disponible por una configuración incompleta de la instalación. Consulta a la institución.',
  }[fase.value] || ''));
const idEstado = computed(() => (['vencido', 'sustituido'].includes(fase.value) ? `enlace-${fase.value}` : 'enlace-invalido'));   // «enlace-invalido» conserva el contrato de las pruebas de navegador previas
const puedeRenovar = computed(() => ['vencido', 'sustituido', 'invalido'].includes(fase.value));
function limpiarSensibles() { password.value = ''; confirmacion.value = ''; curp.value = ''; rfc.value = ''; }
function tic() {
    restante.value = Math.max(0, expira.value - Math.floor(Date.now() / 1000 + desfase));
    aviso.value = restante.value > 0 && restante.value <= AVISO_SEGUNDOS;
    if (restante.value <= 0 && fase.value === 'formulario') { limpiarSensibles(); fase.value = 'vencido'; clearInterval(reloj); }
}
async function solicitarNuevo() {
    if (solicitando.value || !email.value) return;
    solicitando.value = true; falloSolicitud.value = false;
    try {
        const r = await fetch(props.urlSolicitarJson || props.urlSolicitar, { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': props.csrf }, body: JSON.stringify({ email: email.value }) });
        if (r.ok) solicitado.value = true; else falloSolicitud.value = true;
    } catch { falloSolicitud.value = true; } finally { solicitando.value = false; }
}
onBeforeUnmount(() => clearInterval(reloj));

onMounted(async () => {
    if (props.modo !== 'completar') return;
    const d = new URLSearchParams(window.location.hash.slice(1));
    token.value = d.get('t') || ''; email.value = d.get('e') || '';
    if (window.location.hash) history.replaceState(null, '', window.location.pathname);
    if (!token.value || !email.value) { fase.value = 'invalido'; return; }
    try {
        const r = await fetch(props.urlValidar, { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': props.csrf },
            body: JSON.stringify({ token: token.value, email: email.value }) });
        const j = r.ok ? await r.json() : null;
        if (j && j.valido) {
            requierePersona.value = !!j.requiere_persona; desfase = j.ahora - Math.floor(Date.now() / 1000); expira.value = j.expira; fase.value = 'formulario'; tic(); reloj = setInterval(tic, 1000);
        } else { fase.value = j ? j.estado : 'invalido'; }
    } catch { fase.value = 'invalido'; }
});
</script>

<template>
  <section v-if="modo === 'solicitud'" class="recuperacion-formulario">
    <p v-if="!abierta" id="activacion-no-disponible" class="mensaje-recuperacion">{{ textoNoDisponible }}</p>
    <form v-else method="POST" :action="urlSolicitar" class="formulario-recuperacion" id="formulario-solicitud-activacion">
      <input type="hidden" name="_token" :value="csrf">
      <h2>{{ esRecuperacion ? 'Recuperación de acceso administrativo' : 'Activación inicial del perfil técnico' }}</h2>
      <p class="nota-recuperacion">Indique el <strong>correo institucional previamente autorizado</strong>. Si corresponde, recibirá un enlace de un solo uso (vigencia de 30 minutos; uno nuevo invalida el anterior); el correo por sí solo no concede ningún acceso.</p>
      <p v-if="vence" id="activacion-vence" class="nota-recuperacion">La ventana de activación vence el <strong>{{ vence }}</strong>.</p>
      <div class="campo-recuperacion"><label for="email">Correo institucional</label>
        <input id="email" v-model="email" name="email" type="email" autocomplete="email" required></div>
      <div class="botones-recuperacion"><a :href="urlLogin" class="boton-rojo">Anterior</a><button type="submit" class="boton-rojo">Enviar enlace</button></div>
    </form>
  </section>

  <template v-else>
    <div v-show="fase === 'verificando'" id="enlace-verificando" class="mensaje-recuperacion">Verificando el enlace…</div>
    <div v-if="mensajeEstado" :id="idEstado" class="errores-recuperacion" role="alert" data-estado-enlace :data-estado="fase">
      <p>{{ mensajeEstado }}</p>
      <template v-if="puedeRenovar && !solicitado">
        <button type="button" id="solicitar-nuevo-enlace" class="boton-rojo" :disabled="solicitando || !email" @click="solicitarNuevo">Solicitar nuevo enlace</button>
        <p v-if="falloSolicitud" class="error-password" role="alert">No fue posible enviar la solicitud. Inténtalo de nuevo en unos minutos.</p>
      </template>
      <p v-if="solicitado" id="nuevo-enlace-solicitado" class="mensaje-recuperacion">Si el correo corresponde a una persona autorizada, recibirás un nuevo enlace. Revisa tu bandeja de entrada (vigencia de 30 minutos).</p>
      <p><a :href="urlLogin" id="volver-login">Volver al inicio de sesión</a></p>
    </div>
    <div v-if="fase === 'formulario' && aviso" id="aviso-vencimiento" class="mensaje-recuperacion" role="status">Tu enlace vencerá en {{ contador }} minutos. Termina tu registro o solicita uno nuevo después.</div>
    <p v-if="fase === 'formulario'" id="contador-enlace" class="nota-recuperacion" aria-live="off">Tiempo restante del enlace: <strong>{{ contador }}</strong></p>
    <form v-if="fase === 'formulario'" method="POST" :action="urlGuardar" class="formulario-recuperacion" id="formulario-activacion">
      <input type="hidden" name="_token" :value="csrf"><input type="hidden" name="token" :value="token"><input type="hidden" name="email" :value="email">
      <section class="recuperacion-formulario nueva-password">
        <h2>{{ esRecuperacion ? 'Establece tu contraseña' : 'Datos de la persona responsable' }}</h2>
        <div v-if="!esRecuperacion" class="campo-recuperacion"><label for="nombre">Nombre(s)</label><input id="nombre" v-model="nombre" name="nombre" maxlength="100" required></div>
        <div v-if="!esRecuperacion" class="campo-recuperacion"><label for="apellido">Apellido paterno</label><input id="apellido" v-model="apellido" name="apellido" maxlength="100" required></div>
        <div v-if="!esRecuperacion" class="campo-recuperacion"><label for="apellido_materno">Apellido materno</label><input id="apellido_materno" v-model="materno" name="apellido_materno" maxlength="100"></div>
        <div v-if="!esRecuperacion || requierePersona" class="campo-recuperacion"><label for="curp">CURP</label><input id="curp" v-model="curp" name="curp" maxlength="18" minlength="18" autocomplete="off" required @input="curp = curp.toUpperCase().replace(/\s/g, '')"></div>
        <div v-if="!esRecuperacion || requierePersona" class="campo-recuperacion"><label for="rfc">RFC</label><input id="rfc" v-model="rfc" name="rfc" maxlength="13" minlength="12" autocomplete="off" required @input="rfc = rfc.toUpperCase().replace(/\s/g, '')"></div>
        <div class="campo-recuperacion"><label for="password">Contraseña (mínimo 12 caracteres)</label>
          <input id="password" v-model="password" name="password" :type="mostrar ? 'text' : 'password'" autocomplete="new-password" minlength="12" required></div>
        <div class="campo-recuperacion"><label for="password_confirmation">Confirmar contraseña</label>
          <input id="password_confirmation" v-model="confirmacion" name="password_confirmation" :type="mostrar ? 'text' : 'password'" autocomplete="new-password" minlength="12" required></div>
        <label class="mostrar-password"><input v-model="mostrar" type="checkbox"> Mostrar contraseñas</label>
        <p v-if="confirmacion && !coinciden" class="error-password" role="alert">Las contraseñas no coinciden.</p>
      </section>
      <div class="botones-recuperacion"><a :href="urlLogin" class="boton-rojo">Cancelar</a><button type="submit" class="boton-rojo" :disabled="!coinciden">{{ esRecuperacion ? 'Guardar contraseña' : 'Activar perfil técnico' }}</button></div>
    </form>
  </template>
</template>
