<script setup>
import { ref } from 'vue';
import { validarPdf } from '../utilidades/archivoPdf.js';

const props = defineProps({
    academicos: {
        type: Object,
        default: () => ({})
    },
    nuevos: {
        type: Object,
        default: () => ({})
    },
    linkInicial: {
        type: String,
        default: ''
    },
    // ART14_VUE_97186
    esArticulo14: {
        type: Boolean,
        default: false
    },
    documentosBloqueados: {
        type: Boolean,
        default: false
    },
    // Solo llega con valor en refrendos por artículo 14 (lo decide el servidor).
    formatoArticulo14Url: {
        type: String,
        default: ''
    },
    // OBS-024: el Link aplica a primera vez y refrendo normal (lo decide el servidor).
    soloLigaPendiente: {
        type: Boolean,
        default: false
    },
    pideLink: {
        type: Boolean,
        default: false
    }
});

const esArticulo14 = props.esArticulo14;

const link = ref(props.linkInicial);

// OBS-023: la lista y su orden provienen del servidor (documentos ordinarios y los del inciso seleccionado).
const probatorios = Object.keys(props.nuevos);

const archivos = ref(Object.fromEntries(probatorios.map((campo) => [campo, null])));

function documento(campo) {
    return props.nuevos[campo] ?? {};
}

const erroresArchivo = ref({});

// H-027: solo PDF de máximo 5 MB. Un archivo rechazado se descarta; el documento ya guardado se conserva.
function seleccionarArchivo(event, campo) {
    const archivo = event.target.files?.[0] ?? null;
    const error = validarPdf(archivo);
    erroresArchivo.value[campo] = error;
    if (error) {
        event.target.value = '';
    }
    archivos.value[campo] = error ? null : archivo;
}
</script>

<template>
    <div
        class="documentos-vue documentos-anfeca"
        :class="{ 'documentos-refrendo-articulo': esArticulo14, 'documentos-sin-link': !pideLink }"
    >

        <section class="seccion-documentos">

            <div
                v-if="formatoArticulo14Url"
                class="formato-articulo-14 anfeca-aviso anfeca-aviso--info"
                role="note"
            >
                <p class="formato-articulo-14-texto">
                    Descargue el formato de solicitud de refrendo por artículo 14 y complételo conforme a las indicaciones correspondientes.
                </p>
                <a
                    :href="formatoArticulo14Url"
                    class="formato-articulo-14-enlace"
                >
                    Descargar solicitud de refrendo por artículo 14 (Word)
                </a>
            </div>



            <div class="probatorios-contenido">

                <!-- COLUMNA IZQUIERDA: DOCUMENTOS -->
                <div class="lista-documentos">

                    <div
                        v-for="campo in probatorios"
                        :key="campo"
                        class="fila-documento campo-documento"
                    >
                        <span
                            class="icono-documento"
                            aria-hidden="true"
                        >
                            📄
                        </span>

                        <span class="nombre-documento">
                            {{ documento(campo).nombre }}
                        </span>

                        <div class="acciones-documento">
                            <button
                                v-if="documento(campo).disponible"
                                type="button"
                                :data-visor-solicitante="documento(campo).url"
                                :data-visor-titulo="documento(campo).nombre"
                                class="accion-documento"
                            >
                                Ver
                            </button>

                            <label
                                v-if="!documentosBloqueados"
                                :for="campo"
                                class="accion-documento"
                            >
                                {{ documento(campo).disponible
                                    ? 'Actualizar'
                                    : 'Añadir' }}
                            </label>
                        </div>

                        <input
                            v-if="!documentosBloqueados"
                            :id="campo"
                            class="archivo-oculto"
                            type="file"
                            :name="campo"
                            accept=".pdf,application/pdf"
                            :required="!documento(campo).disponible"
                            @change="seleccionarArchivo($event, campo)"
                        >

                        <small v-if="!documentosBloqueados" class="ayuda-documento">PDF. Máximo 5 MB.</small>
                        <small v-if="erroresArchivo[campo]" class="error-documento" role="alert" style="display:block;color:#b3261e;font-size:12px">{{ erroresArchivo[campo] }}</small>

                        <small
                            v-if="archivos[campo]"
                            class="archivo-elegido"
                        >
                            {{ archivos[campo].name }}
                        </small>
                    </div>

                </div>

                <!-- COLUMNA DERECHA: LINK (primera vez y refrendo normal) -->
                <div v-if="pideLink" class="grupo-link">
                    <label for="link_probatorio">Link</label>

                    <input
                        id="link_probatorio"
                        v-model="link"
                        name="link"
                        type="url"
                        placeholder="https://ejemplo.com"
                        maxlength="300"
                        :readonly="documentosBloqueados && !soloLigaPendiente"
                        :required="!documentosBloqueados || soloLigaPendiente"
                    >
                </div>

            </div>

        </section>
    </div>
</template>

<style scoped>
/* OBS-024: distribución sin Link en public/css/documentos-probatorios.css (documentos-sin-link). */
/* Aspecto homologado: public/css/anfeca-avisos.css (anfeca-aviso--info). */
.formato-articulo-14 {
    margin: 0 0 16px;
    font-size: 13px;
}

.formato-articulo-14-texto {
    margin: 0 0 8px;
    color: #333333;
}

.formato-articulo-14-enlace {
    display: inline-block;
    color: #980d22;
    font-weight: 600;
    text-decoration: underline;
}
</style>
