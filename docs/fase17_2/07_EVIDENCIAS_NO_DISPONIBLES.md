# Fase 17.2 · Evidencias no disponibles

Las siguientes evidencias de AUD005 (rutas del servidor institucional) **no están disponibles en este entorno** y no se reconstruyeron ni simularon. Cada ítem queda **NO VERIFICABLE** hasta que la institución entregue la evidencia o ejecute los comandos de solo lectura indicados.

| Evidencia | Estado | Qué se hizo en su lugar | Cómo cerrarla (solo lectura) |
|---|---|---|---|
| Rutas del servidor de AUD005 (volcados, listados, resultados `psql`) | NO VERIFICABLE | Se tomó como referencia el modelo oficial de 38 tablas versionado y el respaldo histórico descrito en el requerimiento. | La institución adjunta la salida de `anfeca:auditar-catalogos` y `anfeca:verificar-liberacion` en 8097. |
| Contenido completo del respaldo del 29/11 `certificacion_anfeca_catalogos.sql` (SHA-256 `bbe0c378145e2843140a71de9dc4afc3a272127f154564f1d08141abbc100505`) | NO VERIFICABLE | Solo se registran los conteos informados (rol 3, privilegio 0, rol_privilegio 0, organismo 3, documento 7, estado_documento 3, nivel_profesional 4, area_certificacion 5, articulo_subindice 5, tipo_convocatoria 4, tipo_comunicacion 3, tipo_dictamen 0, tipo_personal_academico 3, c_estado_solicitud 9). **No se afirma haber verificado el archivo completo.** | Entregar el archivo para cotejo de huella y contenido. |
| Contenido de catálogos en 8097 (rol 4, privilegio 5, rol_privilegio 7, organismo 6…) | NO VERIFICABLE | El control de liberación marca **NO VERIFICABLE** cuando la referencia institucional no está disponible (código de salida 4); no se genera una referencia desde la base ni se regenera. | Ejecutar en 8097 `php artisan anfeca:auditar-catalogos` (solo lectura). |
| Los 4 certificados históricos sin evaluación | NO VERIFICABLE | Se documenta el comportamiento del código (véase `09_CERTIFICADOS_HISTORICOS_SIN_EVALUACION.md`); no existen datos de laboratorio equivalentes y no se inventan evaluaciones. | Consulta institucional de solo lectura (plantilla incluida en el documento 09). |
| Caso real del superusuario en producción | NO VERIFICABLE | Matriz de causas posibles con pruebas (02). | Panel Diagnóstico / consultas de solo lectura. |
| Versiones PHP 8.3.37, 8.5.12 y PostgreSQL 18.6 | NO DISPONIBLES en el laboratorio | Se registra la versión **realmente probada** (véase 06) y la validación pendiente. | Ejecutar la suite en el entorno institucional con esas versiones. |

## Pendientes institucionales adicionales (cierre de validación)
| Pendiente | Qué se necesita |
|---|---|
| Ejecución en PHP 8.5.12, luego PHP 8.3.37, y PostgreSQL 18.6 | Correr `ejecutar_regresion.sh`, `ejecutar_navegadores.sh` y `pruebas_f172_proteccion_catalogos.sh` en el ambiente institucional (laboratorio: PHP 8.3.6 / PostgreSQL 16.15). |
| Catálogo documental real de 8097 (documentos 6/7 y estado 9) | Consulta de solo lectura; `RecepcionDocumental` espera «Fotografías físicas» y «Comprobante de pago original» en los ids 6 y 7. |
| Los 4 certificados históricos sin evaluación de 8097 | Resuelto el modelo (N-01: `cert_id_evaluacion` admite NULL, SHA-256 ec95c06f…1774); los 4 registros **no se modifican** ni reciben evaluaciones ficticias; su regularización, si se desea, es decisión institucional (documento 09) |
| Procedencia de los privilegios 1–5 y sus asignaciones | Confirmar origen (documento 04). |
| Llave pública institucional real y emisión de autorizaciones | La institución coloca `config/institucional/llave_publica_admin.pem` y firma las autorizaciones. |
| Diagnóstico del caso real del superusuario | Comandos de solo lectura (documento 16 §5); **la causa no está confirmada**. |
