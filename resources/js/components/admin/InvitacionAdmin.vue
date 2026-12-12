<script setup>
import { ref, computed } from 'vue';
const props = defineProps({ opciones: Array, csrf: String });
const [id, token] = location.hash.slice(1).split('.');
if (location.hash) history.replaceState(null, '', location.pathname);
const seleccionado = ref(props.opciones?.[0]?.id);
const opcion = computed(() => props.opciones?.find(o => o.id === seleccionado.value));
const ocupado = ref(false);
const mensaje = ref('');
const terminado = ref(false);
const estados = {
    autorizada: 'Invitación autorizada', pendiente: 'Pendiente de completar',
    vencida: 'Liga vencida', cancelada: 'Invitación cancelada', confirmando: 'Confirmación pendiente',
    completada: 'Operación completada',
};
async function enviar(event) {
    if (ocupado.value) return;
    const form = event.target;
    const datos = Object.fromEntries(new FormData(form));
    if (opcion.value) {
        datos.id = seleccionado.value;
        datos.accion = event.submitter.value;
        if (datos.accion === 'revocar_operador' && !window.confirm('¿Renunciar a todas tus facultades de invitación? Esta operación no se puede deshacer desde el panel.')) return;
    } else {
        Object.assign(datos, { id, token });
    }
    ocupado.value = true;
    mensaje.value = '';
    try {
        const respuesta = await fetch(location.pathname, {
            method: 'POST', credentials: 'same-origin', redirect: 'error',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': props.csrf },
            body: JSON.stringify(datos),
        });
        const resultado = await respuesta.json();
        if (!respuesta.ok) {
            mensaje.value = respuesta.status === 429 ? 'Espera un minuto para volver a intentar.' :
                respuesta.status === 422 ? resultado.message : 'Sesión o autorización no disponible.';
        } else if (datos.accion === 'revocar_operador') {
            location.replace('/coordinacion');
        } else if (opcion.value) {
            mensaje.value = datos.accion === 'cancelar' ? 'Invitación cancelada.' : 'Invitación enviada.';
            opcion.value.estado = datos.accion === 'cancelar' ? 'cancelada' : 'pendiente';
            form.elements.confirmar.checked = false;
        } else {
            terminado.value = true;
            mensaje.value = 'Operación completada. Tu identificador de acceso es ' + resultado.identificador;
        }
    } catch {
        mensaje.value = 'No se pudo confirmar el resultado. Consulta el estado antes de reintentar.';
    } finally {
        form.elements.password.value = '';
        if (form.elements.password_confirmation) form.elements.password_confirmation.value = '';
        ocupado.value = false;
    }
}
</script>

<template>
    <section class="invitaciones">
        <h1 v-if="!opciones">Invitación administrativa</h1>
        <p role="status">{{ mensaje }}</p>
        <a v-if="terminado" href="/login">Iniciar sesión</a>
        <p v-else-if="!opciones && !token">Abre el enlace recibido en tu correo institucional.</p>
        <form v-else @submit.prevent="enviar">
            <fieldset :disabled="ocupado">
                <template v-if="opcion">
                    <label>Operación autorizada
                        <select v-model="seleccionado" @change="mensaje = ''">
                            <option v-for="o in opciones" :key="o.id" :value="o.id">
                                {{ o.operacion === 'alta' ? 'Alta' : 'Recuperación' }} · {{ o.referencia }}
                            </option>
                        </select>
                    </label>
                    <p>{{ estados[opcion.estado] }} · Autorización hasta {{ opcion.hasta }}</p>
                </template>
                <template v-if="opcion?.estado !== 'completada'">
                    <label>Correo institucional del destinatario<input type="email" name="email" required maxlength="150"></label>
                    <template v-if="!opcion">
                        <label>CURP<input name="curp" required maxlength="18"></label>
                        <label>RFC<input name="rfc" required maxlength="13"></label>
                        <p>Si aún no tienes registro en ANFECA, completa tu nombre y apellidos.</p>
                        <label>Nombre<input name="nombre" maxlength="100"></label>
                        <label>Apellido paterno<input name="apellido" maxlength="60"></label>
                        <label>Apellido materno<input name="apellido_materno" maxlength="60"></label>
                    </template>
                    <label>{{ opcion ? 'Tu contraseña de operador' : 'Nueva contraseña (mínimo 12 caracteres)' }}
                        <input type="password" name="password" required :autocomplete="opcion ? 'current-password' : 'new-password'">
                    </label>
                    <template v-if="opcion">
                        <label><input type="checkbox" name="confirmar" required> Confirmo la operación seleccionada</label>
                        <button class="coord-boton" value="enviar">{{ opcion.estado === 'autorizada' ? 'Enviar invitación' : 'Reenviar invitación' }}</button>
                        <button v-if="['vencida', 'pendiente'].includes(opcion.estado)" value="cancelar" formnovalidate>Cancelar invitación</button>
                        <button value="revocar_operador" formnovalidate>Renunciar a la delegación</button>
                    </template>
                    <template v-else>
                        <label>Confirmar contraseña<input type="password" autocomplete="new-password" name="password_confirmation" required></label>
                        <button>Confirmar correo y completar</button>
                    </template>
                </template>
            </fieldset>
        </form>
    </section>
</template>

<style scoped>
.invitaciones { margin: 1rem auto; padding: 1.25rem; background: white; max-width: 34rem; color: #17375c; border-radius: .6rem; }
fieldset { min-width: 0; border: 0; padding: 0; }
label { display: block; margin: .75rem 0; }
input:not([type=checkbox]), select { box-sizing: border-box; display: block; width: 100%; padding: .6rem; border-radius: 4px; border: 1px solid #77879b; }
button { color: white; background: #153c68; border: none; padding: .75rem; border-radius: .3rem; cursor: pointer; margin: .3rem .4rem .3rem 0; }
button[value=cancelar] { background: #803923; }
</style>
