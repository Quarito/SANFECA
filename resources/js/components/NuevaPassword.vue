
<script setup>
/*
 * Establecer contraseña (recuperación y activación de coordinación). El token llega en el FRAGMENTO de la URL (#t=…&e=…):
 * nunca viaja al servidor en el GET (no queda en registros). Se retira de la barra de direcciones, se valida con un POST y
 * solo entonces se muestra el formulario. Misma pantalla para ambos casos; Laravel conserva la validación definitiva.
 */
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    urlValidar: { type: String, default: '' },
    urlActualizar: { type: String, default: '' },
    urlSolicitar: { type: String, default: '' },
    urlLogin: { type: String, default: '' },
    csrf: { type: String, default: '' },
});

const fase = ref(props.urlValidar ? 'verificando' : 'formulario');   // verificando | invalido | formulario
const token = ref('');
const email = ref('');

onMounted(async () => {
    if (!props.urlValidar) return;
    const datos = new URLSearchParams(window.location.hash.slice(1));
    token.value = datos.get('t') || ''; email.value = datos.get('e') || '';
    if (window.location.hash) history.replaceState(null, '', window.location.pathname);
    if (!token.value || !email.value) { fase.value = 'invalido'; return; }
    try {
        const r = await fetch(props.urlValidar, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': props.csrf },
            body: JSON.stringify({ token: token.value, email: email.value }),
        });
        const d = r.ok ? await r.json() : { valido: false };
        fase.value = d.valido ? 'formulario' : 'invalido';
    } catch { fase.value = 'invalido'; }
});

const password = ref('');
const confirmacion = ref('');
const mostrar = ref(false);

const coinciden = computed(() =>
    password.value === confirmacion.value
);

const mostrarError = computed(() =>
    confirmacion.value.length > 0 && !coinciden.value
);
</script>

<template>
  <div v-if="urlValidar" id="enlace-verificando" class="mensaje-recuperacion" v-show="fase === 'verificando'">Verificando el enlace…</div>
  <div v-if="urlValidar && fase === 'invalido'" id="enlace-invalido" class="errores-recuperacion">
      <p>El enlace es inválido, ya fue utilizado o ha expirado.</p>
      <p><a :href="urlSolicitar">Solicite uno nuevo</a>.</p>
  </div>
  <form v-if="urlActualizar && fase === 'formulario'" method="POST" :action="urlActualizar" class="formulario-recuperacion" id="formulario-nueva-password">
    <input type="hidden" name="_token" :value="csrf">
    <input type="hidden" name="token" id="campo-token" :value="token">
    <input type="hidden" name="email" id="campo-email" :value="email">
    <section class="recuperacion-formulario nueva-password">
        <h2>Generación de Nueva Contraseña</h2>

        <p class="instrucciones-password">
            Ingresa una nueva contraseña de al menos
            12 caracteres y confírmala para continuar.
        </p>

        <div class="campo-recuperacion">
            <label for="password">Nueva Contraseña</label>

            <input
                id="password"
                v-model="password"
                name="password"
                :type="mostrar ? 'text' : 'password'"
                autocomplete="new-password"
                minlength="12"
                required
            >
        </div>

        <div class="campo-recuperacion">
            <label for="password_confirmation">
                Confirmar Nueva Contraseña
            </label>

            <input
                id="password_confirmation"
                v-model="confirmacion"
                name="password_confirmation"
                :type="mostrar ? 'text' : 'password'"
                autocomplete="new-password"
                minlength="12"
                required
            >
        </div>

        <label class="mostrar-password">
            <input
                v-model="mostrar"
                type="checkbox"
            >
            Mostrar contraseñas
        </label>

        <p
            v-if="mostrarError"
            class="error-password"
            role="alert"
        >
            Las contraseñas no coinciden.
        </p>

        <p
            v-if="confirmacion && coinciden && password.length >= 12"
            class="exito-password"
        >
            Las contraseñas coinciden.
        </p>
    </section>
    <div class="botones-recuperacion">
        <a :href="urlLogin" class="boton-rojo">Anterior</a>
        <button type="submit" class="boton-rojo">Guardar Contraseña</button>
    </div>
  </form>
</template>
