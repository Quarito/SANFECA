import { createApp, h, shallowRef } from 'vue';
import VisorDocumento from './components/VisorDocumento.vue';

export function montarVisorSolicitante() {
    const documento = shallowRef(null);
    const contenedor = document.createElement('div');
    document.body.append(contenedor);
    createApp({
        setup: () => () => h(VisorDocumento, {
            abierto: documento.value !== null,
            url: documento.value?.url,
            titulo: documento.value?.titulo,
            zoomImagen: true,
            onCerrar: () => { documento.value = null; },
        }),
    }).mount(contenedor);

    document.addEventListener('click', (evento) => {
        const boton = evento.target.closest('button[data-visor-solicitante]');
        if (!boton?.dataset.visorSolicitante) return;
        documento.value = { url: boton.dataset.visorSolicitante, titulo: boton.dataset.visorTitulo };
    });
}
