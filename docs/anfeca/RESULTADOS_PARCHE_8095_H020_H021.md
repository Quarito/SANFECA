# Resultados · H-020 y H-021 (laboratorio, PHP 8.5.4, PostgreSQL 18.6, Chromium)

Todas las pruebas usaron datos ficticios en la base de laboratorio. No se probó en el servidor institucional.

## H-020 · `prueba_h020.py`: 11/11

1. Primera vez completa y enviada.
2. Tras cerrar sesión e ingresar, Certificación muestra desde PostgreSQL el folio, ANFECA, Primera vez, el personal y el área, en modo consulta.
3. En modo consulta no hay selector, consulta de certificado ni formulario de envío; solo queda Cerrar sesión.
4. Las seis etapas responden HTTP 200 al consultarse.
5. El folio y el acuse se conservan.
6. Formación conserva los estudios y la institución, y queda bloqueada.
7. Las peticiones directas para cambiar la certificación o consultar otro certificado responden 409.
8. Ningún intento (certificación, formación, documentos, compromiso o envío) modifica la solicitud, sus eventos, documentos ni estudios, ni consume folios.
9. Un refrendo enviado muestra el tipo de trámite y el certificado histórico vinculado.
10. Un borrador recupera su selección al volver a ingresar.
11. Continuar un borrador no crea otra solicitud.

## Regresión H-013 a H-019 · `prueba_h013_h019.py`: 54/54

Incluye las etapas de Chromium y PDF.js.

## H-021 · `medir_h021`, Chromium al 100 % de zoom

Se midió a 1366×768, 1440×900, 1536×864 y 1920×1080, usando la altura útil descontando las barras del navegador.

- **Etapas evaluadas:** Mis datos, Certificación (consulta), Formación, Documentos, Compromiso, Finalización (expediente enviado) y Registro.
- **Resultado:** sin desbordamiento vertical ni horizontal, el pie queda al fondo y no se superpone a los botones. Las capturas están en `capturas/`.

## Pendientes H-021, no incluidos por la ventana de tiempo

- Login y Recuperación de contraseña conservan su estructura propia; el pie de Login no queda al fondo.
- No se hizo la compactación fina de cada etapa (puntos E a K): alturas de tarjetas, separaciones y bloque de autorización.
- Faltan las pruebas en modo captura (borrador) en las cuatro resoluciones y la comparación visual antes/después de cada etapa.
