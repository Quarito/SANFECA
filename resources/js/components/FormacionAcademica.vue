<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import { normalizarCaptura } from '../utilidades/nombrePropio.js';
import SelectorBuscable from './SelectorBuscable.vue';
import InstitucionProcedencia from './InstitucionProcedencia.vue';
import { validarPdf } from '../utilidades/archivoPdf.js';

const archivosSeleccionados = ref({});
const erroresArchivo = ref({});

// H-027: solo PDF de máximo 5 MB. Un archivo rechazado se descarta; el documento ya guardado se conserva.
function seleccionarArchivoAcademico(event, campo) {
    const archivo = event.target.files?.[0] ?? null;
    const error = validarPdf(archivo);
    erroresArchivo.value[campo] = error;
    if (error) {
        event.target.value = '';
    }
    archivosSeleccionados.value[campo] = error ? '' : (archivo?.name ?? '');
}

const props = defineProps({
    formacionBloqueada: { type: Boolean, default: false },
    areaCertificacion: { type: String, default: '' },
    titulosPermitidos: { type: Array, default: () => [] },
    institucionGuardada: { type: Object, default: null },
    numeroAfiliacion: { type: String, default: '' },
    urlInstitucion: { type: String, default: '' },
    formacion: {
        type: Object,
        default: () => ({})
    },
	esRefrendo: {
	    type: Boolean,
	    default: false
	},
    catalogo: { type: Object, default: () => ({ estado: 'desactivado' }) },
    catalogoLicenciaturas: { type: Object, default: () => ({ estado: 'desactivado' }) },
    // Casilla «Cuento con estudios de posgrado concluidos» (bandera ANFECA_DECLARACION_POSGRADO o declaración guardada).
    declaracionPosgrado: { type: Boolean, default: false },
    // El área de certificación exige posgrado (Disciplinas vinculadas: Reglamento arts. 1 y 13; Instrumento 1.1).
    posgradoObligatorio: { type: Boolean, default: false },
    // H-025: categoría académica → descripción institucional de public.area_certificacion (desde el servidor).
    etiquetasAreas: { type: Object, default: () => ({}) },
});
const etiquetaArea = (area) => props.etiquetasAreas[area] || area;

const titulosOrigen = [
    'Administración',
    'Contaduría',
    'Informática',
    'Negocios Internacionales',
    'Otro'
];

const nivelesUltimo = ['Especialidad', 'Maestría', 'Doctorado'];

const titulosUltimoGrado = [
    'Administración',
    'Contaduría',
    'Informática',
    'Negocios Internacionales',
    'Otro'
];

const nivelUltimoGrado = ref(
    props.formacion?.nivel_ultimo_grado ?? ''
);
const tituloUltimoGrado = ref(
    props.formacion?.titulo_ultimo_grado ?? ''
);

const f = props.formacion ?? {};
const tituloManualOrigen = ref(f.titulo_origen_manual ?? '');
const tituloManualPosgrado = ref(f.titulo_ultimo_grado_manual ?? '');
const manualOrigen = ref(Boolean(tituloManualOrigen.value));
const manualPosgrado = ref(Boolean(tituloManualPosgrado.value));
const conservaOrigen = computed(() => props.esRefrendo && Boolean(f.nivel_origen_guardado));
const tituloOrigenGuardado = f.titulo_origen_especifico || f.titulo_origen_otro || f.titulo_origen_guardado;
const tituloPosgradoGuardado = f.titulo_ultimo_grado_especifico || f.titulo_ultimo_grado_otro || f.titulo_ultimo_grado_guardado;
const licActivo = computed(() => props.catalogoLicenciaturas?.aplica && !conservaOrigen.value);
const licError = computed(() => props.catalogoLicenciaturas?.estado === 'error' && !conservaOrigen.value);
const catalogoConError = computed(() => props.catalogo?.estado === 'error');

const claveTitulo = ref(f.clave_posgrado_catalogo_old ?? f.clave_posgrado_catalogo ?? '');
const textoTitulo = ref(claveTitulo.value === f.clave_posgrado_catalogo ? tituloPosgradoGuardado : '');
const campoClave = ref(null);

function notificarCambio(elemento) {
    nextTick(() => elemento.value?.dispatchEvent(new Event('input', { bubbles: true })));
}

/*
 * H-017. «Volver al catálogo»: descarta la captura manual NO guardada (nada se inserta en estudio_profesional hasta
 * Guardar), vuelve a mostrar el buscador de public.estudio_profesional y conserva Nivel, Área, documentos y las demás
 * secciones. Recalcula el aviso de cambios pendientes y deja el foco en el buscador restablecido.
 */
function volverAlCatalogo(origen) {
    if (origen) {
        tituloManualOrigen.value = '';
        manualOrigen.value = false;
        notificarCambio(campoClaveOrigen);
    } else {
        tituloManualPosgrado.value = '';
        manualPosgrado.value = false;
        notificarCambio(campoClave);
    }
    nextTick(() => document.getElementById(origen ? 'titulo_origen' : 'clave_posgrado_selector')?.focus({ preventScroll: true }));
}

