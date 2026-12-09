<script setup>
/*
 * C01 · Activación inicial del perfil técnico. Presentación en Vue; autorización, validaciones y cierre en Laravel (InicializacionAdmin).
 * modo=solicitud: pide el correo institucional. modo=completar: lee el token del FRAGMENTO, lo valida con un POST y pide los datos de la persona.
 * Las contraseñas no se muestran por omisión ni se guardan en el navegador.
 */
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    modo: { type: String, default: 'solicitud' },
    abierta: { type: Boolean, default: true },
    motivo: { type: String, default: '' },
    vence: { type: String, default: '' },
    urlSolicitar: { type: String, default: '' },
    urlValidar: { type: String, default: '' },
    urlGuardar: { type: String, default: '' },
    urlLogin: { type: String, default: '' },
    csrf: { type: String, default: '' },
});

const fase = ref(props.modo === 'completar' ? 'verificando' : 'formulario');
const token = ref(''); const email = ref('');
const nombre = ref(''); const apellido = ref(''); const materno = ref(''); const curp = ref(''); const rfc = ref('');
const password = ref(''); const confirmacion = ref(''); const mostrar = ref(false);
const textoNoDisponible = computed(() => ({
    inicializacion_cerrada: 'La activación inicial ya se realizó y está cerrada.',
    ventana_vencida: 'La ventana de activación inicial concluyó. Si necesita acceso técnico, solicite una nueva autorización institucional.',
  }[props.motivo] || 'La activación inicial no está disponible en este momento. Si necesita acceso técnico, consulte a la institución.'));
const coinciden = computed(() => password.value === confirmacion.value);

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
        fase.value = (r.ok ? (await r.json()).valido : false) ? 'formulario' : 'invalido';
    } catch { fase.value = 'invalido'; }
});
</script>

<template>
  <section v-if="modo === 'solicitud'" class="recuperacion-formulario">
    <p v-if="!abierta" id="activacion-no-disponible" class="mensaje-recuperacion">{{ textoNoDisponible }}</p>
    <form v-else method="POST" :action="urlSolicitar" class="formulario-recuperacion" id="formulario-solicitud-activacion">
      <input type="hidden" name="_token" :value="csrf">
      <h2>Activación inicial del perfil técnico</h2>
      <p class="nota-recuperacion">Indique el <strong>correo institucional previamente autorizado</strong>. Si corresponde, recibirá un enlace de un solo uso (vigencia de 30 minutos; uno nuevo invalida el anterior); el correo por sí solo no concede ningún acceso.</p>
      <p v-if="vence" id="activacion-vence" class="nota-recuperacion">La ventana de activación vence el <strong>{{ vence }}</strong>.</p>
      <div class="campo-recuperacion"><label for="email">Correo institucional</label>
        <input id="email" v-model="email" name="email" type="email" autocomplete="email" required></div>
      <div class="botones-recuperacion"><a :href="urlLogin" class="boton-rojo">Anterior</a><button type="submit" class="boton-rojo">Enviar enlace</button></div>
    </form>
  </section>

  <template v-else>
    <div v-show="fase === 'verificando'" id="enlace-verificando" class="mensaje-recuperacion">Verificando el enlace…</div>
    <div v-if="fase === 'invalido'" id="enlace-invalido" class="errores-recuperacion">
      <p>El enlace es inválido, ya fue utilizado o ha expirado.</p><p><a :href="urlSolicitar">Solicite uno nuevo</a>.</p>
    </div>
    <form v-if="fase === 'formulario'" method="POST" :action="urlGuardar" class="formulario-recuperacion" id="formulario-activacion">
      <input type="hidden" name="_token" :value="csrf"><input type="hidden" name="token" :value="token"><input type="hidden" name="email" :value="email">
      <section class="recuperacion-formulario nueva-password">
        <h2>Datos de la persona responsable</h2>
        <div class="campo-recuperacion"><label for="nombre">Nombre(s)</label><input id="nombre" v-model="nombre" name="nombre" maxlength="100" required></div>
        <div class="campo-recuperacion"><label for="apellido">Apellido paterno</label><input id="apellido" v-model="apellido" name="apellido" maxlength="100" required></div>
        <div class="campo-recuperacion"><label for="apellido_materno">Apellido materno</label><input id="apellido_materno" v-model="materno" name="apellido_materno" maxlength="100"></div>
        <div class="campo-recuperacion"><label for="curp">CURP</label><input id="curp" v-model="curp" name="curp" maxlength="18" minlength="18" autocomplete="off" required @input="curp = curp.toUpperCase().replace(/\s/g, '')"></div>
        <div class="campo-recuperacion"><label for="rfc">RFC</label><input id="rfc" v-model="rfc" name="rfc" maxlength="13" minlength="12" autocomplete="off" required @input="rfc = rfc.toUpperCase().replace(/\s/g, '')"></div>
        <div class="campo-recuperacion"><label for="password">Contraseña (mínimo 12 caracteres)</label>
          <input id="password" v-model="password" name="password" :type="mostrar ? 'text' : 'password'" autocomplete="new-password" minlength="12" required></div>
        <div class="campo-recuperacion"><label for="password_confirmation">Confirmar contraseña</label>
          <input id="password_confirmation" v-model="confirmacion" name="password_confirmation" :type="mostrar ? 'text' : 'password'" autocomplete="new-password" minlength="12" required></div>
        <label class="mostrar-password"><input v-model="mostrar" type="checkbox"> Mostrar contraseñas</label>
        <p v-if="confirmacion && !coinciden" class="error-password" role="alert">Las contraseñas no coinciden.</p>
      </section>
      <div class="botones-recuperacion"><a :href="urlLogin" class="boton-rojo">Cancelar</a><button type="submit" class="boton-rojo" :disabled="!coinciden">Activar perfil técnico</button></div>
    </form>
  </template>
</template>
