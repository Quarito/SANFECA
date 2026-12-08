<script setup>
/*
 * Historial versionado de acuses (solo superusuario). Las versiones se consultan por GET (JSON) y se visualizan en un
 * iframe del mismo origen; las versiones anteriores no se modifican nunca. Texto siempre escapado por Vue (sin v-html).
 */
import { ref, computed } from 'vue';
import ModalDialogo from '../compartidos/ModalDialogo.vue';

const props = defineProps({ url: { type: String, required: true }, folio: { type: [String, Number], required: true }, urlAcuse: { type: String, required: true } });
const abierto = ref(false);
const estado = ref('');
const versiones = ref([]);
const legado = ref(null);
const visorUrl = ref('');
let consulta = null;

const mismoOrigen = (u) => { try { return new URL(u, window.location.href).origin === window.location.origin; } catch { return false; } };
const fecha = (v) => new Date(v).toLocaleString('es-MX', { timeZone: 'America/Mexico_City' });
const responsable = (a) => (a === null ? 'Generación del sistema' : `Usuario administrativo ID ${a}`);
const filas = computed(() => [
    ...versiones.value.map((v) => ({ clave: `v${v.version}`, titulo: `Versión ${v.version}`, detalle: `${fecha(v.fecha)} · ${v.motivo} · ${responsable(v.actor)}`, url: v.url, vigente: v.vigente })),
    ...(legado.value ? [{ clave: 'legado', titulo: 'Acuse previo al versionado', detalle: 'Documento conservado sin modificar.', url: legado.value.url, vigente: false }] : []),
]);

async function abrir() {
    consulta?.abort(); consulta = new AbortController(); const actual = consulta;
    versiones.value = []; legado.value = null; visorUrl.value = ''; estado.value = 'Consultando historial…'; abierto.value = true;
    try {
        const r = await fetch(props.url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: actual.signal });
        if (!r.ok) throw new Error('Historial no disponible');
        const h = await r.json();
        if (actual.signal.aborted) return;
        versiones.value = h.versiones ?? []; legado.value = h.legado ?? null;
        estado.value = h.pendiente ? 'Existe una actualización pendiente del acuse.' : (!versiones.value.length && !legado.value ? 'Todavía no existen versiones almacenadas.' : '');
    } catch (e) { if (e.name !== 'AbortError') estado.value = 'No fue posible consultar el historial.'; }
}
function ver(u) { if (!mismoOrigen(u)) { estado.value = 'Referencia no permitida.'; return; } visorUrl.value = new URL(u, window.location.href).href; }
function cerrar() { consulta?.abort(); visorUrl.value = ''; abierto.value = false; }
</script>

<template>
    <a v-if="mismoOrigen(urlAcuse)" :href="urlAcuse" target="_blank" rel="noopener noreferrer" class="coord-boton secundario" data-acuse>Acuse actualizado</a>
    <button type="button" class="coord-boton secundario" id="anfeca-historial-acuse" @click="abrir">Historial de acuses</button>
    <ModalDialogo :abierto="abierto" titulo="Historial de acuses" @cerrar="cerrar">
        <div class="ha-cierre"><button type="button" class="coord-boton secundario" aria-label="Cerrar historial de acuses" @click="cerrar">Cerrar ×</button></div>
        <p class="ha-sub">Solicitud {{ folio }}. Las versiones anteriores se conservan sin modificaciones.</p>
        <div role="status" aria-live="polite">{{ estado }}</div>
        <div class="ha-listado">
            <div v-for="f in filas" :key="f.clave" class="ha-fila">
                <div><strong>{{ f.titulo }}</strong><span v-if="f.vigente" class="ha-vigente"> · Vigente</span><div class="ha-detalle">{{ f.detalle }}</div></div>
                <button type="button" class="coord-boton secundario" @click="ver(f.url)">Ver PDF</button>
            </div>
        </div>
        <iframe v-if="visorUrl" class="ha-visor" title="Visor del acuse de recepción" :src="visorUrl"></iframe>
        <div class="ha-acciones"><button type="button" class="coord-boton secundario" data-cerrar-acuses @click="cerrar">Cerrar</button></div>
    </ModalDialogo>
</template>

<style>
.ha-cierre { display:flex; justify-content:flex-end; position:sticky; top:0; background:#fff; z-index:2; padding:4px 0; }
.ha-acciones { display:flex; justify-content:flex-end; position:sticky; bottom:0; background:#fff; z-index:2; padding:8px 0 2px; }
.ha-cierre button, .ha-acciones button { display:inline-flex; visibility:visible; opacity:1; align-items:center; }
.ha-sub { color: #64748b; }
.ha-listado { overflow: auto; max-height: 240px; }
.ha-fila { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 4px; border-bottom: 1px solid #e2e8f0; }
.ha-vigente { color: #166534; }
.ha-detalle { color: #64748b; margin-top: 4px; }
.ha-visor { width: 100%; height: 48vh; border: 1px solid #dbe2ea; margin-top: 12px; }
</style>
