# ANFECA · Fase 17.2 integral · Informe ejecutivo de cumplimiento

Rama `integracion/anfeca-fase17-2-integral`, partida `fe0d31495c311f6456e8eb5549bcd75499688577` más la incorporación de `501fe0d02d876cd76e4a1c278097f311a6da869d` (`AdminUsuarios.vue`, huella `91f07eeb569c15e24f5f43b6dac9385ea4131a02` verificada). **No se generó TAR** (la institución construye `certificacion_anfeca-1.0.9.tar.gz`). No se intervino 8097 ni producción.

## Regla principal
El desarrollo se adaptó al modelo y a los catálogos institucionales. La aplicación **ya no escribe** en ninguno de los 15 catálogos protegidos (matriz de 38 tablas: ninguna escritura; control de liberación y pruebas preventivas). No se crearon tablas, atributos, llaves, índices, secuencias, roles, privilegios ni asignaciones; no se ejecutaron migraciones ni seeders institucionales; no se modificaron permisos PostgreSQL de la aplicación.

## Qué se logró
1. **Autenticación (A):** una sola pantalla; solicitantes con correo completo, administrativos con identificador local (y correo completo por compatibilidad); la ambigüedad no se resuelve arbitrariamente; sin revelar cuentas. Matriz causa/evidencia/corrección/prueba en `02_…`. **La causa del incidente real de producción no está demostrada** (queda pendiente su validación institucional).
2. **Roles y Admin técnico (B):** solo roles 1–3; el Admin técnico es un superusuario con autorización explícita, diferenciada y firmada, validada en backend en cada operación; la llave pública institucional se versiona con el código. Se eliminaron las dependencias de privilegios.
3. **Coexistencia (C):** una persona, varias cuentas; sin duplicar persona/CURP/RFC ni convertir cuentas.
4. **AUD005 (D):** ver `01_MATRIZ_HALLAZGOS.md`.
5. **Estados y DATOS_AUTORIZADOS (E), coordinadores, versión y auditoría operativa (F)**, **auditoría de 38 tablas (G)** y **control de liberación permanente (H):** documentos 12, 13, `MATRIZ_AUDITORIA_38_TABLAS.md` y 14.
6. Defectos hallados y corregidos durante la fase: opción `--version` de `anfeca:version` (choque con Artisan) y rechazo de la coexistencia en la activación.

## Resultado de pruebas
Plantilla A: regresión completa sin fallas. Plantilla B: sin fallas funcionales (una expectativa de prueba corregida). Esquema 38/38 sin diferencias. Detalle y **límites** (navegador Admin parcial, navegadores no re-ejecutados, PHP/PostgreSQL institucionales no disponibles) en `15_RESULTADOS_PRUEBAS.md`.

## Clasificación global
| Clase | Elementos |
|---|---|
| CORREGIDO Y VALIDADO (laboratorio) | B, C, E, F, G (código), H, AUD005-04/06/07/08, defectos adicionales |
| CORREGIDO, PENDIENTE DE VALIDACIÓN INSTITUCIONAL | A (causa real), AUD005-01/02/03/05 (datos 8097), plan de instalación |
| PENDIENTE | Conciliación de datos de 8097 (propuesta `04_…`), adaptación del navegador Admin a la UI de 8097, re-ejecución de navegadores |
| NO VERIFICABLE | Evidencias AUD005 del servidor, respaldo del 29/11 completo, 4 certificados históricos sin evaluación (`07_…`, `09_…`) |

## Entregables (carpeta `docs/fase17_2/`)
00 informe ejecutivo · 01 matriz de hallazgos · 02 diagnóstico de autenticación · 03 instalación y reversión · 04 propuesta de conciliación · 05 inventario de archivos · 06 compatibilidad y pendientes · 07 evidencias no disponibles · 08 mejoras visuales · 09 certificados históricos · 10 roles y autorización técnica · 11 coexistencia · 12 estados · 13 coordinadores/versión/auditoría · 14 control de liberación · 15 resultados · `MATRIZ_AUDITORIA_38_TABLAS.md` · evidencias de regresión A/B. Pruebas, fixtures y datos de laboratorio **no** forman parte del paquete operativo (lista permitida).
