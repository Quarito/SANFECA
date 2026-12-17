<script setup>
/* Plan D · el administrador técnico otorga/retira la facultad de emisión de invitaciones a superusuarios nacionales (otra persona). Autorización y auditoría en Laravel. */
import { onMounted, reactive, ref } from 'vue';
import { tokenCsrf } from '../../composables/useEnvioAdministrativo.js';
const props = defineProps({ urls: { type: Object, required: true } });
const filas = ref([]); const aviso = ref(''); const ocupado = ref(false);
const etq = { nacional: 'Facultad por rol de superusuario nacional', otorgada: 'Facultad otorgada por un administrador técnico', retirada: 'Facultad retirada (solo un administrador técnico puede otorgarla de nuevo)', integridad: 'Registro con error de integridad' };
const pw = reactive({});
async function cargar() {
    const r = await fetch(props.urls.datos, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    filas.value = r.ok ? (await r.json()).datos : [];
}
async function cambiar(f, op) {
    if (ocupado.value) return;
    ocupado.value = true; aviso.value = '';
    try {
        const cab = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': tokenCsrf() };
        const llamar = () => fetch(props.urls.cambiar.replace('{id}', f.id).replace('{op}', op), { method: 'POST', credentials: 'same-origin', headers: cab, body: JSON.stringify({ password: pw[f.id] || '' }) });
        let r = await llamar();
        if (r.status === 423) {   // ventana de reautenticación del módulo técnico: se abre con la misma contraseña y se reintenta una vez
            const ra = await fetch(props.urls.reautenticar, { method: 'POST', credentials: 'same-origin', headers: cab, body: JSON.stringify({ password: pw[f.id] || '' }) });
            if (ra.ok) r = await llamar();
        }
        const d = await r.json();
        aviso.value = r.ok ? 'Cambio registrado.' : (d.message || 'Operación rechazada.');
        pw[f.id] = ''; await cargar();
    } catch { aviso.value = 'No se pudo confirmar el resultado.'; } finally { ocupado.value = false; }
}
onMounted(cargar);
</script>

<template>
    <section class="adm" aria-labelledby="em-t">
        <h1 id="em-t">Emisores de invitaciones administrativas</h1>
        <p class="adm-nota">Todo superusuario nacional legítimo puede invitar (facultad por rol, desde su primer acceso; no requiere administrador técnico previo). Aquí un administrador técnico puede RETIRARLE la facultad a otra persona y volver a otorgarla. Con ella puede invitar a nuevos administradores técnicos y recuperar cuentas administrativas existentes desde Coordinación Nacional → Altas administrativas. La facultad no concede acceso técnico. No puedes otorgártela a ti ni a otra cuenta de tu propia persona. Cada cambio pide tu contraseña y queda en la auditoría.</p>
        <p role="status" v-if="aviso">{{ aviso }}</p>
        <div class="adm-scroll"><table class="coord-tabla"><thead><tr><th>Superusuario</th><th>Situación</th><th>Tu contraseña</th><th>Acción</th></tr></thead>
            <tbody>
                <tr v-for="f in filas" :key="f.id" :data-emisor="f.id"><td>{{ f.identificador }}</td><td>{{ etq[f.estado] }}</td>
                    <td><input type="password" v-model="pw[f.id]" autocomplete="current-password" :aria-label="'Contraseña para ' + f.identificador"></td>
                    <td><button v-if="['nacional', 'otorgada'].includes(f.estado)" class="coord-boton" :disabled="ocupado" @click="cambiar(f, 'retirar')">Retirar</button>
                        <button v-else class="coord-boton" :disabled="ocupado" @click="cambiar(f, 'otorgar')">Otorgar</button></td></tr>
                <tr v-if="!filas.length"><td colspan="4">No hay superusuarios nacionales elegibles.</td></tr>
            </tbody></table></div>
    </section>
</template>
