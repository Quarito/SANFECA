# Fase 17.2 · Resultados de pruebas — continuación controlada y cierre diferencial

**Código validado:** `ec4fd52657a37ebfe4bd2c9575f96d97de641caa` (`evidencia_final/sha.txt`). Después solo cambiaron la prueba `pruebas_f17_regionales.php` (ver §4) y la documentación; la suite corregida se re-ejecutó en ambas plantillas (33/33). **Sin TAR, sin PR, sin merge; sin tocar 8097 ni producción.**
**Entorno real (laboratorio aislado):** PHP 8.3.6 · PostgreSQL 16.15 · Node 22 · Laravel 13.42. **No** probado en PHP 8.5.12, 8.3.37 ni PostgreSQL 18.6 (validación institucional pendiente). La causa real del incidente del superusuario **no está confirmada**.

## 1. Plantillas de laboratorio
| Plantilla | Contenido |
|---|---|
| **A · `certificacion_anfeca_lab_inst4p`** | ROL 1–4; privilegios 1–4 con las asignaciones confirmadas (superusuario→1,2,3; coordinador→1,2; admin→4) **más** el privilegio 5 `admin_usuarios` (observado, sin asignación; solo para demostrar que no hay dependencia). Sin asignación del solicitante. |
| **B · `certificacion_anfeca_lab4p`** | Valores históricos de laboratorio (roles `coordinador_zona_N`, organismos y estados históricos, privilegios/asignaciones incorporados por el desarrollo) + las asignaciones confirmadas. |
| `…_inst4` / `…lab4` (sin privilegios) | Se conservan para demostrar la **denegación por defecto**; la simulación de ausencia de asignaciones se hace además dentro de `pruebas_f172_privilegios` (restaurando exactamente el catálogo). |

## 2. Resumen — categorías separadas
| Categoría | Resultado |
|---|---|
| **Aprobadas** | `php -l` 356 archivos, 0 errores · Vite correcto · esquema 38/38 tablas, 190/190 atributos, 38/38 FK, sin diferencias (A y B) · **Regresión PHP A: rc=0, 0 fallas reales** (1518 verificaciones agregadas de líneas RESUMEN/TOTAL; cota inferior de aprobadas = 1518 − 25 NA = **1493**) · **Regresión PHP B: 0 fallas reales** tras corregir una prueba (1485 agregadas; cota inferior 1460) · `pruebas_f172_privilegios` **21/21** en A y B · `pruebas_f172_rol_admin` 22/22 · `pruebas_f172_seguridad_final` 24/24 · `pruebas_f17_autorizacion` 7/7 (JSON apagado) y 37/37 (JSON activo) · `pruebas_f17_json_efectivo` 7/7 en las combinaciones · `pruebas_f172_proteccion_catalogos` 34/34 · H-20: `no_regresion_h20.sh` **INTACTO** frente a `f88fa54` · navegador: Admin 44, F14 22, F16 14, H-20 6, S2 variante 48 (estricta NAV-01…23), solicitantes 15, autorización de datos 6 (JSON apagado: rechazo) + 16 (JSON activo), activación 17 — **todo verde** |
| **Fallidas** | **0** al cierre. Durante la validación fallaron y se corrigieron **pruebas** (no código de aplicación): expectativas heredadas de «privilegios solo informativos», `exportar-a-legado` retirado, conteos 4/0/0 de la plantilla, y `pruebas_f17_regionales` en la plantilla histórica (§4) |
| **Bloqueadas** | 0 |
| **No ejecutadas** | PHP 8.5.12 · PHP 8.3.37 · PostgreSQL 18.6 (no disponibles en el laboratorio); validación en 8097/producción (prohibida) |
| **NA (no se cuentan como aprobadas)** | **25** pruebas del camino de transferencia de certificados (`certificado.cert_id_evaluacion` NOT NULL, no se altera): C5-02/03/04/58/70–77, AUD06-4…16, TT-1…6 en estructura institucional; se ejercen solo en la «VARIANTE DE LABORATORIO (no es el modelo institucional)» |
| Control de liberación antes/después | `cambios_frente_a_exportacion_previa = []` en A y B; A: NO_VERIFICABLE (9 catálogos sin referencia: `documento`, `estado_documento`, `nivel_profesional`, `area_certificacion`, `articulo_subindice`, `tipo_convocatoria`, `tipo_comunicacion`, `tipo_dictamen`, `tipo_personal_academico`); B: 48 hallazgos de valores históricos/incorporados (en 55 antes de reconocer los privilegios 1–4 y sus asignaciones); huella de los 15 catálogos idéntica antes/después de cada suite de navegador |

