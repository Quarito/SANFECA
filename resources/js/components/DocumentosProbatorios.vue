<script setup>
import { ref } from 'vue';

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
    // OBS-024: el Link de evidencias solo aplica a la certificación por primera vez (lo decide el servidor).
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

function seleccionarArchivo(event, campo) {
    archivos.value[campo] = event.target.files?.[0] ?? null;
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
                            accept=".pdf,.jpg,.jpeg,.png"
                            :required="!documento(campo).disponible"
                            @change="seleccionarArchivo($event, campo)"
                        >

                        <small v-if="!documentosBloqueados" class="ayuda-documento">PDF, JPG o PNG. Máximo 5 MB.</small>

                        <small
                            v-if="archivos[campo]"
                            class="archivo-elegido"
                        >
                            {{ archivos[campo].name }}
                        </small>
                    </div>

                </div>

                <!-- COLUMNA DERECHA: LINK (solo primera vez, OBS-024) -->
                <div v-if="pideLink" class="grupo-link">
                    <label for="link_probatorio">Link</label>

                    <input
                        id="link_probatorio"
                        v-model="link"
                        name="link"
                        type="url"
                        placeholder="https://ejemplo.com"
                        maxlength="2048"
                        :readonly="documentosBloqueados"
                        :required="!documentosBloqueados"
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
