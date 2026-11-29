<script setup>
import { ref } from 'vue';

const props = defineProps({
    accion: {
        type: String,
        required: true
    },
    csrf: {
        type: String,
        required: true
    },
    urlRegresar: {
        type: String,
        required: true
    },
    urlContinuar: { type: String, default: '' },
    aceptadoInicialmente: { type: Boolean, default: false },
    aceptadoEn: { type: String, default: '' },
    soloConsulta: { type: Boolean, default: false },
    // H-026: texto del servidor (vigente, o el anterior para aceptaciones previas a su entrada en vigor).
    texto: { type: Object, default: null }
});

const aceptado = ref(props.aceptadoInicialmente);
</script>

<template>
    <section class="aceptacion-compromiso">
        <h3>Compromiso de entrega de documentación</h3>

        <template v-if="texto">
            <p v-for="parrafo in texto.parrafos" :key="parrafo" class="texto-compromiso">{{ parrafo }}</p>
            <p v-if="texto.fecha_limite" class="texto-compromiso fecha-limite-compromiso">
                La fecha límite de entrega de esta documentación será el <strong class="fecha-destacada">{{ texto.fecha_limite }}</strong>.
            </p>
        </template>
        <p v-else class="texto-compromiso">Para completar su solicitud, deberá entregar las fotografías y el comprobante de pago conforme a lo estipulado en la convocatoria.</p>

        <p v-if="aceptadoInicialmente" class="estado-compromiso" role="status">
            Compromiso aceptado<span v-if="aceptadoEn"> el {{ aceptadoEn }}</span>.
        </p>

        <div v-if="soloConsulta" class="acciones-compromiso">
            <a :href="urlContinuar" class="boton-aceptar">
                Regresar a Finalización
            </a>
        </div>

        <form v-else :action="accion" method="POST">
            <input
                type="hidden"
                name="_token"
                :value="csrf"
            >

            <label class="casilla-compromiso">
                <input
                    v-model="aceptado"
                    type="checkbox"
                    name="compromiso_aceptado"
                    value="1"
                    required
                >

                <span>
                    He leído la información y acepto el
                    compromiso de entregar la documentación indicada.
                </span>
            </label>

            <div class="acciones-compromiso">
                <a :href="urlRegresar" class="boton-regresar">
                    Anterior
                </a>

                <button
                    type="submit"
                    class="boton-aceptar"
                    :disabled="!aceptado"
                >
                    Aceptar y continuar
                </button>
            </div>
        </form>
    </section>
</template>

<style scoped>
.fecha-destacada { display: inline-block; padding: 1px 8px; border-radius: 4px; background: #fdecee; color: #7a1020; font-weight: 700; }
.aceptacion-compromiso {
    width: 100%;
    max-width: 680px;
    margin: 0 auto;
    padding: 24px;
    border: 1px solid #dddddd;
    border-radius: 8px;
    background: #ffffff;
    box-sizing: border-box;
}

.aceptacion-compromiso h3 {
    color: #980d22;
    font-size: 17px;
    text-align: center;
    margin: 0 0 20px;
}

.texto-compromiso {
    font-size: 14px;
    line-height: 1.7;
    color: #333333;
    margin-bottom: 25px;
}

.casilla-compromiso {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    font-size: 14px;
    line-height: 1.6;
    cursor: pointer;
}

.casilla-compromiso input {
    margin-top: 5px;
    accent-color: #980d22;
}

.acciones-compromiso {
    display: flex;
    justify-content: center;
    gap: 15px;
    margin-top: 30px;
    flex-wrap: wrap;
}

.boton-regresar,
.boton-aceptar {
    padding: 10px 18px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    text-align: center;
}

.boton-regresar {
    background: #eeeeee;
    color: #333333;
}

.boton-aceptar {
    background: #980d22;
    color: #ffffff;
    border: none;
    cursor: pointer;
}

.estado-compromiso {
    font-size: 13px;
    color: #1b5e20;
    background: #eef7ee;
    border-radius: 6px;
    padding: 8px 12px;
    margin-bottom: 20px;
}

.boton-aceptar:disabled {
    background: #aaaaaa;
    cursor: not-allowed;
}
</style>
