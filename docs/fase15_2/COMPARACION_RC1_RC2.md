# Comparación RC1 ↔ RC2 y bloqueadores

| | RC1 | RC2 |
|---|---|---|
| Paquete | `certificacion_anfeca-1.0.8-rc1-qa.tar.gz` | `certificacion_anfeca-1.0.8-rc2-qa.tar.gz` |
| SHA-256 | `3f346abeb164765c547c260fbffc7bb07ffe99c0bc1dfaf4ce8906ba98a19d4b` | `fdbf83fdc196d1eb321f15ae039db10a3275830ecdc36cd4b9f620515eacf0f5` |
| Commit base | 6c8be9b | 9ba014a4c4f4f145cd528211cce37c02d8486587 |
| Archivos | 370 | 370 |
| Bandera `ANFECA_ETAPAS_JSON` por omisión | false | false |

RC1 se conserva **intacto** (SHA-256 recalculado = el entregado).

## Diferencias RC1 → RC2 (únicas)
| Archivo | Cambio |
|---|---|
| `resources/js/components/SeguimientoRegistros.vue` | OBS-01: etiqueta «Situación del registro», columna «Estado de solicitud» con insignia de estado general |
| `app/Services/Coordinacion/SeguimientoRegistros.php` | OBS-01: campo `estado_general` por fila |
| `app/Http/Controllers/Coordinacion/SeguimientoController.php` | OBS-01: proyección de `estado_general` en la API (**inferencia pendiente de cotejo**) |
| `resources/js/components/coordinacion/EvaluacionesTabla.vue` | OBS-04: capa visual homologada; reglas intactas |
| `public/build/*` | Compilación regenerada (`app-asDR82OH.js`, `app-2ILaioHL.css`) y manifiesto |
| `VERSION_CANDIDATO.json` | versión y commit |

Sin cambios: Solicitantes, `GeneradorAcuse`, `PublicacionAcuse`, `PdfNativo` (idénticos a 1.0.7), H-20, H-06, rutas, catálogos, esquema.

## Comparación contra TAR institucional 1.0.7
Ver `entrega/COMPARACION_CONTRA_1_0_7.md`: 370 archivos; 309 idénticos; 37 distintos; 9 nuevos; 3 solo en 1.0.7; **0 violaciones** de exclusiones.

## Bloqueadores y pendientes
1. **Cotejo institucional** de `SeguimientoController::api` (línea `estado_general`): se requiere ese archivo del 8097 (o su diff) para convertir la inferencia en equivalencia probada.
2. Elementos de menú «pendiente» del CSS del 8097: dependen de `layout.blade.php` del 8097 (no aportado); fuera del alcance autorizado.
3. Validación en PHP 8.3.37 / 8.5.12, PostgreSQL 18.6, PHP-FPM y 8097: **pendiente institucional**.
4. Suspendido hasta revisión del modelo de datos institucional: evaluadores, asignación, instrumento Excel, persistencia/emisión de dictámenes, actas, emisión de certificados, nuevas estructuras. Los dictámenes se desarrollan por separado; **no integrados**; motor PDF intacto (PHP nativo).
5. No se declara cerrada la Fase 15 ni H-20 hasta la validación institucional.

## Procedimientos
Instalación, respaldo y reversión: `docs/h20/INSTALACION_REVERSION_RESPALDO.md` y `docs/fase15_1/` (aplican sin cambios a RC2; el procedimiento de reversión de RC2 es volver al RC1 conservado).
Ubicación en el laboratorio: no existe `/root/CERTIFICACION_ANFECA/` en este contenedor; los artefactos se entregan por GitHub (rama `integracion/anfeca-h20-1.0.8`) y como archivos adjuntos. Debe copiarse a esa ruta institucional con el mismo orden por carpetas.