Método de recuento: suma de los números de las líneas `RESUMEN … N verificaciones` y `TOTAL N` de los registros de regresión; no es comparable con el total «sumado» del informe anterior (método distinto). Las NA se informan aparte y nunca se suman a aprobadas.

## 3. Cobertura diferencial (qué se demuestra y dónde)
| Requisito | Evidencia |
|---|---|
| Separación admin / superusuario; privilegios efectivos por rol | `pruebas_f172_privilegios` F172P-01…05 (+ `pruebas_f172_rol_admin`) |
| Denegación por defecto sin asignación; admin sin priv. 4 | F172P-06…10 |
| Sin dependencia de `admin_usuarios` | F172P-11…13 (retirarlo no afecta; asignarlo a otros roles no concede nada; ningún código lo usa) |
| Solicitante sin dependencia de privilegios y limitado a sus registros | F172P-05 + regresión de solicitantes (plantilla sin asignación del solicitante) |
| Restricciones por zona y titularidad | `pruebas_f17_regionales` (siete zonas), `pruebas_c5_*`, `pruebas_r04_coordinacion`, `pruebas_f17_seguridad` |
| ACTIVO/INACTIVO como únicos valores escritos | F172P-19/20; F17-07 (escaneo estático) |
| Autorización de datos solo por el JSON existente; sin escritura de DATOS_AUTORIZADOS | `pruebas_f17_autorizacion` (F17-02/03/07, F17-40/41), `pruebas_f17_json_efectivo` F17J-05/06, navegador `autdatos` json=false/true |
| Compatibilidad histórica y bloqueo de datos autorizados | F17-04/05/06 (cuenta con valor histórico: reconocida, bloqueada, sin fecha ni JSON fabricados); F172P-16/17 |
| Desactivación/reactivación seguras; recuperación sin pérdida | F172P-18 (409 al desactivar el valor histórico), F172P-19, `pruebas_f17_recuperacion` |
| Persona inactiva / NULL | F172P-14/15 |
| Catálogos sin escrituras | F172P-21, `pruebas_f172_proteccion_catalogos` (P1–P4), control antes/después |
| H-20 intacto | `evidencia_final/no_regresion_h20.txt` + suites H-20 (fallos 26, aceptación 37, navegador 6) |
| Sin duplicidad | §5 |

## 4. Hallazgos de la validación (pruebas, no producto)
- `ejecutar_regresion.sh`: `solo_res` no detectaba una suite que terminara con excepción y sin línea RESUMEN → ahora **falla** (`FALLA | sin-resumen`). Gracias a ello se vio que `pruebas_f17_regionales` terminaba en la plantilla histórica (borraba el rol heredado `coordinador_zona_3` con asignaciones vigentes) y que sus expectativas F17G-01/54 asumían la plantilla A; corregida y re-ejecutada 33/33 en A y B (`evidencia_final/regionales_rerun.txt`).
- La evidencia de no regresión H-20 requiere el repositorio Git (la copia del laboratorio no lo incluye): se ejecuta con `ANFECA_REPO_GIT`.
- Pruebas que asumían el modo legado (`ANFECA_AUTORIZACION_JSON=false` escribía DATOS_AUTORIZADOS) se adaptaron: con la bandera apagada ahora comprueban el **rechazo**; el laboratorio opera con `ANFECA_AUTORIZACION_JSON=true`.

## 5. Evidencia de ausencia de duplicidad (reutilización)
Se reutilizaron, sin crear equivalentes: `Cuenta` (+ `privilegios()` existente → `tienePrivilegio`), `AutorizacionAdmin`/`AutorizacionTecnica`, middleware `AccesoAdmin`/`SoloSolicitantes`/`ReautenticacionAdmin`, `AlcanceZona`, `DiagnosticoAcceso`, `CuentasAdmin`, `AdministracionCoordinador`, `AutorizacionDatos` (JSON existente), `AuditarCatalogosAnfeca`, `matriz_38_tablas.py`, `inventario_cambios.sh`. Archivos **nuevos** en `app/`: ninguno. Nuevos solo en laboratorio/operación: `pruebas_f172_privilegios.php`, `no_regresion_h20.sh`. Sin dependencias nuevas (`composer.lock` y `package-lock.json` intactos), sin migraciones, sin modificar `despliega-app`.

## 6. Limitaciones que se conservan (declaradas)
- 25 NA (estructura institucional de `certificado`); corrida estricta de S2 en navegador parcial (NAV-01…23).
- Fixtures de laboratorio escriben documentos 6/7 y estado 9 en la base desechable: catálogo documental real pendiente.
- 4 certificados históricos sin evaluación y evidencias AUD005 no verificables; versiones PHP 8.5.12/8.3.37 y PostgreSQL 18.6 no probadas.
- Las 5 cuentas con `DATOS_AUTORIZADOS` en 8097 se reproducen solo con fixtures de laboratorio; su futuro es decisión institucional.

