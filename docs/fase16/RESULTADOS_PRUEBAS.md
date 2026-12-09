# Fase 16 · Resultados de pruebas (candidato 1.0.8-rc3-qa)

Entorno **de laboratorio** (PHP 8.3.6, PostgreSQL 16.15, Chromium/Playwright, datos ficticios) salvo donde se indica «institucional».
**Pruebas institucionales aportadas por el responsable (no repetidas aquí):** Laravel 13.42.0, PHP CLI 8.5.12, Node 24.22.1, npm 11.19.1, Vite 8.3.5, 12/12 controles del generador PDF, seis PDF generados y revisados, 13/13 recursos Vite por HTTP e integridad, dos rutas protegidas, acuses intactos, login HTTP 200, PostgreSQL sin modificaciones.
**Pruebas propias de laboratorio (REAL = aplicación y PostgreSQL de laboratorio; SIMULADA = fallo inyectado; ESTÁTICA = inspección):**

## Regresión PHP completa con `ANFECA_ETAPAS_JSON=false` y `=true` (repositorio)
| Bloque | Tipo | Resultado (ambas banderas) |
|---|---|---|
| Solicitantes (C5-solicitantes 23; cédula profesional 63 y 67; AUD-01..11 y transferencia 58) | REAL | 0 fallas |
| Coordinación (C5 antecedentes 22, confirmación 32, correcciones 23, recepción 14, coordinadores 21, dashboard 13; R04 71; Fase 14 31) | REAL | 0 fallas |
| Evaluaciones existentes (Fase 14 evaluaciones 30) | REAL | 0 fallas |
| **Dictámenes (F16): bandera apagada 10 / activa 18** | REAL | 0 fallas |
| H-20 fallos y recuperación 26; aceptación 37; operación 22 | REAL/SIMULADA | 0 fallas |

## Dictámenes (F16)
Acceso sin autenticar (302), solicitante sin rol (no 200), bandera apagada (pantalla y PDF 404, menú de 6 opciones), bandera activa (menú con «Dictámenes» tras Evaluaciones, única; pantalla con los seis formatos; seis PDF válidos `%PDF-`/`%%EOF`, `no-store`, `nosniff`; formato inexistente 404; POST/PUT/PATCH/DELETE 405; solo 2 rutas GET con `auth`+`coordinacion`; botón de emisión deshabilitado; el generador rechaza 5/5 entradas incompatibles; sin tablas nuevas ni cambios en evaluación/certificado/solicitud; `PdfNativo`, `GeneradorAcuse` y `PublicacionAcuse` con SHA-256 idéntico al TAR institucional 1.0.7).

## Navegador (REAL)
| Suite | Resultado |
|---|---|
| Fase 14 + OBS-01 + OBS-04 (bandera de Dictámenes apagada) | 22/22 |
| **Fase 16 Dictámenes** (menú, montaje Vue, tarjetas, filtro, seis vistas previas, cierre, regresión OBS-01/OBS-04, recursos `/build` sin ≥ 400, sin errores de consola) | 14/14 |
| H-20 con bandeja JSON activa | 6/6 |
| `pruebas_s2_navegador.js` (flujo de solicitante en pantalla) | no re-ejecutada (exige estado de datos previo); Solicitantes cubierto por la regresión PHP y sin cambios de archivos |
Nota: con `ANFECA_DICTAMENES_DEMO=true` la suite F14-N01 (que fija 6 opciones) falla **por diseño** (7 opciones); se ejecuta con la bandera apagada, que es el valor por omisión.

## Verificación del paquete EXTRAÍDO (no solo del repositorio)
`certificacion_anfeca-1.0.8-rc3-qa.tar.gz` se descomprimió en un directorio nuevo, se le añadió un `vendor` recortado y un `.env` de laboratorio, y se ejecutó **desde ese árbol**:
* manifiesto Vite: 6 entradas, 0 recursos faltantes; **13/13 recursos HTTP 200** servidos desde el paquete; `/login` 200 (REAL);
* `route:list`: las dos rutas de Dictámenes presentes;
* F16 (bandera apagada 10/10 y activa 18/18), Fase 14 coordinación 31/31, Fase 14 evaluaciones 30/30, C5-solicitantes 23/23, cédula profesional 63/63 y H-20 fallos 26/26: 0 fallas.
`pruebas_r04_coordinacion.php` lee un parcial de vista (`editor-compacto.blade.php`) que solo existe en el árbol de laboratorio (no está en Git ni en el paquete); su resultado 71/71 corresponde a la ejecución sobre el repositorio.

## Pendiente institucional
PHP 8.3.37 y 8.5.12 propios, PostgreSQL 18.6, PHP-FPM, SELinux/permisos reales y activación controlada de `ANFECA_DICTAMENES_DEMO` en el ambiente institucional.