async function buscarPosgrados(texto) {
    const parametros = new URLSearchParams({ nivel: nivelUltimoGrado.value, area: tituloUltimoGrado.value, q: texto });
    const respuesta = await fetch(`${props.catalogo.url}?${parametros}`, {
        headers: { Accept: 'application/json' }, credentials: 'same-origin',
    });
    if (!respuesta.ok) throw new Error(String(respuesta.status));
    return respuesta.json();
}

function seleccionarTitulo(opcion) {
    claveTitulo.value = opcion.clave;
    textoTitulo.value = opcion.titulo;
    notificarCambio(campoClave);
}

watch([nivelUltimoGrado, tituloUltimoGrado], () => {
    const seleccionGuardada = nivelUltimoGrado.value === f.nivel_ultimo_grado_guardado
        && tituloUltimoGrado.value === f.titulo_ultimo_grado_guardado;
    claveTitulo.value = seleccionGuardada ? f.clave_posgrado_catalogo ?? '' : '';
    textoTitulo.value = claveTitulo.value ? tituloPosgradoGuardado : '';
    notificarCambio(campoClave);
});

const claveOrigen = ref(f.clave_licenciatura_catalogo_old ?? f.clave_licenciatura_catalogo ?? '');
const textoOrigen = ref(claveOrigen.value === f.clave_licenciatura_catalogo ? tituloOrigenGuardado : '');
// Filtro de búsqueda por área académica.
const areaOrigenFiltro = ref(
    props.titulosPermitidos.length === 1
        ? props.titulosPermitidos[0]
        : (
            titulosOrigen.includes(f.area_titulo_origen_manual ?? f.titulo_origen)
                ? (f.area_titulo_origen_manual ?? f.titulo_origen)
                : (props.titulosPermitidos[0] ?? '')
        )
);

const campoClaveOrigen = ref(null);

