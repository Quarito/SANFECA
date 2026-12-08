# Fase 14 · Reconciliación del TAR recibido con GitHub

| Dato | Valor |
|---|---|
| Archivo | `certificacion_anfeca-1.0.6.tar.gz` (paquete operativo del 8097, 407 archivos, sin `vendor`, sin `tests`) |
| SHA-256 | `78927e5196cc9fe438ef2e2e024bf4fbd97e6df57dcc9f0bb0a105b36f34e514` |
| Tamaño | 4 664 847 bytes |
| Línea base GitHub | `integracion/anfeca-conciliacion-vue` @ `dc3952f` (1.0.6 entregada) |
| Rama de trabajo | `integracion/anfeca-fase14` |

NOTA: el nombre coincide con el de la 1.0.6 entregada, pero **el contenido no es idéntico**: lo recibido es el 8097 desplegado con ajustes posteriores (fechas 2026-12-07 19:27–23:07).

## Resultado del comparativo (SHA-256 por archivo)
- 312 archivos del TAR idénticos a la rama 1.0.6.
- 33 archivos distintos (ver `ARCHIVOS_RECUPERADOS_DEL_TAR.txt`): mejoras locales del 8097 aún no documentadas en GitHub.
- 62 archivos solo en el TAR: 56 son artefactos compilados antiguos de `public/build/assets` (se regeneran con Vite, no se versionan); 2 son `public/js/coordinacion-*.js` (recuperados de la 8097 y ya portados a Vue en 1.0.6; sin referencias → no se reincorporan); 2 son componentes Vue nuevos (**recuperados**): `SelectorPdfAdministrativo.vue`, `ExpedienteLigasEvidencias.vue`; 2 manifiestos de build.
- Archivo distinto no recuperado: `.gitignore` (la 1.0.6 añade `/node_modules`).

## Mejoras del 8097 identificadas (recuperadas)
- COORD-07: acceso no autorizado a Coordinación cierra la sesión y redirige a login con mensaje (middleware).
- ACU-04: revisión de formato del acuse (`FORMATO_VIGENTE = ANFECA-ACU-2027-R02`) y reescritura de `GeneradorAcuse`.
- Recepción física parcial (fotografías y pago original de forma independiente) con mensajes diferenciados.
- Certificados/seguimiento de certificaciones, sustitución documental con selector PDF común, ligas de evidencia en el expediente, ajustes CSS/Vue de coordinación y de formación académica.

## Excluidos
`.env`, credenciales, documentos privados, acuses, datos personales, respaldos, SQL, caches, el TAR (no se versiona).
