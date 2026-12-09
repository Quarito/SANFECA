# Fase 17.2 · Resultados de pruebas — cierre de validación

**Código validado:** commit `028b6b36d3ee4de56b21b5e9a36a4143d543f880` (`evidencia_final/sha.txt`); los commits posteriores solo agregan documentación y evidencias (`git diff --stat 028b6b3 HEAD` solo toca `docs/`).
**Entorno real (laboratorio aislado):** PHP 8.3.6 · PostgreSQL 16.15 · Node 22 · Laravel 13.42. Bases desechables creadas desde plantilla; ninguna base institucional se tocó. **No** se probó en PHP 8.5.12, PHP 8.3.37 ni PostgreSQL 18.6 (validación institucional pendiente).

## 1. Resumen
| Verificación | Resultado |
|---|---|
| Sintaxis PHP (`php -l`) | **354 archivos, 0 errores** |
| Compilación Vue/Vite (`ANFECA_SIN_FUENTES_REMOTAS=1 npm run build`) | **correcta** |
| Regresión PHP integral · plantilla A (catálogos institucionales sin privilegios artificiales) | **rc=0, 0 fallas reales** · 1752 verificaciones sumadas de las líneas RESUMEN/TOTAL (incluye las 4 combinaciones JSON) · 25 «NA» |
| Regresión PHP integral · plantilla B (valores históricos existentes) | **rc=0, 0 fallas reales** · 1719 verificaciones · 25 «NA» |
| Navegador (Chromium/Playwright) | **todas las suites verdes** (tabla 3) |
| Verificación estructural (`anfeca:verificar-esquema`) | 38/38 tablas, 190/190 atributos, 38/38 FK, 98 índices, 38 secuencias — **sin diferencias** en A y B |
| Control de liberación antes/después | catálogos **sin cambios** (`cambios_frente_a_exportacion_previa = []`) en A y B tras la regresión completa y los navegadores; en cada suite de navegador la huella de los 15 catálogos es idéntica antes y después |
| Protección de catálogos (rol PostgreSQL de solo lectura + alteraciones) | 31/31 en A y en B (`pruebas_f172_proteccion_catalogos.sh`) |
| Seguridad final | 24/24 (`pruebas_f172_seguridad_final.php`) |
| Seguridad y recuperación existentes | `pruebas_f17_seguridad` 21/21, `pruebas_f17_recuperacion` 19/19, `pruebas_f17_acceso` 19/19, `pruebas_f17_admin` 56/56, `_admin_persistencia` 15/15, `_regionales` 33/33, `_inicializacion` 37/37, autenticación 16/16, auditoría 11/11 |
| Despliegue simulado | `pruebas_f17_despliegue_sin_operaciones.sh` 13/13 y activación en navegador 17/17 (sin Artisan, SQL ni `.env`; sin escritura de catálogos) |

## 2. Qué significa «NA» (no aplica) — 25 pruebas, declaradas y no ocultas
`certificado.cert_id_evaluacion` es `NOT NULL` en el modelo oficial y **no se altera**. Con esa estructura el camino de *transferencia de antecedentes históricos* **no existe**: el código se detiene con `impedimento_estructural` (verificado por C5-01/AUD06-2). Las 25 pruebas que presuponen la transferencia (C5-02/03/04/58/70–77, AUD06-4…16, TT-1…6 según corresponda) se marcan **NA** en la corrida estricta y se **ejercen en una etapa aparte rotulada «VARIANTE DE LABORATORIO (NO es el modelo institucional)»**, donde se relaja la nulabilidad **solo en la base desechable** (`ANFECA_LAB_RELAJAR_NULABILIDAD=1`, apagada por omisión): C5 completo 0 fallas, S2 58/0, cédula-transferencia sin fallas, navegador S2 48/48. La variante no valida el modelo institucional; documenta el comportamiento del código si la institución decidiera una estructura distinta (documento 09).

## 3. Navegador — evidencias (`evidencia_final/navegador/`)
| Suite | Resultado | Catálogos antes/después |
|---|---|---|
| Admin (superusuario técnico; interfaz 8097) | **44/44** (nueva cuenta, validaciones, errores, reautenticación, edición, permisos y diagnóstico, restablecimiento, desactivación/reactivación, cierre de modales, restricciones por perfil, técnico con una sola facultad, superusuario nacional sin facultad técnica, regional, solicitante, revocación efectiva) | SIN_CAMBIOS |
| F14 Coordinación (bandeja, evaluaciones, visor) | 22/22 | SIN_CAMBIOS |
| F16 Dictámenes | 14/14 | SIN_CAMBIOS |
| H-20 (solicitante) | 6/6 | SIN_CAMBIOS |
| S2 Coordinación · estructura institucional | NAV-01…23 verdes; NAV-24+ requieren la transferencia (**parcial por estructura**) | SIN_CAMBIOS |
| S2 Coordinación · variante de laboratorio | **48/48** | SIN_CAMBIOS |
| S2 Solicitantes | 15/15 | SIN_CAMBIOS |
| Autorización de datos (JSON apagado / activo) | 16/16 y 16/16 | SIN_CAMBIOS |
| Activación del perfil técnico (despliegue simulado) | 17/17 | n/a (BD propia) |
Capturas del módulo Admin: `evidencia_final/navegador/capturas_admin/` (7 imágenes; datos ficticios).

## 4. Lo que NO se ejecutó o no es concluyente (declaración honesta)
- PHP 8.5.12, PHP 8.3.37, PostgreSQL 18.6: **no disponibles** → validación institucional.
- La corrida **estricta** de S2 en navegador es parcial (23 de 48) por la estructura institucional, como se explica arriba; las 25 pruebas NA tampoco validan la estructura institucional, solo el comportamiento de «detenerse».
- Los fixtures de laboratorio escriben documentos 6/7 y estado 9 en la base desechable (recepción física exige descripciones que el catálogo institucional de laboratorio no trae): **hallazgo pendiente de confirmación institucional** (01_MATRIZ_HALLAZGOS). Las operaciones del navegador no alteran catálogos (huella idéntica).
- La **causa del incidente real del superusuario no está confirmada**.

## 5. Defectos corregidos durante el cierre (hallados por estas pruebas)
`F17P-04` intermitente (la comparación incluía la hora del indicador) · `anfeca:version --version` (choque con Artisan, corregido en la entrega anterior) · el código de salida de `ejecutar_regresion.sh` no reflejaba las FALLA por etapa (ahora sí).
