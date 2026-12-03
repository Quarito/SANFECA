/*
 * Buscador de estudios profesionales de la corrección académica (OBS-106-012).
 * Un solo campo: las coincidencias se muestran mientras se escribe (sin distinguir mayúsculas, minúsculas ni acentos),
 * filtradas por nivel y área, con el título vigente precargado y aviso cuando no hay resultados. Solo se puede elegir un
 * estudio real del catálogo institucional (ESTUDIO_PROFESIONAL) que entrega el servidor; no hay catálogos alternativos.
 */
const normalizar = (valor) => String(valor ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const LIMITE = 40;

function iniciar(formulario) {
    const catalogo = JSON.parse(formulario.dataset.catalogo || '{}');
    const papel = formulario.querySelector('[data-papel]');
    const nivel = formulario.querySelector('[data-nivel]');
    const area = formulario.querySelector('[data-area]');
    const entrada = formulario.querySelector('[data-busqueda]');
    const lista = formulario.querySelector('[data-resultados]');
    const estudio = formulario.querySelector('input[name="estudio"]');
    const estado = formulario.querySelector('[data-estado-busqueda]');
    const detalle = formulario.querySelector('[data-detalle-estudio]');
    const token = formulario.querySelector('input[name="token_estudio"]');
    if (!papel || !entrada || !lista || !estudio) return;

    let indice = -1;
    let visibles = [];

    const registros = () => catalogo[papel.value] || [];
    const actual = () => registros().find((e) => String(e.id) === String(catalogo[`${papel.value}_actual`]));

    function llenar(select, valores, etiquetaVacia) {
        select.replaceChildren();
        if (etiquetaVacia) select.add(new Option(etiquetaVacia, ''));
        valores.forEach((v) => select.add(new Option(v, v)));
    }

    // OBS-106-003: al elegir un estudio se recuperan automáticamente su nivel y su área (atributos del catálogo, no editables).
    function fijarFiltros(registro) {
        if (nivel.value !== registro.nivel) {
            nivel.value = registro.nivel;
            llenar(area, [...new Set(registros().filter((e) => e.nivel === registro.nivel).map((e) => e.area || 'Sin área asignada'))].sort(), 'Todas las áreas');
        }
        area.value = registro.area || 'Sin área asignada';
    }

    function elegir(registro) {
        fijarFiltros(registro);
        estudio.value = String(registro.id);
        entrada.value = registro.titulo;
        entrada.setCustomValidity('');
        cerrar();
        const esActual = String(registro.id) === String(catalogo[`${papel.value}_actual`]);
        if (detalle) detalle.textContent = esActual ? 'Título vigente del expediente.' : `Nivel: ${registro.nivel} · Área: ${registro.area || 'Sin área asignada'}`;
        formulario.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function cerrar() {
        lista.hidden = true;
        entrada.setAttribute('aria-expanded', 'false');
        entrada.removeAttribute('aria-activedescendant');
        indice = -1;
    }

    function pintar() {
        const texto = normalizar(entrada.value);
        const nivelActual = nivel.value;
        visibles = registros()
            .filter((e) => !nivelActual || e.nivel === nivelActual)
            .filter((e) => !area.value || (e.area || 'Sin área asignada') === area.value)
            .filter((e) => texto === '' || normalizar(e.titulo).includes(texto));
        lista.replaceChildren();
        visibles.slice(0, LIMITE).forEach((registro, posicion) => {
            const opcion = document.createElement('li');
            opcion.id = `${lista.id}-${posicion}`;
            opcion.setAttribute('role', 'option');
            opcion.textContent = registro.titulo;
            opcion.addEventListener('mousedown', (evento) => { evento.preventDefault(); elegir(registro); });
            lista.append(opcion);
        });
        if (visibles.length === 0) {
            const vacio = document.createElement('li');
            vacio.className = 'sin-resultados';
            vacio.setAttribute('role', 'status');
            vacio.textContent = 'No hay estudios que coincidan con la búsqueda, el nivel y el área seleccionados.';
            lista.append(vacio);
        }
        if (estado) estado.textContent = visibles.length > LIMITE ? `Se muestran ${LIMITE} de ${visibles.length} coincidencias; escriba más para acotar.` : '';
        lista.hidden = false;
        entrada.setAttribute('aria-expanded', 'true');
    }

    function cargarNiveles() {
        if (token) token.value = catalogo[`token_${papel.value}`] || '';
        llenar(nivel, [...new Set(registros().map((e) => e.nivel))]);
        cargarAreas();
    }

    function cargarAreas() {
        llenar(area, [...new Set(registros().filter((e) => !nivel.value || e.nivel === nivel.value).map((e) => e.area || 'Sin área asignada'))].sort(), 'Todas las áreas');
        precargar();
    }

    function precargar() {
        const vigente = actual();
        estudio.value = '';
        entrada.value = '';
        if (detalle) detalle.textContent = '';
        if (vigente) {
            nivel.value = vigente.nivel;
            area.value = '';
            elegir(vigente);
            formulario.dataset.sinCambioEstudio = '1';
        }
        cerrar();
    }

    papel.addEventListener('change', cargarNiveles);
    nivel.addEventListener('change', () => { cargarAreas(); });
    area.addEventListener('change', () => { entrada.focus(); pintar(); });
    entrada.addEventListener('focus', pintar);
    entrada.addEventListener('blur', () => { cerrar(); if (!estudio.value) entrada.setCustomValidity('Seleccione un título de la lista de estudios del catálogo.'); });
    entrada.addEventListener('input', () => {
        estudio.value = '';
        delete formulario.dataset.sinCambioEstudio;
        entrada.setCustomValidity('Seleccione un título de la lista de estudios del catálogo.');
        if (detalle) detalle.textContent = '';
        pintar();
    });
    entrada.addEventListener('keydown', (evento) => {
        const opciones = Array.from(lista.querySelectorAll('[role="option"]'));
        if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
            evento.preventDefault();
            if (lista.hidden) pintar();
            indice = (indice + (evento.key === 'ArrowDown' ? 1 : -1) + opciones.length) % Math.max(opciones.length, 1);
            opciones.forEach((o, i) => o.setAttribute('aria-selected', String(i === indice)));
            if (opciones[indice]) entrada.setAttribute('aria-activedescendant', opciones[indice].id);
        } else if (evento.key === 'Enter' && !lista.hidden && indice >= 0 && visibles[indice]) {
            evento.preventDefault();
            elegir(visibles[indice]);
        } else if (evento.key === 'Escape' && !lista.hidden) {
            evento.stopPropagation();
            cerrar();
        }
    });
    formulario.addEventListener('panel:reiniciar', cargarNiveles);
    cargarNiveles();
}

export function iniciarBuscadorEstudios() {
    document.querySelectorAll('form[data-correccion-estudio]').forEach(iniciar);
}
