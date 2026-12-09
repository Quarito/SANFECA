# Comparación RC2 ↔ RC3

| | RC1 | RC2 | RC3 |
|---|---|---|---|
| Paquete | `...-rc1-qa.tar.gz` | `...-rc2-qa.tar.gz` | `certificacion_anfeca-1.0.8-rc3-qa.tar.gz` |
| SHA-256 | `3f346abeb164765c547c260fbffc7bb07ffe99c0bc1dfaf4ce8906ba98a19d4b` | `fdbf83fdc196d1eb321f15ae039db10a3275830ecdc36cd4b9f620515eacf0f5` | `2e781349cd16a19b407f165f3513b8e2a4837accea595309d88b09a1189341d2` |
| Commit base | 6c8be9b | 9ba014a | 60bc877 |
| Archivos | 370 | 370 | 381 |

RC1 y RC2 se conservan intactos (SHA-256 recalculados = los entregados).

## Cambios RC2 → RC3 (todos)
| Archivo | Naturaleza |
|---|---|
| `app/Http/Controllers/Coordinacion/DictamenesDemoController.php` | nuevo (8097) |
| `app/Services/Anfeca/{GeneradorDictamen,MetricasDictamen,MuestrasDictamen,PlantillasDictamen}.php` | nuevos (8097) |
| `config/anfeca_dictamenes.php`, `routes/dictamenes-demo.php` | nuevos (8097) |
| `resources/dictamenes/logo_anfeca.png`, `logo_certificacion.png` | nuevos (8097) |
| `resources/js/components/coordinacion/DictamenesDemo.vue`, `resources/views/coordinacion/dictamenes-demo.blade.php` | nuevos (8097) |
| `resources/js/app.js` | conciliado: solo el bloque de montaje de Dictámenes |
| `routes/web.php` | conciliado: solo `require` de `dictamenes-demo.php` |
| `config/anfeca_coordinacion.php`, `resources/views/coordinacion/partials/menu.blade.php` | conciliados: opción «Dictamen» tras Evaluaciones, oculta salvo bandera activa |
| `app/Http/Controllers/Coordinacion/SeguimientoController.php` | alineado con el 8097 (cierra la inferencia de OBS-01) |
| `public/build/*`, `VERSION_CANDIDATO.json` | compilación única regenerada y versión |

Sin cambios: Solicitantes, `GeneradorAcuse`, `PublicacionAcuse`, `PdfNativo`, H-20, H-06, OBS-01..04, catálogos y esquema.
Contra el TAR institucional 1.0.7 (`entrega/COMPARACION_CONTRA_1_0_7.md`): 381 archivos; 309 idénticos; 37 distintos; 20 nuevos; 3 solo en 1.0.7; **0 violaciones**.