async function buscarLicenciaturas(texto) {
    const parametros = new URLSearchParams({ q: texto });
    if (areaOrigenFiltro.value) {
        parametros.set('area', areaOrigenFiltro.value);
    }
    const r = await fetch(`${props.catalogoLicenciaturas.url}?${parametros}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
    });
    if (!r.ok) throw new Error(String(r.status));
    return r.json();
}
function cambiarAreaOrigen() {
    claveOrigen.value = '';
    textoOrigen.value = '';
    notificarCambio(campoClaveOrigen);
}

function elegirOrigen(opcion) {
    claveOrigen.value = opcion.clave;
    textoOrigen.value = opcion.titulo;
    notificarCambio(campoClaveOrigen);
}

/*
 * Casilla «Cuento con estudios de posgrado concluidos». Dos escenarios: solo licenciatura (desmarcada) o licenciatura
 * con posgrado (marcada). Registros nuevos: desmarcada. Registros con posgrado guardado: se recupera marcada (solo
 * visualmente; nada se escribe hasta que el solicitante guarde). Al desmarcar con información o documentos de posgrado
 * guardados se pide confirmación: se CONSERVAN (no se borran), solo dejan de considerarse vigentes.
 */
const declaracion = computed(() => props.declaracionPosgrado === true);
const cuentaConPosgrado = ref(
    f.cuenta_con_posgrado === '1' ? true : (f.cuenta_con_posgrado === '0' ? false : Boolean(f.tiene_datos_posgrado))
);
/*
 * Número de cédula profesional (PERSONA_ESTUDIO_PROFESIONAL.PEES_CEDULA, VARCHAR 20) de cada estudio. Texto: conserva los
 * ceros iniciales. Mismas reglas que Laravel (RequisitosFormacion): obligatorio, máx. 20, letras y dígitos sin espacios.
 * Si el solicitante cambia el estudio ya guardado, el número NO se traslada al nuevo: se vuelve a capturar.
 */
const MAXIMO_CEDULA = 20;
const PATRON_CEDULA = /^[A-Za-z0-9]+$/;
const cedulaOrigen = ref(f.cedula_origen_numero ?? '');
const cedulaUltimo = ref(f.cedula_ultimo_grado_numero ?? '');
const cedulaOrigenProtegida = computed(() => Boolean(f.cedula_origen_protegida));
const cedulaUltimoProtegida = computed(() => Boolean(f.cedula_ultimo_grado_protegida));
const origenCambiado = computed(() => Boolean(f.clave_licenciatura_catalogo)
    && (manualOrigen.value || claveOrigen.value !== f.clave_licenciatura_catalogo));
const ultimoCambiado = computed(() => Boolean(f.clave_posgrado_catalogo)
    && (manualPosgrado.value || claveTitulo.value !== f.clave_posgrado_catalogo));
watch(origenCambiado, (cambio) => { cedulaOrigen.value = cambio ? '' : (f.cedula_origen_numero_guardado ?? ''); });
watch(ultimoCambiado, (cambio) => { cedulaUltimo.value = cambio ? '' : (f.cedula_ultimo_grado_numero_guardado ?? ''); });

const MENSAJES_CEDULA = {
    origen: 'Debes proporcionar el número de cédula profesional de tus estudios de origen.',
    ultimo: 'Debes proporcionar el número de cédula profesional de tu último grado académico.',
};
// Mensajes en español del navegador (la validación definitiva siempre la realiza el servidor).
function mensajeCedula(evento, papel) {
    const campo = evento.target;
    const valor = (campo.value ?? '').trim();
    campo.setCustomValidity('');
    if (valor === '') {
        campo.setCustomValidity(MENSAJES_CEDULA[papel]);
    } else if (valor.length > MAXIMO_CEDULA) {
        campo.setCustomValidity(`El número de cédula profesional no debe exceder los ${MAXIMO_CEDULA} caracteres.`);
    } else if (!PATRON_CEDULA.test(valor)) {
        campo.setCustomValidity('El número de cédula profesional solo admite letras y números, sin espacios ni caracteres especiales.');
    }
}
function limpiarCedula(papel) {
    if (papel === 'origen') { cedulaOrigen.value = cedulaOrigen.value.trim(); } else { cedulaUltimo.value = cedulaUltimo.value.trim(); }
}

const campoPosgrado = ref(null);
const muestraPosgrado = computed(() => !declaracion.value || cuentaConPosgrado.value);

function cambiarCasillaPosgrado(evento) {
    const guardado = f.cuenta_con_posgrado_guardado === true || Boolean(f.tiene_datos_posgrado)
        || Boolean(f.titulo_ultimo_grado_archivo) || Boolean(f.cedula_ultimo_grado_archivo);
    if (!evento.target.checked && guardado && !window.confirm(
        'Ya registró información o documentos de posgrado. Si indica que solo cuenta con licenciatura, se conservarán '
        + 'pero no se considerarán en esta solicitud. ¿Desea continuar?')) {
        cuentaConPosgrado.value = true;
        evento.target.checked = true;
        return;
    }
    notificarCambio(campoPosgrado);
}

</script>

<template>
    <div>
        <div class="columnas columnas-formacion" :class="{ 'columnas-posgrado': muestraPosgrado }">

            <!-- FORMACIÓN ACADÉMICA DE ORIGEN -->
            <section class="seccion mejora-columnas-97153 ficha-academica">
		<h2>Formación Académica de Origen</h2>

                <div class="ug-catalogo">
                    <div class="ug-fila-nivel-area">
                        <div class="ug-campo">
                            <label for="nivel_origen_visible">Nivel</label>
                            <select id="nivel_origen_visible" disabled>
                                <option value="Licenciatura">Licenciatura</option>
                            </select>
                            <input type="hidden" name="nivel_origen" value="Licenciatura">
                        </div>

                        <div class="ug-campo">
                            <label for="area_origen_filtro">Área</label>
                            <select v-if="licActivo && !formacionBloqueada" id="area_origen_filtro"
                                    v-model="areaOrigenFiltro"
                                    :disabled="formacionBloqueada"
                                    @change="cambiarAreaOrigen">
                                <option v-for="area in titulosOrigen"
                                        :key="area"
                                        :value="area"
                                        :disabled="!titulosPermitidos.includes(area)">
                                    {{ etiquetaArea(area) }}
                                </option>
                            </select>
                            <p v-else id="area_origen_filtro" class="valor-academico">{{ f.area_real_origen || 'Sin área registrada' }}</p>
                        </div>
                    </div>
                </div>
                <div class="fila-titulos-origen ficha-titulo">
                    <div class="campo campo-selector-origen">
                        <label for="titulo_origen">Nombre del título</label>
                        <template v-if="licActivo && !formacionBloqueada">
                            <input ref="campoClaveOrigen" type="hidden" name="clave_licenciatura_catalogo" :value="manualOrigen ? '' : claveOrigen">
                            <div v-if="manualOrigen" class="captura-titulo">
                                <input type="hidden" name="modo_titulo_origen" value="manual">
                                <input id="titulo_origen" v-model="tituloManualOrigen" @blur="tituloManualOrigen = normalizarCaptura(tituloManualOrigen)" name="titulo_origen_manual"
                                       class="ug-manual" maxlength="150" minlength="3" required placeholder="Nombre del título"><small>Escriba el nombre completo de su título, como aparece en el documento.</small>
                                <input type="hidden" name="area_titulo_origen_manual" :value="areaOrigenFiltro">
                                <button type="button" class="enlace-catalogo" data-volver-catalogo="origen" @mousedown.prevent @click.stop="volverAlCatalogo(true)"><span aria-hidden="true">←</span> Volver al catálogo</button>
                            </div>
                            <SelectorBuscable
                                v-else
                                id="titulo_origen"
                                :key="areaOrigenFiltro"
                                :model-value="claveOrigen"
                                :texto-seleccionado="textoOrigen"
                                placeholder="Busque su licenciatura"
                                :buscar="buscarLicenciaturas"
                                :minimo="catalogoLicenciaturas.minimo || 3"
                                opcion-manual="No encuentro mi título"
                                @manual="manualOrigen = true"
                                @elegido="elegirOrigen"
                            />
                        </template>
                        <p v-else id="titulo_origen" class="valor-academico">{{ tituloOrigenGuardado }}</p>
                        <small v-if="licError" role="status">No hay licenciaturas activas disponibles. Consulte a Coordinación.</small>
                        <small v-else-if="licActivo && !formacionBloqueada && !claveOrigen && tituloOrigenGuardado">
                            Título registrado: {{ tituloOrigenGuardado }}
                        </small>
                        <p v-if="licActivo && !formacionBloqueada" class="nota-titulo-coordinacion"><span class="nota-titulo-icono" aria-hidden="true">i</span>Si su título no aparece, elija «No encuentro mi título».</p>
                    </div>
                </div>

		<!-- DOCUMENTOS DE ORIGEN -->
		<div class="documentos-vue documentos-anfeca">

		    <!-- TÍTULO PROFESIONAL -->
		    <div class="campo campo-documento">
		        <div class="fila-documento">
		            <span class="icono-documento" aria-hidden="true">📄</span>

		            <span class="nombre-documento">
		                Título Profesional
		            </span>

		            <div class="acciones-documento">
		                <button
		                    type="button"
		                    v-if="formacion?.titulo_origen_archivo"
		                    :data-visor-solicitante="formacion?.titulo_origen_archivo_url"
		                    data-visor-titulo="Título profesional"
		                    class="accion-documento"
		                >
		                    Ver
		                </button>

		                <label
		                    v-if="!formacionBloqueada && (!esRefrendo || !formacion?.titulo_origen_archivo)"
		                    for="titulo_origen_archivo"
		                    class="accion-documento"
		                >
		                    {{ formacion?.titulo_origen_archivo ? 'Actualizar' : 'Añadir' }}
		                </label>
		            </div>
		        </div>

		        <input
		            v-if="!formacionBloqueada && (!esRefrendo || !formacion?.titulo_origen_archivo)"
		            id="titulo_origen_archivo"
		            type="file"
		            class="archivo-oculto"
		            name="titulo_origen_archivo"
		            accept=".pdf,application/pdf"
		            :required="!formacion?.titulo_origen_archivo"
		            @change="seleccionarArchivoAcademico($event, 'titulo_origen_archivo')"
		        >

		        <small
		            v-if="archivosSeleccionados['titulo_origen_archivo']"
		            class="archivo-elegido"
		        >
		            {{ archivosSeleccionados['titulo_origen_archivo'] }}
		        </small>

		        <small
		            v-if="!formacionBloqueada && (!esRefrendo || !formacion?.titulo_origen_archivo)"
		            class="ayuda-documento"
		        >
		            PDF. Máximo 5 MB.
		        </small>
<small v-if="erroresArchivo.titulo_origen_archivo" class="error-documento" role="alert">{{ erroresArchivo.titulo_origen_archivo }}</small>
		    </div>

		    <!-- CÉDULA PROFESIONAL -->
		    <div class="campo campo-documento">
		        <div class="fila-documento">
		            <span class="icono-documento" aria-hidden="true">📄</span>

		            <span class="nombre-documento">
		                Cédula Profesional
		            </span>

		            <div class="acciones-documento">
		                <button
		                    type="button"
		                    v-if="formacion?.cedula_origen_archivo"
		                    :data-visor-solicitante="formacion?.cedula_origen_archivo_url"
		                    data-visor-titulo="Cédula profesional"
		                    class="accion-documento"
		                >
		                    Ver
		                </button>

		                <label
		                    v-if="!formacionBloqueada && (!esRefrendo || !formacion?.cedula_origen_archivo)"
		                    for="cedula_origen_archivo"
		                    class="accion-documento"
		                >
		                    {{ formacion?.cedula_origen_archivo ? 'Actualizar' : 'Añadir' }}
		                </label>
		            </div>
		        </div>

		        <input
		            v-if="!formacionBloqueada && (!esRefrendo || !formacion?.cedula_origen_archivo)"
		            id="cedula_origen_archivo"
		            type="file"
		            class="archivo-oculto"
		            name="cedula_origen_archivo"
		            accept=".pdf,application/pdf"
		            :required="!formacion?.cedula_origen_archivo"
		            @change="seleccionarArchivoAcademico($event, 'cedula_origen_archivo')"
		        >

		        <small
		            v-if="archivosSeleccionados['cedula_origen_archivo']"
		            class="archivo-elegido"
		        >
		            {{ archivosSeleccionados['cedula_origen_archivo'] }}
		        </small>

		        <small
		            v-if="!formacionBloqueada && (!esRefrendo || !formacion?.cedula_origen_archivo)"
		            class="ayuda-documento"
		        >
		            PDF. Máximo 5 MB.
		        </small>
<small v-if="erroresArchivo.cedula_origen_archivo" class="error-documento" role="alert">{{ erroresArchivo.cedula_origen_archivo }}</small>
		    </div>

                <!-- NÚMERO DE CÉDULA PROFESIONAL (origen) -->
                <div class="campo campo-documento cedula-profesional">
                    <label for="cedula_origen_numero">Número de cédula profesional <span v-if="!formacionBloqueada" class="campo-obligatorio">*</span></label>
                    <template v-if="!formacionBloqueada">
                        <input id="cedula_origen_numero" name="cedula_origen_numero" v-model="cedulaOrigen" type="text" class="ug-manual"
                               maxlength="20" required autocomplete="off" pattern="[A-Za-z0-9]+" :readonly="cedulaOrigenProtegida"
                               @input="mensajeCedula($event, 'origen')" @invalid="mensajeCedula($event, 'origen')" @blur="limpiarCedula('origen')">
                        <small v-if="cedulaOrigenProtegida" class="ug-aviso">Número ya registrado; no puede modificarse en este trámite.</small>
                    </template>
                    <p v-else :id="'cedula_origen_numero'" class="valor-academico">{{ f.cedula_origen_numero_guardado || 'No registrado' }}</p>
                </div>
		</div>
	</section>

            <!-- ÚLTIMO GRADO DE ESTUDIOS -->
            <section class="seccion mejora-columnas-97153 ficha-academica">
                <h2>Último Grado de Estudios</h2>
                <div v-if="declaracion || catalogoConError" class="ug-declaracion">
                    <p v-if="catalogoConError" class="aviso-catalogo-posgrados" role="status">
                        No hay posgrados activos disponibles. Consulte a Coordinación.
                    </p>
                    <template v-if="declaracion">
                    <input ref="campoPosgrado" type="hidden" name="cuenta_con_posgrado" :value="cuentaConPosgrado ? '1' : '0'">
                    <label class="ug-casilla" for="cuenta_con_posgrado_casilla">
                        <input id="cuenta_con_posgrado_casilla" type="checkbox" v-model="cuentaConPosgrado"
                               :disabled="formacionBloqueada" @change="cambiarCasillaPosgrado">
                        Cuento con estudios de posgrado concluidos
                    </label>
                    <div v-if="!cuentaConPosgrado && posgradoObligatorio" class="ug-solo-licenciatura ug-requisito" role="alert">
                        <p>Para la certificación en {{ areaCertificacion }} es requisito contar con estudios de posgrado.</p>
                        <p>Marque la casilla y registre su último grado.</p>
                    </div>
                    <div v-else-if="!cuentaConPosgrado" class="ug-solo-licenciatura" role="status">
                        <p>Su formación académica de origen corresponde a su último grado de estudios.</p>
                        <p>No es necesario registrar nuevamente el título ni la cédula profesional.</p>
                    </div>
                    </template>
                </div>

                <template v-if="muestraPosgrado">
                <!-- Con el catálogo de posgrados activo: fila 1 Nivel | Área (50/50); fila 2 Nombre del título (100 %). -->
                <div class="ug-catalogo">
                    <div class="ug-fila-nivel-area">
                        <div class="ug-campo">
                            <label for="nivel_ultimo_grado">Nivel</label>
                            <select id="nivel_ultimo_grado" name="nivel_ultimo_grado" v-model="nivelUltimoGrado"
                                    :disabled="formacionBloqueada" required>
                                <option value="">Seleccione</option>
                                <option v-for="nivel in nivelesUltimo" :key="nivel" :value="nivel">{{ nivel }}</option>
                            </select>
                        </div>
                        <div class="ug-campo">
                            <label for="titulo_ultimo_grado">Área</label>
                            <select id="titulo_ultimo_grado" name="titulo_ultimo_grado" v-model="tituloUltimoGrado"
                                    :disabled="formacionBloqueada" required>
                                <option value="">Seleccione</option>
                                <option v-for="titulo in titulosUltimoGrado" :key="titulo" :value="titulo">{{ etiquetaArea(titulo) }}</option>
                            </select>
                        </div>
                    </div>

                </div>
                    <div class="ug-fila-titulo ficha-titulo">
                        <label for="clave_posgrado_selector">Nombre del título <span class="campo-obligatorio">*</span></label>
                        <template v-if="!formacionBloqueada && !catalogoConError && catalogo.url">
                            <input ref="campoClave" type="hidden" name="clave_posgrado_catalogo" :value="manualPosgrado ? '' : claveTitulo">
                            <div v-if="manualPosgrado" class="captura-titulo">
                                <input type="hidden" name="modo_titulo_ultimo_grado" value="manual">
                                <input id="clave_posgrado_selector" v-model="tituloManualPosgrado" @blur="tituloManualPosgrado = normalizarCaptura(tituloManualPosgrado)" name="titulo_ultimo_grado_manual"
                                       class="ug-manual" maxlength="150" minlength="3" required placeholder="Nombre del título"><small>Escriba el nombre completo de su título, como aparece en el documento.</small>

                                <button type="button" class="enlace-catalogo" data-volver-catalogo="posgrado" @mousedown.prevent @click.stop="volverAlCatalogo(false)"><span aria-hidden="true">←</span> Volver al catálogo</button>
                            </div>
                            <SelectorBuscable
                                v-else
                                id="clave_posgrado_selector"
                                :key="`${nivelUltimoGrado}|${tituloUltimoGrado}`"
                                :model-value="claveTitulo"
                                :texto-seleccionado="textoTitulo"
                                :placeholder="nivelUltimoGrado && tituloUltimoGrado ? 'Busque su título' : 'Seleccione primero el nivel y el área'"
                                :deshabilitado="!nivelUltimoGrado || !tituloUltimoGrado"
                                :buscar="buscarPosgrados"
                                :minimo="3"
                                opcion-manual="No encuentro mi título"
                                @manual="manualPosgrado = true"
                                @elegido="seleccionarTitulo"
                            />
                            <small v-if="!claveTitulo && tituloPosgradoGuardado">Título registrado: {{ tituloPosgradoGuardado }}</small>
                            <p class="nota-titulo-coordinacion"><span class="nota-titulo-icono" aria-hidden="true">i</span>Si su título no aparece, elija «No encuentro mi título».</p>
                        </template>
                        <p v-else id="clave_posgrado_selector" class="valor-academico">{{ tituloPosgradoGuardado }}</p>
                    </div>

                <!-- DOCUMENTOS DEL ÚLTIMO GRADO -->
		<div class="documentos-vue documentos-anfeca">
		    <div class="campo campo-documento">
    <div class="fila-documento">
        <span class="icono-documento" aria-hidden="true">📄</span>

        <span class="nombre-documento">Título del último grado</span>

        <div class="acciones-documento">
            <button
                type="button"
                v-if="formacion?.titulo_ultimo_grado_archivo"
                :data-visor-solicitante="formacion?.titulo_ultimo_grado_archivo_url"
                data-visor-titulo="Título del último grado"
                class="accion-documento"
            >
                Ver
            </button>

            <label v-if="!formacionBloqueada" for="titulo_ultimo_grado_archivo"
                class="accion-documento"
            >
                {{ formacion?.titulo_ultimo_grado_archivo ? 'Actualizar' : 'Añadir' }}
            </label>
        </div>
    </div>

    <input v-if="!formacionBloqueada" id="titulo_ultimo_grado_archivo"
        type="file"
        class="archivo-oculto"
        name="titulo_ultimo_grado_archivo"
        accept=".pdf,application/pdf"
        :required="!formacion?.titulo_ultimo_grado_archivo"
        @change="seleccionarArchivoAcademico($event, 'titulo_ultimo_grado_archivo')"
    >

    <small
        v-if="archivosSeleccionados['titulo_ultimo_grado_archivo']"
        class="archivo-elegido"
    >
        {{ archivosSeleccionados['titulo_ultimo_grado_archivo'] }}
    </small>

    <small v-if="!formacionBloqueada" class="ayuda-documento">PDF. Máximo 5 MB.</small>
<small v-if="erroresArchivo.titulo_ultimo_grado_archivo" class="error-documento" role="alert">{{ erroresArchivo.titulo_ultimo_grado_archivo }}</small>
</div>

		    <div class="campo campo-documento">
    <div class="fila-documento">
        <span class="icono-documento" aria-hidden="true">📄</span>

        <span class="nombre-documento">Cédula del último grado</span>

        <div class="acciones-documento">
            <button
                type="button"
                v-if="formacion?.cedula_ultimo_grado_archivo"
                :data-visor-solicitante="formacion?.cedula_ultimo_grado_archivo_url"
                data-visor-titulo="Cédula del último grado"
                class="accion-documento"
            >
                Ver
            </button>

            <label v-if="!formacionBloqueada" for="cedula_ultimo_grado_archivo"
                class="accion-documento"
            >
                {{ formacion?.cedula_ultimo_grado_archivo ? 'Actualizar' : 'Añadir' }}
            </label>
        </div>
    </div>

    <input v-if="!formacionBloqueada" id="cedula_ultimo_grado_archivo"
        type="file"
        class="archivo-oculto"
        name="cedula_ultimo_grado_archivo"
        accept=".pdf,application/pdf"
        :required="!formacion?.cedula_ultimo_grado_archivo"
        @change="seleccionarArchivoAcademico($event, 'cedula_ultimo_grado_archivo')"
    >

    <small
        v-if="archivosSeleccionados['cedula_ultimo_grado_archivo']"
        class="archivo-elegido"
    >
        {{ archivosSeleccionados['cedula_ultimo_grado_archivo'] }}
    </small>

    <small v-if="!formacionBloqueada" class="ayuda-documento">PDF. Máximo 5 MB.</small>
<small v-if="erroresArchivo.cedula_ultimo_grado_archivo" class="error-documento" role="alert">{{ erroresArchivo.cedula_ultimo_grado_archivo }}</small>
</div>
                <!-- NÚMERO DE CÉDULA PROFESIONAL (último grado) -->
                <div class="campo campo-documento cedula-profesional">
                    <label for="cedula_ultimo_grado_numero">Número de cédula profesional <span v-if="!formacionBloqueada" class="campo-obligatorio">*</span></label>
                    <template v-if="!formacionBloqueada">
                        <input id="cedula_ultimo_grado_numero" name="cedula_ultimo_grado_numero" v-model="cedulaUltimo" type="text" class="ug-manual"
                               maxlength="20" required autocomplete="off" pattern="[A-Za-z0-9]+" :readonly="cedulaUltimoProtegida"
                               @input="mensajeCedula($event, 'ultimo')" @invalid="mensajeCedula($event, 'ultimo')" @blur="limpiarCedula('ultimo')">
                        <small v-if="cedulaUltimoProtegida" class="ug-aviso">Número ya registrado; no puede modificarse en este trámite.</small>
                    </template>
                    <p v-else :id="'cedula_ultimo_grado_numero'" class="valor-academico">{{ f.cedula_ultimo_grado_numero_guardado || 'No registrado' }}</p>
                </div>
		</div>
                </template>
            </section>
        </div>

        <InstitucionProcedencia
            :institucion-guardada="institucionGuardada"
            :numero-inicial="numeroAfiliacion"
            :url="urlInstitucion"
            :bloqueada="formacionBloqueada"
        />
    </div>
</template>


<style scoped>
.campo-titulo-origen-otro {
    width: 80%;
    max-width: 360px;
    margin: 16px auto 0;
    padding: 12px;
    background: #eef6ff;
    border-radius: 8px;
    box-sizing: border-box;
}

.campo-titulo-origen-otro label {
    display: block;
    margin-bottom: 10px;
    font-weight: 600;
    color: #202020;
}

.campo-titulo-origen-otro input {
    display: block;
    width: 100%;
    min-height: 38px;
    padding: 9px 12px;
    background: #ffffff;
    border: 1px solid #777777;
    border-radius: 6px;
    box-sizing: border-box;
    color: #202020;
}

.campo-titulo-origen-otro input:focus {
    outline: 2px solid #2563eb;
    outline-offset: 1px;
    border-color: #2563eb;
}

.campo-titulo-origen-otro input:disabled {
    background: #f1f1f1;
    cursor: not-allowed;
}

.campo-obligatorio {
    color: #c62828;
}

@media (max-width: 768px) {
    .campo-titulo-origen-otro {
        width: 100%;
        max-width: 100%;
    }
}


/* ANFECA: dos visualizaciones del título de origen */

/* Otras áreas: un campo de ancho completo */
.fila-titulos-origen {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    align-items: end;
    margin-bottom: 8px;
}

/* Disciplinas vinculadas + Otro: dos campos */
.fila-titulos-origen--doble {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.fila-titulos-origen .campo-selector-origen,
.fila-titulos-origen .campo-titulo-origen-otro {
    width: 100%;
    max-width: none;
    min-width: 0;
    margin: 0;
    padding: 0;
    background: transparent;
    box-sizing: border-box;
}

.fila-titulos-origen .campo-selector-origen label,
.fila-titulos-origen .campo-titulo-origen-otro label {
    display: block;
    margin: 0 0 4px;
    text-align: center;
    line-height: 1.25;
}

.fila-titulos-origen .campo-selector-origen select,
.fila-titulos-origen .campo-titulo-origen-otro input {
    display: block;
    width: 100%;
    max-width: none;
    min-height: 38px;
    box-sizing: border-box;
}

@media (max-width: 768px) {
    .fila-titulos-origen--doble {
        grid-template-columns: 1fr;
    }
}


/* Alinear etiquetas de Último Grado de Estudios */
.fila-ultimo-grado.fila-titulos-origen--doble {
    align-items: stretch;
}

.fila-ultimo-grado .campo-selector-origen,
.fila-ultimo-grado .campo-titulo-origen-otro {
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
}

.fila-ultimo-grado .campo-selector-origen label,
.fila-ultimo-grado .campo-titulo-origen-otro label {
    min-height: 36px;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    text-align: center;
    margin-bottom: 4px;
}

.fila-ultimo-grado .campo-selector-origen select,
.fila-ultimo-grado .campo-titulo-origen-otro input {
    height: 38px;
    min-height: 38px;
}





/* Ajuste rápido: mostrar títulos completos */
#titulo_origen,
#titulo_ultimo_grado {
    white-space: normal;
}

.ug-catalogo .campo-busqueda input,
.ug-catalogo input,
.ug-catalogo .selector-busqueda__input,
.ug-catalogo .selector-busqueda__control {
    white-space: normal !important;
    overflow: visible !important;
    text-overflow: clip !important;
}

.ug-catalogo .selector-busqueda__opcion,
.ug-catalogo .selector-busqueda__menu li,
.ug-catalogo .selector-busqueda__menu-item {
    white-space: normal !important;
    line-height: 1.25 !important;
}
</style>

<style>
/* Último grado con catálogo de posgrados (estándar de catálogos extensos). Sin efecto con la bandera desactivada. */
#vue-formacion-academica .aviso-catalogo-posgrados { margin: -10px 0 12px; padding: 6px 10px; font-size: 12px; text-align: center;
    color: #7a4b00; background: #fff8e6; border: 1px solid #f0d9a8; border-radius: 6px; }
#vue-formacion-academica .ug-catalogo { display: flex; flex-direction: column; gap: 10px; margin-bottom: 10px; }
#vue-formacion-academica .ug-fila-nivel-area { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; align-items: end; }
#vue-formacion-academica .ug-campo, #vue-formacion-academica .ug-fila-titulo { min-width: 0; margin: 0; padding: 0; }
#vue-formacion-academica .ug-campo label { display: block; margin: 0 0 4px; text-align: center; line-height: 1.25; }
#vue-formacion-academica .ug-catalogo select { width: 100%; max-width: none; height: 34px; min-height: 32px; margin: 0; padding: 0 10px;
    border: 1px solid #888; border-radius: 4px; background: #fff; box-sizing: border-box; }
#vue-formacion-academica .ug-catalogo select:disabled { background: #eee; }
#vue-formacion-academica .ug-encabezado-titulo { position: relative; display: flex; justify-content: center; align-items: flex-end; margin: 0 0 4px; min-height: 17px; }
#vue-formacion-academica .ug-encabezado-titulo label { margin: 0; text-align: center; line-height: 1.25; }
#vue-formacion-academica .ug-enlace { position: absolute; right: 0; bottom: 0; padding: 0; border: 0; background: none;
    color: #bd2434; font: inherit; font-size: 12px; text-decoration: underline; cursor: pointer; }
#vue-formacion-academica .ug-manual { display: block; width: 100%; height: 46px; padding: 4px 10px; box-sizing: border-box;
    border: 1px solid #777; border-radius: 6px; background: #fff; color: #202020; }
#vue-formacion-academica .ug-manual:focus { outline: 2px solid #2563eb; outline-offset: 1px; border-color: #2563eb; }
#vue-formacion-academica .ug-manual:disabled { background: #f1f1f1; cursor: not-allowed; }
/* OBS-106-018: título · cédula · número de cédula en una sola fila; etiqueta y valor centrados. */
#vue-formacion-academica .cedula-profesional { text-align: center; min-width: 0; }
#vue-formacion-academica .cedula-profesional label { display: block; margin: 0 0 4px; text-align: center; line-height: 1.25; }
#vue-formacion-academica .cedula-profesional .ug-manual { text-align: center; height: 34px; }
#vue-formacion-academica .cedula-profesional .ug-manual:read-only { background: #f1f1f1; }
#vue-formacion-academica .cedula-profesional .valor-academico { text-align: center; }
#vue-formacion-academica .ug-error { display: block; margin-top: 4px; color: #c62828; font-size: 12px; }
#vue-formacion-academica .ug-aviso { display: block; margin-top: 4px; color: #7a4b00; font-size: 12px; }
@media (max-width: 480px) {
    #vue-formacion-academica .ug-fila-nivel-area { grid-template-columns: 1fr; gap: 8px; }
}
</style>

<style>
/* Formación de origen con catálogo de licenciaturas y declaración de posgrado (sin campos nuevos salvo la casilla). */
#vue-formacion-academica .ug-declaracion { margin: 0 0 10px; }
#vue-formacion-academica .ug-casilla { display: flex; align-items: center; justify-content: center; gap: 8px; margin: 0; font-weight: 600; cursor: pointer; }
#vue-formacion-academica .ug-casilla input { width: 16px; height: 16px; margin: 0; accent-color: #9e1b32; }
#vue-formacion-academica .ug-solo-licenciatura { margin-top: 8px; padding: 8px 10px; border: 1px solid #d8e6dc; border-radius: 6px;
    background: #f4faf6; color: #326b48; font-size: 12.5px; line-height: 1.35; text-align: center; }
#vue-formacion-academica .ug-solo-licenciatura p { margin: 0; }
#vue-formacion-academica .ug-solo-licenciatura.ug-requisito { border-color: #f0d9a8; background: #fff8e6; color: #7a4b00; }
#vue-formacion-academica .fila-titulos-origen .selector-buscable { width: 100%; }
</style>



<style>
/* OBS-022: nota homologada en licenciatura y posgrado (izquierda, discreta, azul grisáceo). */
#vue-formacion-academica .nota-titulo-coordinacion,
.nota-titulo-coordinacion {
    display: flex;
    align-self: stretch;
    justify-content: flex-start;
    width: 100%;
    box-sizing: border-box;
    align-items: center;
    gap: 5px;
    margin: 4px 0 0;
    text-align: left;
    font-size: 11.5px;
    line-height: 1.3;
    color: #50677a;
}

.nota-titulo-icono {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    width: 13px;
    height: 13px;
    border: 1px solid #7d93a5;
    border-radius: 50%;
    font-size: 9px;
    font-style: italic;
    font-weight: 700;
    font-family: Georgia, serif;
    color: #50677a;
}
</style>

<style>
#vue-formacion-academica .ficha-academica {
    padding: 14px;
}
#vue-formacion-academica .ficha-titulo .campo-selector-origen {
    align-items: stretch;
}
#vue-formacion-academica .ficha-titulo > label,
#vue-formacion-academica .ficha-titulo .campo-selector-origen > label {
    display: block;
    margin: 0 0 4px;
    text-align: left;
    line-height: 1.25;
}
#vue-formacion-academica .error-documento { display: block; margin-top: 2px; color: #b3261e; font-size: 12px; }
#vue-formacion-academica .enlace-catalogo {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-top: 6px;
    padding: 4px 2px;
    border: 0;
    background: transparent;
    color: #184c7c;
    font: inherit;
    font-weight: 600;
    text-decoration: underline;
    cursor: pointer;
}
#vue-formacion-academica .enlace-catalogo:hover { color: #0f3557; }
#vue-formacion-academica .enlace-catalogo:focus-visible { outline: 2px solid #184c7c; outline-offset: 2px; border-radius: 3px; }
#vue-formacion-academica .valor-academico {
    min-height: 36px;
    margin: 0;
    padding: 7px 9px;
    border: 1px solid #e3d6d6;
    border-radius: 6px;
    overflow-wrap: anywhere;
    background: #fbf9f9;
}
@media (min-width: 769px) {
    #vue-formacion-academica .columnas-formacion { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    #vue-formacion-academica .ug-declaracion { min-height: 29px; margin: 0; }
    #vue-formacion-academica .documentos-anfeca { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    #vue-formacion-academica .columnas-posgrado .ficha-academica {
        display: grid;
        grid-row: span 5;
        grid-template-rows: subgrid;
        row-gap: 8px;
    }
    #vue-formacion-academica .columnas-posgrado .ficha-academica > h2 { grid-row: 1; }
    #vue-formacion-academica .columnas-posgrado .ug-declaracion { grid-row: 2; }
    #vue-formacion-academica .columnas-posgrado .ug-catalogo { grid-row: 3; }
    #vue-formacion-academica .columnas-posgrado .ficha-titulo { grid-row: 4; }
    #vue-formacion-academica .columnas-posgrado .documentos-anfeca { grid-row: 5; align-content: start; }
}
</style>
