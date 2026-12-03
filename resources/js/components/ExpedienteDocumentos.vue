<script setup>
/*
 * Orquesta las acciones de documentos del expediente:
 *  - «Ver» (siempre, aun con la revisión documental desactivada): abre VisorDocumento.
 *  - «Revisar» (solo con la revisión activa y solicitudes enviadas): visor + panel de revisión 70/30.
 * Los enlaces del Blade conservan su href como alternativa sin JavaScript.
 */
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import VisorDocumento from './VisorDocumento.vue';
import PanelRevisionDocumental from './PanelRevisionDocumental.vue';
import PanelSustitucionDocumental from './PanelSustitucionDocumental.vue';

const props = defineProps({
    folio: { type: [String, Number], required: true },
    urlBase: { type: String, required: true },     // …/coordinacion/solicitudes/{folio}/documentos
    revisionActiva: { type: Boolean, default: false }
});

const CARGA = { no_cargado: 'El documento no fue cargado por el solicitante.', no_localizado: 'El documento está registrado, pero el archivo no se localiza en el almacenamiento.' };
const visor = reactive({ abierto: false, url: '', urlDescarga: '', titulo: '', sinArchivo: '', revisar: false, campo: '' });
const detalle = ref(null);
const sucio = ref(false);
const error = ref('');


const modoEdicion = ref(false);
const sustitucion = ref(null);
const sustitucionOcupada = ref(false);
const sustitucionSucia = ref(false);

function controlesEdicion() {
    const panel = document.querySelector('.coord-panel-documentos');
    if (!panel) return;

    panel.classList.toggle('admin002-editando', modoEdicion.value);

    const lapiz = panel.querySelector('[data-admin002]');

    if (lapiz) {
        lapiz.setAttribute('aria-pressed', String(modoEdicion.value));
        lapiz.title = modoEdicion.value
            ? 'Cerrar edición documental'
            : 'Editar documentos probatorios';
    }
}

function cerrarSustitucion() {
    if (sustitucionOcupada.value) return false;

    if (
        sustitucionSucia.value &&
        !window.confirm('¿Descartar captura pendiente?')
    ) return false;

    sustitucion.value = null;
    sustitucionSucia.value = false;
    sustitucionOcupada.value = false;

    return true;
}

function sustitucionGuardada() {
    sustitucionSucia.value = false;
    sustitucionOcupada.value = false;
    window.location.reload();
}

function abrirVer(enlace) {
    Object.assign(visor, {
        abierto: true, revisar: false, campo: enlace.dataset.ver, titulo: enlace.dataset.etiqueta, sinArchivo: '',
        url: enlace.getAttribute('href'), urlDescarga: enlace.dataset.descarga || ''
    });
}

async function cargarDetalle(campo) {
    error.value = '';
    const r = await fetch(`${props.urlBase}/${campo}/revisiones`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!r.ok) throw new Error(r.status === 404 ? 'El documento no está disponible para revisión.' : `Error ${r.status}`);
    detalle.value = await r.json();
    const v = detalle.value.actual?.version;
    if (!v?.token || v.estado !== 'cargado' ||
        !Array.isArray(detalle.value.historial)) {
        detalle.value = null;
        throw new Error('La versión documental no está disponible.');
    }
    visor.sinArchivo = v.estado === 'cargado' ? '' : CARGA[v.estado];
    visor.url = `${props.urlBase}/${campo}?v=${v.token}`;
    visor.urlDescarga = '';
}

let cargandoRevision = false;

async function actualizarDetalle() {
    try {
        await cargarDetalle(visor.campo);
    } catch (e) {
        detalle.value = null;
        cerrar();
        window.alert(e.message);
    }
}