## 7. Cierre diferencial · hallazgos 01 (REFERENCIA_HISTORICA) y 02 (visor PDF de Dictámenes)
**Código validado:** `34bca9ca0041b04223431e9bf61b4eb48173ddf9`; después solo el desplazamiento del visor pasó de suave a instantáneo (`DictamenesDemo.vue`) y se repitió la suite F16 (2 corridas, 15/15). Evidencia: `evidencia_final/hallazgos_01_02/`.
- **Hallazgo 01:** `pruebas_f172_referencia_historica` 14/14 en A y B (universo de 15 catálogos incl. `convocatoria`; atributos de `tipo_dictamen`; coincidencia histórica ≠ aprobación [código ≠ 0, `aprobacion_institucional=false`]; catálogos vacíos; DIFERENCIA_DE_CONTENIDO, FALTANTE, fila fuera de referencia y ATRIBUTO_INEXISTENTE visibles; sin referencia consolidada los NO_DISPONIBLE siguen NO_VERIFICABLES; contenido de los 10 catálogos idéntico antes/después). Las referencias de la prueba se construyen en un archivo temporal desde la base de laboratorio: **no son datos institucionales**; el archivo consolidado real lo integra la institución.
- **Hallazgo 02:** F16-N09b (visor sobre la tabla, dentro de la ventana, altura útil 730 px de 900, Cerrar visible, seis PDF válidos, sin cambios de generación).
- **No regresión:** `php -l` 357 archivos/0 errores · Vite correcto · esquema 38/38 · regresión PHP A rc=0 y B rc=0 (1532 verificaciones agregadas cada una; 0 fallas reales; 25 NA aparte, no contadas como aprobadas) · control antes/después `cambios_frente_a_exportacion_previa = []` (A: NO_VERIFICABLE; B: 48 hallazgos históricos sin cambios) · navegadores Admin 44, F14 22, F16 15, H-20 6, S2 48, solicitantes 15, autorización de datos 6+16, activación 17 · H-20 INTACTO frente a `f88fa54` · autorización JSON sin cambios.
- **Nota:** en la corrida completa F16-N09b falló una vez (carrera de desplazamiento suave frente a la medición); se hizo instantáneo y se repitió 2 veces en verde. No ejecutadas: PHP 8.5.12/8.3.37 y PostgreSQL 18.6.

## 8. Cierre definitivo · OBS-17.2-01…07
**Código validado:** `807ec0d7528ba82bbc7960ed75f0e4ea8ef74246` (`evidencia_final/cierre_definitivo/sha.txt`). Después solo cambió la expectativa de `pruebas_f172_privilegios` F172P-17 (renombre de la causa informativa) y la documentación; la suite se re-ejecutó en A y B (21/21). Laboratorio: PHP 8.3.6, PostgreSQL 16.15, Node 22, Laravel 13.42 (la institución ya probó el candidato anterior en PHP 8.5.12 / PostgreSQL 18.6; esta versión **no** se ha probado allí).

| Categoría | Resultado |
|---|---|
| **Aprobadas** | `php -l` 359 archivos/0 errores · Vite correcto · esquema 38/38, 190/190, 38 FK, 98 índices, 38 secuencias contra la referencia corregida **ec95c06f…1774**, sin diferencias (A y B) · regresión PHP A y B: **0 fallas reales** (1367 verificaciones agregadas cada una) · `pruebas_f172_cierre_definitivo` **53/53** · `pruebas_f172_persistencia` **15/15** · `pruebas_f172_privilegios` 21/21 · `pruebas_f172_referencia_historica` 14/14 · transferencia de certificados TT-1…4 y C5/AUD06 **ejecutadas** · navegador: Admin **54** (nuevos F17N-60…69), F14 22, F16 15, H-20 6, S2 **48 completo** (sin variante), solicitantes 15, autorización de datos 6 (JSON apagado) + 16, activación 17 |
| **Fallidas** | 0 al cierre. Durante la validación fallaron y se corrigieron pruebas (F172P-17 por el renombre; F17N-60… por selectores de correos enmascarados; AUD06 por ejecutar dos corridas sobre la misma base) — no código de aplicación |
| **Bloqueadas** | 0 |
| **No ejecutadas** | PHP 8.5.12/8.3.37 y PostgreSQL 18.6 en laboratorio; entrega REAL de correo a buzón institucional (todas las pruebas usan correo simulado); activación inicial sobre una base de producción real; traslado del almacén y SELinux reales; 8097 y producción |
| **NA** | **0** (las 25 pruebas antes NA se ejecutan sobre el modelo institucional N-01 y pasan) |
| Control de liberación antes/después | `cambios_frente_a_exportacion_previa = []` (A y B); A: NO_VERIFICABLE (10 catálogos sin la referencia consolidada, que la institución integrará); B: 48 hallazgos históricos sin cambios |
| H-20 | **INTACTO** frente a `f88fa54` (`no_regresion_h20.txt`) |

