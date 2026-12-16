<script setup>
/* Plan D · Coordinación Nacional → Altas administrativas. Presentación en Vue; autorización (facultad de emisión), reautenticación, vigencias y auditoría en Laravel. */
import { computed, onMounted, reactive, ref } from 'vue';
import { tokenCsrf } from '../../composables/useEnvioAdministrativo.js';
const props = defineProps({ urls: { type: Object, required: true } });
const lista = ref([]); const candidatos = ref([]);
const aviso = ref({ tipo: '', texto: '' }); const ocupado = ref(false);
const f = reactive({ operacion: 'alta', email: '', alias: '', usuario: '', horas: 72, facultades: 'tecnico_usuarios', password: '', confirmar: false });
const accion = reactive({ password: '', horas: 72 });
const estados = { pendiente: 'Pendiente (enlace enviado)', sin_enlace: 'Creada, sin enlace (reenviar)', vencida: 'Vencida (renovar)', invalidada: 'Invalidada: su emisor perdió la facultad (renovar o reenviar genera un enlace nuevo)', confirmando: 'Confirmando…', completada: 'Completada', revocada: 'Revocada', integridad: 'Error de integridad' };
const hayElegido = computed(() => f.operacion === 'alta' || !!f.usuario);
const cab = () => ({ 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': tokenCsrf() });
async function cargar() {
    try {
        const r = await fetch(props.urls.datos, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (r.ok) { const d = await r.json(); lista.value = d.invitaciones; candidatos.value = d.candidatos; }
        else aviso.value = { tipo: 'error', texto: 'No fue posible consultar las invitaciones.' };
    } catch { aviso.value = { tipo: 'error', texto: 'No fue posible consultar las invitaciones.' }; }
}
async function enviar(cuerpo, ok) {
    if (ocupado.value) return;
    ocupado.value = true; aviso.value = { tipo: '', texto: '' };
    try {
        const r = await fetch(props.urls.accion, { method: 'POST', credentials: 'same-origin', redirect: 'error', headers: cab(), body: JSON.stringify({ ...cuerpo, confirmar: true }) });
        const d = await r.json();
        if (r.ok) {
            aviso.value = { tipo: 'ok', texto: d.enviado === false ? 'La invitación se creó, pero el correo no pudo enviarse. Usa «Reenviar».' : ok };
            if (cuerpo.accion === 'renunciar') { location.replace('/coordinacion'); return; }
        } else aviso.value = { tipo: 'error', texto: r.status === 429 ? 'Espera un minuto para volver a intentar.' : (d.message || 'Operación rechazada.') };
        await cargar();
    } catch { aviso.value = { tipo: 'error', texto: 'No se pudo confirmar el resultado. Consulta la lista antes de reintentar.' }; }
    finally { ocupado.value = false; f.password = ''; accion.password = ''; f.confirmar = false; }
}
const crear = () => enviar({ accion: 'crear', operacion: f.operacion, email: f.email, alias: f.alias || undefined, usuario: f.operacion === 'recuperar' ? Number(f.usuario) : undefined, horas: Number(f.horas), facultades: f.facultades, password: f.password }, 'Invitación creada y enviada.');
const sobre = (i, a, ok, extra = {}) => enviar({ accion: a, id: i.id, password: accion.password, ...extra }, ok);
const renunciar = () => { if (window.confirm('¿Renunciar a tu facultad de emisión? Solo un administrador técnico podrá volver a otorgártela.')) enviar({ accion: 'renunciar', password: accion.password }, 'Renuncia registrada.'); };
onMounted(cargar);
</script>

<template>
    <section class="adm" aria-labelledby="al-t">
        <h1 id="al-t">Altas administrativas</h1>
        <p class="adm-nota">Invita a una persona a contar con una cuenta de Administración técnica, o recupera de forma controlada una cuenta administrativa existente. La persona recibe un correo, confirma sus datos y establece su propia contraseña. Tu cuenta de coordinación no adquiere facultades técnicas.</p>
        <p v-if="aviso.texto" :class="aviso.tipo" role="status" data-aviso>{{ aviso.texto }}</p>

        <div class="adm-panel"><h2>Nueva invitación</h2>
            <form @submit.prevent="crear"><fieldset :disabled="ocupado">
                <label>Operación
                    <select v-model="f.operacion" name="operacion"><option value="alta">Alta de un nuevo administrador</option><option value="recuperar">Recuperación de una cuenta administrativa existente</option></select></label>
                <label v-if="f.operacion === 'recuperar'">Cuenta existente sin vínculo técnico
                    <select v-model="f.usuario" name="usuario" required><option value="" disabled>Selecciona la cuenta</option>
                        <option v-for="c in candidatos" :key="c.id" :value="c.id">{{ c.identificador }} · {{ c.nombre }}</option></select></label>
                <p v-if="f.operacion === 'recuperar' && !candidatos.length">No hay cuentas administrativas que requieran recuperación.</p>
                <label>Correo electrónico del destinatario<input v-model="f.email" type="email" name="email" required maxlength="150" autocomplete="off"></label>
                <label v-if="f.operacion === 'alta'">Alias de acceso (opcional; por omisión, la parte del correo antes de «@»)<input v-model="f.alias" name="alias" maxlength="64" autocomplete="off"></label>
                <label>Vigencia de la invitación (horas, máximo 168)<input v-model="f.horas" type="number" name="horas" min="1" max="168" required></label>
                <label>Facultades del administrador
                    <select v-model="f.facultades" name="facultades"><option value="tecnico_usuarios">Administración técnica y gestión de usuarios</option><option value="tecnico">Solo administración técnica</option></select></label>
                <label>Tu contraseña (confirma la operación)<input v-model="f.password" type="password" name="password" required autocomplete="current-password"></label>
                <label><input v-model="f.confirmar" type="checkbox" name="confirmar" required> Confirmo que deseo emitir esta invitación</label>
                <button class="coord-boton" type="submit" :disabled="!hayElegido || !f.confirmar">Enviar invitación</button>
            </fieldset></form>
        </div>

        <div class="adm-panel adm-ancho"><h2>Invitaciones ({{ lista.length }})</h2>
            <label>Tu contraseña para renovar, reenviar o revocar<input v-model="accion.password" type="password" autocomplete="current-password" name="password_accion"></label>
            <label>Vigencia al renovar (horas)<input v-model="accion.horas" type="number" min="1" max="168"></label>
            <div class="adm-scroll"><table class="coord-tabla"><thead><tr><th>Ref.</th><th>Operación</th><th>Destinatario</th><th>Alias</th><th>Estado</th><th>Vence</th><th>Acciones</th></tr></thead>
                <tbody>
                    <tr v-for="i in lista" :key="i.id" :data-invitacion="i.id" :data-estado="i.estado">
                        <td>{{ i.referencia }}</td><td>{{ i.operacion === 'alta' ? 'Alta' : 'Recuperación' }}</td><td>{{ i.correo }}</td><td>{{ i.alias }}</td><td>{{ estados[i.estado] || i.estado }}</td><td>{{ i.vence }}</td>
                        <td v-if="['pendiente', 'sin_enlace', 'vencida', 'invalidada'].includes(i.estado)">
                            <button v-if="i.estado !== 'vencida'" class="coord-boton" :disabled="ocupado || !accion.password" @click="sobre(i, 'reenviar', 'Enlace reenviado (el anterior quedó invalidado).')">Reenviar</button>
                            <button class="coord-boton" :disabled="ocupado || !accion.password" @click="sobre(i, 'renovar', 'Invitación renovada y enlace reenviado.', { horas: Number(accion.horas) })">Renovar</button>
                            <button class="coord-boton" :disabled="ocupado || !accion.password" @click="sobre(i, 'revocar', 'Invitación revocada.')">Revocar</button></td>
                        <td v-else>—</td></tr>
                    <tr v-if="!lista.length"><td colspan="7">Sin invitaciones.</td></tr>
                </tbody></table></div>
            <p><button class="coord-boton" :disabled="ocupado || !accion.password" @click="renunciar">Renunciar a mi facultad de emisión</button></p>
        </div>
    </section>
</template>

<style scoped>
.adm-panel { margin: 1rem 0; }
fieldset { min-width: 0; border: 0; padding: 0; }
label { display: block; margin: .6rem 0; max-width: 34rem; }
input:not([type=checkbox]), select { box-sizing: border-box; display: block; width: 100%; padding: .5rem; border: 1px solid #77879b; border-radius: 4px; }
.ok { color: #14532d; } .error { color: #8a1f11; }
</style>