async function abrirRevisar(boton) {
    if (cargandoRevision || visor.abierto) return;
    cargandoRevision = true;
    detalle.value = null;
    sucio.value = false;
    Object.assign(visor, { revisar: true, campo: boton.dataset.revisar, titulo: boton.dataset.etiqueta || 'Documento', url: '', sinArchivo: '' });
    try {
        await cargarDetalle(visor.campo);
        visor.abierto = true;
    } catch (e) {
        window.alert(e.message);
    } finally {
        cargandoRevision = false;
    }
}

function alPulsar(evento) {
    if (cargandoRevision || visor.abierto) return;

    const lapiz = evento.target.closest('[data-admin002]');
    const boton = evento.target.closest('[data-sustituir]');

    if (lapiz && props.revisionActiva) {
        evento.preventDefault();

        if (modoEdicion.value && !cerrarSustitucion()) return;

        modoEdicion.value = !modoEdicion.value;
        controlesEdicion();
        return;
    }

    if (boton) {
        evento.preventDefault();

        if (!props.revisionActiva || !modoEdicion.value) return;
        if (!cerrarSustitucion()) return;

        sustitucion.value = {
            campo: boton.dataset.sustituir,
            titulo: boton.dataset.etiqueta,
            urlRevision: boton.dataset.urlRevision,
            urlSustitucion: boton.dataset.urlSustitucion
        };

        return;
    }

    const ver = evento.target.closest('a[data-ver]');
    const revisar = evento.target.closest('[data-revisar]');
    if (
        (ver || revisar) &&
        sustitucion.value &&
        !cerrarSustitucion()
    ) {
        evento.preventDefault();
        return;
    }

    if (ver) { evento.preventDefault(); abrirVer(ver); }
    else if (revisar && props.revisionActiva) { evento.preventDefault(); abrirRevisar(revisar); }
}

function alGuardar() {
    sucio.value = false;
    window.location.reload();          // la página muestra solo estados persistidos
}

function cerrar() {
    visor.abierto = false;
    sucio.value = false;
}

function antesDeSalir(e) {
    if (
        (visor.abierto && sucio.value) ||
        sustitucionSucia.value ||
        sustitucionOcupada.value
    ) {
        e.preventDefault();
        e.returnValue = '';
    }
}

onMounted(() => {
    const lapiz = document.querySelector('[data-admin002]');

    if (lapiz && props.revisionActiva) {
        lapiz.disabled = false;
        controlesEdicion();
    }

    document.addEventListener('click', alPulsar);
    window.addEventListener('beforeunload', antesDeSalir);
});
onBeforeUnmount(() => {
    modoEdicion.value = false;
    controlesEdicion();

    const lapiz = document.querySelector('[data-admin002]');
    if (lapiz) lapiz.disabled = true;

    document.removeEventListener('click', alPulsar);
    window.removeEventListener('beforeunload', antesDeSalir);
});
</script>

<template>
    <Teleport v-if="sustitucion" to="#admin002-panel-sustitucion">
        <PanelSustitucionDocumental
            :key="sustitucion.campo"
            :titulo="sustitucion.titulo"
            :campo="sustitucion.campo"
            :url-revision="sustitucion.urlRevision"
            :url-sustitucion="sustitucion.urlSustitucion"
            @cancelar="cerrarSustitucion"
            @guardado="sustitucionGuardada"
            @ocupado="v => (sustitucionOcupada = v)"
            @sucio="v => (sustitucionSucia = v)" />
    </Teleport>

    <VisorDocumento :abierto="visor.abierto" :url="visor.url" :url-descarga="visor.urlDescarga" :titulo="visor.titulo"
                    :folio="folio" :sin-archivo="visor.sinArchivo" :hay-cambios-sin-guardar="sucio" @cerrar="cerrar">
        <template v-if="visor.revisar && detalle" #panel>
            <PanelRevisionDocumental :url-base="urlBase" :campo="visor.campo" :detalle="detalle"
                                     @sucio="v => (sucio = v)" @guardado="alGuardar"
                                     @actualizar="actualizarDetalle" />
        </template>
    </VisorDocumento>
</template>