Cobertura por observación: OBS-01 CD01-01…13 · OBS-02 CD02-01…12 + regresión sin NA · OBS-03 CD03-01…06, F17N-66 · OBS-04 `pruebas_f172_persistencia` P-01…15 · OBS-05 CD05-01…08 · OBS-06 F17N-67/68 · OBS-07 CD07-01…14, F17N-60…65/69 · activación administrativa F17I/F17A (doc 21) · regresión de solicitantes históricos y nuevos con JSON, coordinadores activos/inactivos, restricciones territoriales, administrador técnico, evaluaciones, dictámenes y visor PDF, acuses y auditoría operativa.
Método de recuento: suma de las líneas `RESUMEN … N verificaciones` y `TOTAL N`; el total ya no incluye la «variante de laboratorio» (eliminada), por eso es menor que en informes anteriores.

## 9. Ajuste complementario 1.0.9 · OBS-17.2-08 y persistencia por bind mount
**Código validado:** `87cd7bc50c6ff3a058ba504037c8c34d637afdbc` (`evidencia_final/ajuste_complementario/`). Después solo cambiaron dos pruebas/scripts (EV-26, P-10/verificar_persistencia.sh) y la documentación; se repitieron (`repeticiones.txt`). **Todo lo de esta sección es de LABORATORIO** (PHP 8.3.6, PostgreSQL 16.15, bind mount real pero sin SELinux); lo institucional de 8097 está separado en `24_EVIDENCIAS_INSTITUCIONALES_8097.md`.

| Categoría | Resultado |
|---|---|
| **Aprobadas** | `php -l` 361 archivos/0 errores · Vite correcto · esquema 38/38 sin diferencias contra `ec95c06f…1774` · regresión PHP A y B: 0 fallas reales (1388 verificaciones agregadas) · `pruebas_f172_ajuste_complementario` **21/21** (AC04 bind mount/enlace/externo/no verificable, AC08 indicadores y reglas, AC09 referencia de catálogos) · `pruebas_f172_persistencia` 15/15 · F14 evaluaciones 30/30 · navegador: **F14 25/25** (nuevos F14-N14b cancelar no mueve tarjetas · N16b guardar actualiza al instante −1/+1 sin F5 · N17b tras F5 coinciden), Admin 54, F16 15, H-20 6, S2 48, solicitantes 15, autorización de datos 6+16, activación 17 |
| **Fallidas** | 0 al cierre. Fallaron y se corrigieron solo pruebas: EV-26 (las tarjetas ya son Vue; ahora se lee su `data-props`) y P-10 (salida del script de persistencia) |
| **Bloqueadas** | 0 |
| **No ejecutadas** | PHP 8.5.12/8.3.37 y PostgreSQL 18.6 en laboratorio · SELinux Enforcing · PHP-FPM real con el montaje · revalidación del indicador en 8097 · entrega real de correo · 8097 |
| NA | 0 |
| Control de catálogos | `cambios_frente_a_exportacion_previa = []` (A y B) · H-20 INTACTO frente a `f88fa54` · PostgreSQL, PDM y autorización JSON sin cambios |

**OBS-17.2-08:** las tarjetas pasaron de Blade estático al componente `EvaluacionesIndicadores.vue`; `EvaluacionesTabla` emite `anfeca:evaluacion-registrada` solo en la rama de respuesta exitosa y si la fila estaba pendiente; un error/409/red caída, una cancelación o un envío duplicado no mueven contadores (el contador nunca baja de 0). Reglas conservadas (AC08-04/05): 2001 → Aprobado, 3010 → Aprobado, 1850 → No aprobado, art. 14.1 sin puntuación (NULL) → pendiente de dictamen. `eval_folio_evaluacion` no se toca (AC08-06).
**Persistencia:** `PersistenciaAlmacen` lee `/proc/self/mountinfo` y reconoce el bind mount externo aunque la ruta lógica siga en `storage/app/private`; el aviso de ubicación de H-20 (sin modificarlo) deja de ser incidencia si el almacén es persistente; sin poder leer la tabla de montajes → «no verificable».
