<?php

/*
| Material institucional de confianza para la activación del Admin técnico (Fase 18 · INC-01).
|
| Viaja DENTRO de `config/` porque el despliegue institucional (`despliega-app`) no conserva directorios adicionales en la raíz de Laravel
| (`autorizacion_admin/`, `config/institucional/`). En el repositorio ambos valores están VACÍOS: la autorización real y la llave pública se
| incorporan fuera de Git al empaquetar (`scripts/operacion/paquete/incorporar_autorizacion.php`). Nunca se incluye la llave privada.
|
|   llave_publica_b64        llave pública institucional (PEM) en Base64
|   autorizacion_inicial_b64 documento firmado {payload, firma} (JSON) en Base64
*/
return [
    'invitaciones_b64' => '',
    'llave_publica_b64' => '',
    'autorizacion_inicial_b64' => '',
    'politica_alta_b64' => '',
    // ANFECA 1.1.1 · lista JSON (Base64) de autorizaciones INDIVIDUALES de recuperación de cuentas administrativas existentes, firmadas fuera de línea con la raíz institucional.
    'recuperaciones_cuenta_b64' => '',
];
