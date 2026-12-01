
<script setup>
import { reactive } from 'vue';
import { usarCodigoPostal } from '../composables/codigoPostal.js';
import { normalizarCaptura, normalizarNombrePropio } from '../utilidades/nombrePropio.js';

const props = defineProps({
    datos: {
        type: Object,
        default: () => ({})
    },
    autenticado: {
        type: Boolean,
        default: false
    }
});

const campos = reactive({
    curp: props.datos.curp ?? '',
    rfc: props.datos.rfc ?? '',
    nombres: props.datos.nombres ?? '',
    apellido_paterno: props.datos.apellido_paterno ?? '',
    apellido_materno: props.datos.apellido_materno ?? '',
    genero: props.datos.genero ?? '',
    calle: props.datos.calle ?? '',
    numero_exterior: props.datos.numero_exterior ?? '',
    numero_interior: props.datos.numero_interior ?? '',
    codigo_postal: props.datos.codigo_postal ?? '',
    entidad_federativa: props.datos.entidad_federativa ?? '',
    colonia: props.datos.colonia ?? '',
    municipio: props.datos.municipio ?? '',
    correo_electronico: props.datos.correo_electronico ?? '',
    telefono_particular: props.datos.telefono_particular ?? '',
    telefono_celular: props.datos.telefono_celular ?? ''
});

// Catálogo SEPOMEX: el código postal determina entidad, alcaldía/municipio y colonias posibles.
const { colonias } = usarCodigoPostal(campos, () => document.getElementById('codigo_postal'), () => document.getElementById('colonia'));

// OBS-028: nombre(s) y apellidos en formato de nombre propio al salir del campo (sin interferir al escribir).
const NOMBRES = ['nombres', 'apellido_paterno', 'apellido_materno'];
function normalizarIdentificador(nombre, evento) {
    if (nombre === 'curp' || nombre === 'rfc') {
        const valor = evento.target.value.toUpperCase();
        campos[nombre] = valor;
        evento.target.value = valor;
    }
}

function alSalir(nombre) {
    if (nombre === 'curp' || nombre === 'rfc') {
        campos[nombre] = String(campos[nombre] ?? '').toUpperCase();
    }

    if (NOMBRES.includes(nombre) && !props.autenticado) {
        campos[nombre] = normalizarNombrePropio(campos[nombre]);
    }
}

const personales = [
    { name: 'curp', label: 'CURP', required: true, maxlength: 18 },
    { name: 'rfc', label: 'RFC (homoclave)', required: true, maxlength: 13 },
    { name: 'nombres', label: 'Nombre(s)', required: true },
    { name: 'apellido_paterno', label: 'Apellido Paterno', required: true },
    { name: 'apellido_materno', label: 'Apellido Materno' },
    { name: 'genero', label: 'Género', required: true, type: 'select' }
];


const domicilio = [
    { name: 'codigo_postal', label: 'Código Postal', required: true, maxlength: 5 },
    { name: 'entidad_federativa', label: 'Entidad Federativa', required: true },
    { name: 'municipio', label: 'Alcaldía/Municipio', required: true },
    { name: 'colonia', label: 'Colonia', required: true },
    { name: 'calle', label: 'Calle', required: true },
    { name: 'numero_exterior', label: 'Núm. Exterior', required: true },
    { name: 'numero_interior', label: 'Núm. Interior' }
];


const comunicacion = [
    { name: 'correo_electronico', label: 'Correo Electrónico', type: 'email', required: true },
{ name: 'telefono_particular', label: 'Teléfono Particular', type: 'tel' },
{ name: 'telefono_celular', label: 'Teléfono Celular', type: 'tel' }
];
</script>

<template>
    <div class="datos-vue">
        <div class="secciones-datos">
            <section class="seccion-datos">
                <h2>Datos Personales</h2>

                <div class="dos-columnas-datos">
                    <div
                        v-for="campo in personales"
                        :key="campo.name"
                        class="campo-datos"
                    >
                        <label :for="campo.name">
                            {{ campo.label }}{{ campo.required ? '*' : '' }}
                        </label>


                    <select
                        v-if="campo.type === 'select'"
                        :id="campo.name"
                        :name="campo.name"
                        v-model="campos[campo.name]"
                        :required="campo.required || false"
                    >
                        <option value="" disabled>Seleccione...</option>
                        <option value="Femenino">Femenino</option>
                        <option value="Masculino">Masculino</option>

                    </select>

                    <input
                        v-else
                        :id="campo.name"
                        :name="campo.name"
                        :type="campo.type || 'text'"
                        v-model="campos[campo.name]"
                        :maxlength="campo.maxlength"
                        :required="campo.required || false"
                        autocomplete="off"
                        @input="normalizarIdentificador(campo.name, $event)"
                        @blur="alSalir(campo.name)" 
                    >

                    </div>

                    <div v-if="!autenticado" class="campo-datos">
			<label for="password">Contraseña*</label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            minlength="12"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <div v-if="!autenticado" class="campo-datos">
                        <label for="password_confirmation">
                            Confirmación contraseña*
                        </label>
                        <input
			    id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            minlength="12"
                            autocomplete="new-password"
                            required
                        >
                    </div>
                </div>
            </section>

            <section class="seccion-datos">
                <h2>Domicilio</h2>

                <div class="dos-columnas-datos">
                    <div
                        v-for="campo in domicilio"
                        :key="campo.name"
                        class="campo-datos"
                    >
                        <label :for="campo.name">
                            {{ campo.label }}{{ campo.required ? '*' : '' }}
                        </label>

                        <input
                            :id="campo.name"
                            :name="campo.name"
                            v-model="campos[campo.name]"
                            :maxlength="campo.maxlength"
                            :required="campo.required || false"
                            :list="campo.name === 'colonia' ? 'colonias-codigo-postal' : undefined"
                            @blur="campo.name === 'calle' && (campos.calle = normalizarCaptura(campos.calle))"
                            type="text"
                        >
                    </div>
                    <datalist id="colonias-codigo-postal">
                        <option v-for="nombre in colonias" :key="nombre" :value="nombre"></option>
                    </datalist>
                </div>
            </section>

            <section class="seccion-datos">
                <h2>Comunicación</h2>

                <div class="dos-columnas-datos">
                    <div
                        v-for="campo in comunicacion"
                        :key="campo.name"
                        class="campo-datos"
                    >
                        <label :for="campo.name">
                            {{ campo.label }}{{ campo.required ? '*' : '' }}
                        </label>

                        <input
                            :id="campo.name"
                            :name="campo.name"
                            :type="campo.type || 'text'"
                            v-model="campos[campo.name]"
                            :required="campo.required || false"
                        >
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>



