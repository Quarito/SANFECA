<script setup>
/* F17-02 · Diagnóstico y Estado del sistema: grupos de pares etiqueta/valor con su estado (solo lectura). */
defineProps({ titulo: { type: String, required: true }, datos: { type: Object, required: true } });
const texto = { ok: 'Correcto', aviso: 'Aviso', error: 'Error' };
</script>

<template>
    <section class="adm" :aria-label="titulo">
        <h1>{{ titulo }}</h1>
        <p class="adm-nota">Consulta técnica de solo lectura. No modifica datos ni configuración y no muestra contraseñas, hashes, tokens ni datos personales.</p>
        <div v-for="g in datos.grupos" :key="g.titulo" class="adm-grupo">
            <h2>{{ g.titulo }}</h2>
            <table class="coord-tabla">
                <thead><tr><th>Elemento</th><th>Valor</th><th>Estado</th></tr></thead>
                <tbody>
                    <tr v-for="f in g.filas" :key="f.etiqueta" :data-estado="f.estado">
                        <td>{{ f.etiqueta }}</td>
                        <td>{{ f.valor }}<small v-if="f.detalle" class="adm-detalle"> · {{ f.detalle }}</small></td>
                        <td><span class="coord-insignia" :class="'adm-' + f.estado">{{ texto[f.estado] || f.estado }}</span></td>
                    </tr>
                    <tr v-if="!g.filas.length"><td colspan="3">Sin elementos.</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</template>

<style scoped>
.adm h1 { font-size: 1.25rem; color: #8a1c2b; margin: 0 0 4px; } .adm-nota { color: #555; font-size: 13px; margin: 0 0 12px; }
.adm-grupo { background: #fff; border: 1px solid #e3d9da; border-radius: 6px; padding: 12px; margin-bottom: 12px; overflow-x: auto; } .adm-grupo h2 { font-size: 1rem; margin: 0 0 8px; }
.adm-detalle { color: #666; word-break: break-word; }
.adm-ok { background: #e8f5ea; color: #1e5a26; } .adm-aviso { background: #fff3d6; color: #946200; } .adm-error { background: #fdecee; color: #8a1c2b; }
</style>
