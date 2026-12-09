<script setup>
/* F17-02 · Inicio del módulo técnico: indicadores generales (solo lectura). */
import { computed } from 'vue';

const props = defineProps({ indicadores: { type: Object, required: true } });
const totalUsuarios = computed(() => props.indicadores.usuarios.reduce((s, u) => s + u.cuentas, 0));
const etiquetas = { BO: 'En borrador', EN: 'Enviadas', CO: 'Completadas', SIN_SOLICITUD: 'Sin solicitud' };
const zonas = computed(() => Object.entries(props.indicadores.solicitudes_por_zona));
</script>

<template>
    <section class="adm" aria-labelledby="adm-titulo">
        <h1 id="adm-titulo">Administración técnica</h1>
        <p class="adm-nota">Indicadores generales del sistema. Información técnica de solo lectura, sin datos personales.</p>
        <div class="adm-tarjetas">
            <article class="adm-tarjeta"><span>Usuarios registrados</span><strong data-ind="usuarios">{{ totalUsuarios }}</strong></article>
            <article v-for="(n, k) in indicadores.solicitudes_por_estado" :key="k" class="adm-tarjeta"><span>{{ etiquetas[k] }}</span><strong :data-ind="'estado-' + k">{{ n }}</strong></article>
            <article class="adm-tarjeta" :class="{ alerta: indicadores.incidencias_por_gravedad.alta > 0 }"><span>Incidencias graves</span><strong data-ind="incidencias-alta">{{ indicadores.incidencias_por_gravedad.alta }}</strong>
                <small>{{ indicadores.incidencias_por_gravedad.media }} medias · {{ indicadores.incidencias_por_gravedad.baja }} bajas</small></article>
        </div>
        <div class="adm-columnas">
            <div class="adm-panel"><h2>Usuarios por perfil y estatus</h2>
                <table class="coord-tabla"><thead><tr><th>Perfil</th><th>Estatus</th><th class="numero">Cuentas</th></tr></thead>
                    <tbody><tr v-for="u in indicadores.usuarios" :key="u.rol + u.estatus"><td>{{ u.rol }}</td><td>{{ u.estatus }}</td><td class="numero">{{ u.cuentas }}</td></tr></tbody></table></div>
            <div class="adm-panel"><h2>Solicitudes por zona</h2>
                <table class="coord-tabla"><thead><tr><th>Zona</th><th class="numero">Registros</th></tr></thead>
                    <tbody><tr v-for="[z, n] in zonas" :key="z"><td>{{ z }}</td><td class="numero">{{ n }}</td></tr><tr v-if="!zonas.length"><td colspan="2">Sin registros.</td></tr></tbody></table></div>
            <div class="adm-panel"><h2>Estado operativo de los servicios</h2>
                <ul class="adm-servicios"><li v-for="s in indicadores.servicios" :key="s.etiqueta"><span class="coord-insignia" :class="'adm-' + s.estado">{{ s.estado === 'ok' ? 'Operativo' : s.estado === 'aviso' ? 'Con aviso' : 'Con error' }}</span> {{ s.etiqueta }}</li></ul></div>
        </div>
    </section>
</template>

<style scoped>
.adm h1 { font-size: 1.25rem; color: #8a1c2b; margin: 0 0 4px; }
.adm-nota { color: #555; font-size: 13px; margin: 0 0 12px; }
.adm-tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
.adm-tarjeta { background: #fff; border: 1px solid #e3d9da; border-radius: 6px; padding: 12px; display: grid; gap: 4px; }
.adm-tarjeta span { font-size: 12px; color: #555; } .adm-tarjeta strong { font-size: 1.6rem; color: #8a1c2b; } .adm-tarjeta small { color: #777; }
.adm-tarjeta.alerta { border-color: #e3a3ab; background: #fdecee; }
.adm-columnas { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; }
.adm-panel { background: #fff; border: 1px solid #e3d9da; border-radius: 6px; padding: 12px; } .adm-panel h2 { font-size: 1rem; margin: 0 0 8px; }
.adm-servicios { list-style: none; padding: 0; margin: 0; display: grid; gap: 6px; }
.adm-ok { background: #e8f5ea; color: #1e5a26; } .adm-aviso { background: #fff3d6; color: #946200; } .adm-error { background: #fdecee; color: #8a1c2b; }
</style>
