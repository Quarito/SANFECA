import { ref } from 'vue';

/** Mensaje en español para un resultado HTTP fallido (mismas reglas que panelEdicion.js). */
export function mensajeDeErrores(datos, estado) {
    const detalle = Object.values(datos?.errors || {}).flat().join(' ');
    if (estado >= 500) {
        return 'No fue posible confirmar el resultado de la operación. Actualice la página y compruebe el estado del registro antes de repetirla. Si persiste, informe a la administración del sistema.';
    }
    return detalle || datos?.message
        || (estado === 409 ? 'El registro cambió o no admite esta operación. Actualice la página e inténtelo de nuevo.'
            : estado === 419 ? 'La página expiró. Actualice e inténtelo de nuevo.'
                : estado === 403 ? 'No cuenta con permiso para esta operación.'
                    : 'No fue posible completar la operación. Revise los datos e inténtelo de nuevo.');
}

export const tokenCsrf = () => document.querySelector('meta[name="csrf-token"]')?.content
    ?? document.querySelector('input[name="_token"]')?.value ?? '';

/**
 * Envío administrativo con fetch: FormData o JSON, CSRF, un envío a la vez y botón siempre recuperable.
 * Laravel conserva validación definitiva, autorización y transacciones.
 */
export function useEnvioAdministrativo() {
    const ocupado = ref(false);
    const mensaje = ref('');
    const estado = ref('');   // '', 'exito', 'error'

    async function enviar(url, cuerpo, { metodo = 'POST', sinSeguir = false } = {}) {
        if (ocupado.value) return null;
        ocupado.value = true; mensaje.value = ''; estado.value = '';
        try {
            const esFormData = cuerpo instanceof FormData;
            const respuesta = await fetch(url, {
                method: metodo,
                // sinSeguir: la operación termina con una redirección (PRG); no se sigue para no consumir el aviso (flash) del servidor.
                redirect: sinSeguir ? 'manual' : 'follow',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': tokenCsrf(),
                    ...(esFormData ? {} : { 'Content-Type': 'application/json' }),
                },
                body: esFormData ? cuerpo : JSON.stringify(cuerpo),
            });
            if (sinSeguir && respuesta.type === 'opaqueredirect') {
                estado.value = 'exito';
                return { ok: true, estado: 302, datos: {} };
            }
            const datos = await respuesta.json().catch(() => ({}));
            if (!respuesta.ok) {
                estado.value = 'error';
                mensaje.value = mensajeDeErrores(datos, respuesta.status);
                return { ok: false, estado: respuesta.status, datos };
            }
            estado.value = 'exito';
            return { ok: true, estado: respuesta.status, datos };
        } catch (e) {
            estado.value = 'error';
            mensaje.value = 'No fue posible confirmar la respuesta del servidor. Verifique su conexión y el estado del registro antes de repetir la operación.';
            return { ok: false, estado: 0, datos: {} };
        } finally {
            ocupado.value = false;
        }
    }

    return { ocupado, mensaje, estado, enviar };
}
