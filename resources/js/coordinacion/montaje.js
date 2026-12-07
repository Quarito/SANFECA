import { createApp } from 'vue';

/**
 * Montaje declarativo: Blade solo entrega un punto de montaje y datos iniciales serializados:
 *   <div data-vue="NombreComponente" data-props="{{ json_encode($datos) }}"></div>
 * Los datos se leen con JSON.parse (nunca v-html ni HTML del servidor); Laravel conserva reglas, validaciones y permisos.
 */
export function montarComponentes(registro) {
    document.querySelectorAll('[data-vue]').forEach((nodo) => {
        const componente = registro[nodo.dataset.vue];
        if (!componente || nodo.dataset.vueMontado) return;
        let props = {};
        try { props = JSON.parse(nodo.dataset.props || '{}'); } catch (e) { props = {}; }
        nodo.dataset.vueMontado = '1';
        createApp(componente, props).mount(nodo);
    });
}
