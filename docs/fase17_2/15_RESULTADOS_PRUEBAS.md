# Fase 17.2 · Resultados de pruebas (laboratorio aislado)

Entorno real: PHP 8.3.6, PostgreSQL 16.15, Node 22 (véase `06_…`). Bases de laboratorio desechables creadas desde plantilla; ninguna base institucional se tocó. Evidencia íntegra: `evidencia_regresion_plantilla_A.txt` y `evidencia_regresion_plantilla_B.txt` (salida filtrada a FALLA/RESUMEN por `ejecutar_regresion.sh`).

| Escenario | Plantilla | Resultado |
|---|---|---|
| **A** catálogos institucionales sin privilegios artificiales (3 roles, 0 privilegios, 0 asignaciones) | `certificacion_anfeca_lab_inst` | Regresión completa **rc=0, 0 fallas** (1558 verificaciones sumadas de las líneas RESUMEN/TOTAL, incluidas las cuatro combinaciones JSON). |
| **B** valores históricos existentes | `certificacion_anfeca_lab` | Regresión completa: **0 fallas funcionales**; 1 falla de la prueba P3 por una expectativa mal planteada para B (el control de liberación **reporta correctamente** los valores históricos como hallazgo L2; corregida: en B se exige que L2 reporte y que estructura, integridad y código estén OK). Re-ejecutada en A y B: 31/31 en ambas. |

## Suites nuevas o reescritas en la 17.2
| Suite | Verificaciones | Cobertura |
|---|---|---|
| `pruebas_f172_autenticacion.php` | 16/16 | Bloque A: identificador local, correo completo, ambigüedad, multicuenta, mensajes genéricos, recuperación, sin escrituras a catálogos ni hashes alterados. |
| `pruebas_f172_auditoria.php` | 11/11 | Bloque F: registro, rechazos/reautenticaciones/revocaciones, sin secretos, cadena de huellas (alterar/borrar/reordenar), 503 sin almacén, revocación, versión verificable. |
| `pruebas_f172_proteccion_catalogos.sh` | 31/31 (A y B) | Bloque H: 15 catálogos con `42501` bajo un rol equivalente al de la aplicación; el control falla ante nuevo rol, privilegio, asignación, organismo duplicado, modificación, estado no autorizado, atributo/tabla/índice, migración y código; sin falsos positivos; la referencia no se regenera. |
| `pruebas_f17_inicializacion.php` | 37/37 | Activación firmada: llave pública del código, sin catálogo, coexistencia (F17I-29…31b), cierre, ventana, concurrencia. |
| `pruebas_f17_acceso_ampliado.php` | 14/14 | Diagnóstico sin privilegios. |
| `pruebas_f17_admin` 56 · `_admin_persistencia` 15 · `_seguridad` 21 · `_regionales` 33 · `_acceso` 19 · `_recuperacion` 19 | todas 0 fallas | Admin técnico, persistencia, seguridad rutas × perfiles, regionales, recuperación. |
| `pruebas_f17_json_efectivo.php` | 0 fallas en las 4 combinaciones | Banderas JSON configurada vs efectiva. |
| `pruebas_r04` 70 · `pruebas_f14` 31 · `_f14_evaluaciones` 30 · C5 · S2/AUD · H-20 (aceptación 37, fallos 26) · F16 · cédula | 0 fallas | Solicitantes, coordinación (siete zonas, evaluaciones 0–5000, refrendo sin puntuación), H-20, transacciones y recuperación. |
| `pruebas_f17_despliegue_sin_operaciones.sh` | 13/13 | Despliegue simulado sin Artisan, SQL ni `.env`; activación sin escritura de catálogos. |
| `pruebas_f17_activacion_navegador.sh` (Chromium) | 17/17 | Activación en navegador sobre el despliegue simulado. |

## Controles de esquema
`anfeca:verificar-esquema`: 38/38 tablas, 190/190 atributos, 38/38 FK, 98 índices, 38 secuencias; **sin diferencias** en las plantillas A y B. `anfeca:auditar-catalogos`: A → código 4 (NO VERIFICABLE por referencia institucional pendiente); B → código 1 (valores históricos reportados).

## Compilación
`ANFECA_SIN_FUENTES_REMOTAS=1 npm run build` correcto (Vite).

## Lo que NO se ejecutó o quedó parcial (se declara, no se oculta)
- **Navegador del módulo Admin** (`pruebas_f17_admin_navegador.js`): 4 verificaciones (F17N-01/02/03/05) pasan; el script se escribió para la UI anterior y sus selectores no cubren aún los modales de las mejoras visuales de 8097 (F17N-06 y siguientes). El backend de esas pantallas está cubierto por las suites PHP (56/56, 15/15, 21/21). **Pendiente** adaptar el script a la UI incorporada.
- Navegadores F14, F16, H-20, S2 y autorización de datos: **no se re-ejecutaron en esta fase** (sus pantallas no cambiaron; la parte de servidor sí se cubre en la regresión PHP). Pendiente su re-ejecución como parte de la validación.
- PHP 8.3.37 / 8.5.12 y PostgreSQL 18.6: no disponibles (documento 06).
