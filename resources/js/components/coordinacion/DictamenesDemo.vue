<script setup>
import {computed,nextTick,ref} from 'vue';
const props=defineProps({filas:{type:Array,required:true}});
const filtro=ref(''); const seleccionado=ref(null); const visor=ref(null);
function ver(f){seleccionado.value=f;nextTick(()=>{visor.value?.scrollIntoView?.({behavior:'smooth',block:'start'});visor.value?.focus?.({preventScroll:true});});}
const visibles=computed(()=>props.filas.filter(f=>!filtro.value||f.resultado===filtro.value));
const estados=['Favorable','No favorable','Improcedencia'];
function filtrar(valor){filtro.value=valor;seleccionado.value=null;}
</script>
<template>
<section class="dic-demo">
<header><h1>Dictámenes de certificación académica</h1><p>Consulta de formatos y vista previa documental.</p></header>
<p class="dic-aviso" role="status">Demostración con datos ficticios. No genera resoluciones oficiales ni modifica expedientes.</p>
<div class="dic-tarjetas"><button type="button" v-for="estado in estados" :key="estado" @click="filtrar(estado)" :aria-pressed="filtro===estado"><span>{{estado}}</span><strong>{{filas.filter(f=>f.resultado===estado).length}}</strong></button></div>
<section v-if="seleccionado" ref="visor" tabindex="-1" class="dic-panel dic-visor" aria-label="Vista previa del dictamen"><div class="dic-barra"><h2>Vista previa — {{seleccionado.id}}</h2><button type="button" @click="seleccionado=null">Cerrar</button></div><iframe :key="seleccionado.id" :src="seleccionado.url" :title="'Muestra '+seleccionado.id"></iframe><p><a :href="seleccionado.url" target="_blank" rel="noopener noreferrer">Abrir muestra en otra pestaña</a></p></section>
<div class="dic-panel"><h2>Formatos disponibles</h2><label>Resultado <select v-model="filtro" @change="seleccionado=null"><option value="">Todos</option><option v-for="e in estados" :key="e">{{e}}</option></select></label>
<div class="dic-tabla"><table><thead><tr><th>Formato</th><th>Modalidad</th><th>Resultado</th><th>Puntuación de prueba</th><th>Acción</th></tr></thead><tbody><tr v-for="f in visibles" :key="f.id"><td>{{f.id}}</td><td>{{f.modalidad}}</td><td>{{f.resultado}}</td><td>{{f.puntos??'No aplica'}}</td><td><button type="button" @click="ver(f)">Ver PDF</button></td></tr></tbody></table></div>
</div>

<button type="button" disabled>Emitir dictamen</button><p>Emisión bloqueada hasta autorización institucional del modelo de datos.</p>
</section>
</template>
<style scoped>
.dic-demo{color:#333;max-width:1250px;margin:auto}.dic-demo h1{color:#b00020;font-size:1.35rem}.dic-demo h2{font-size:1.05rem}.dic-aviso{background:#fff8e1;border:1px solid #dfc98a;padding:12px;border-radius:4px}.dic-tarjetas{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:16px 0}.dic-tarjetas button{background:white;border:1px solid #ddd;text-align:left;display:grid;gap:6px;padding:14px}.dic-tarjetas strong{font-size:1.6rem;color:#a50021}.dic-tarjetas button[aria-pressed=true]{border-color:#a50021}.dic-panel{border:1px solid #ddd;padding:16px;background:white;border-radius:5px;margin:12px 0}.dic-tabla{overflow-x:auto;margin-top:12px}.dic-tabla table{width:100%;border-collapse:collapse;min-width:620px;font-size:13px}.dic-tabla th,.dic-tabla td{padding:12px;border-bottom:1px solid #ddd;text-align:left}.dic-demo button,.dic-demo select{padding:8px 12px;border:1px solid #bbb;border-radius:4px;background:white;color:#333;cursor:pointer}.dic-demo button:disabled{opacity:.55;cursor:not-allowed}.dic-barra{display:flex;justify-content:space-between;align-items:center;gap:12px}.dic-visor{scroll-margin-top:12px}.dic-demo iframe{width:100%;height:calc(100vh - 170px);min-height:520px;border:1px solid #ddd;margin-top:8px}.dic-demo a{color:#a50021}
</style>
