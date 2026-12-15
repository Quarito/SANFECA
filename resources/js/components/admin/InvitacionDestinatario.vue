<script setup>
/* Plan D · pantalla pública del destinatario: confirma su correo, sus datos y establece su propia contraseña. El secreto viaja en el fragmento de la URL y se retira del historial. */
import { onMounted, reactive, ref } from 'vue';
const props = defineProps({ csrf: String });
const [id, token] = (location.hash || '').slice(1).split('.');
if (location.hash) history.replaceState(null, '', location.pathname);
const estado = ref('cargando');   // cargando | valida | invalida | terminada
const operacion = ref('');
const ocupado = ref(false);
const mensaje = ref('');
const identificador = ref('');
const f = reactive({ email: '', curp: '', rfc: '', nombre: '', apellido: '', apellido_materno: '', password: '', password_confirmation: '' });
const cabeceras = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': props.csrf };
onMounted(async () => {
    if (!id || !token) { estado.value = 'invalida'; return; }
    try {
        const r = await fetch('/invitacion-administrativa/estado', { method: 'POST', credentials: 'same-origin', headers: cabeceras, body: JSON.stringify({ id, token }) });
        const d = await r.json();
        estado.value = d.valida ? 'valida' : 'invalida';
        operacion.value = d.operacion || '';
    } catch { estado.value = 'invalida'; }
});
async function enviar() {
    if (ocupado.value) return;
    ocupado.value = true; mensaje.value = '';
    try {
        const r = await fetch('/invitacion-administrativa', { method: 'POST', credentials: 'same-origin', redirect: 'error', headers: cabeceras, body: JSON.stringify({ id, token, ...f }) });
        const d = await r.json();
        if (r.ok) { identificador.value = d.identificador; estado.value = 'terminada'; }
        else mensaje.value = r.status === 429 ? 'Espera un minuto para volver a intentar.' : (d.message || 'No se pudo completar.');
    } catch { mensaje.value = 'No se pudo confirmar el resultado. Revisa si ya puedes iniciar sesión antes de reintentar.'; }
    finally { f.password = ''; f.password_confirmation = ''; ocupado.value = false; }
}
</script>

<template>
    <section class="invitaciones">
        <p v-if="estado === 'cargando'" role="status">Verificando el enlace…</p>
        <p v-else-if="estado === 'invalida'" role="alert" data-estado="invalida">El enlace no es válido, ya fue utilizado o venció. Solicita una invitación nueva a la Coordinación Nacional.</p>
        <div v-else-if="estado === 'terminada'" data-estado="terminada" role="status">
            <p>Operación completada. Tu identificador de acceso es <strong>{{ identificador }}</strong>. Inicia sesión con tu nueva contraseña.</p>
            <a class="coord-boton" href="/login">Iniciar sesión</a>
        </div>
        <form v-else @submit.prevent="enviar" data-estado="valida">
            <p>{{ operacion === 'recuperar' ? 'Recuperación controlada de tu cuenta administrativa.' : 'Alta de tu cuenta de Administración técnica.' }} Confirma tu correo y tus datos institucionales.</p>
            <p role="alert" v-if="mensaje" class="error">{{ mensaje }}</p>
            <fieldset :disabled="ocupado">
                <label>Correo institucional (el que recibió este enlace)<input v-model="f.email" type="email" name="email" required maxlength="150" autocomplete="email"></label>
                <label>CURP<input v-model="f.curp" name="curp" required maxlength="18" autocomplete="off"></label>
                <label>RFC<input v-model="f.rfc" name="rfc" required maxlength="13" autocomplete="off"></label>
                <template v-if="operacion === 'alta'">
                    <p>Si aún no tienes registro en ANFECA, captura tu nombre y apellidos.</p>
                    <label>Nombre(s)<input v-model="f.nombre" name="nombre" maxlength="100"></label>
                    <label>Apellido paterno<input v-model="f.apellido" name="apellido" maxlength="60"></label>
                    <label>Apellido materno<input v-model="f.apellido_materno" name="apellido_materno" maxlength="60"></label>
                </template>
                <label>Nueva contraseña (mínimo 12 caracteres)<input v-model="f.password" type="password" name="password" required autocomplete="new-password"></label>
                <label>Confirmar contraseña<input v-model="f.password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></label>
                <button class="coord-boton" type="submit">Confirmar y completar</button>
            </fieldset>
        </form>
    </section>
</template>

<style scoped>
.invitaciones { margin: 1rem auto; padding: 1.25rem; background: white; max-width: 34rem; color: #17375c; border-radius: .6rem; }
fieldset { min-width: 0; border: 0; padding: 0; }
label { display: block; margin: .75rem 0; }
input { box-sizing: border-box; display: block; width: 100%; padding: .6rem; border-radius: 4px; border: 1px solid #77879b; }
button { color: white; background: #153c68; border: none; padding: .75rem; border-radius: .3rem; cursor: pointer; }
.error { color: #8a1f11; }
</style>
