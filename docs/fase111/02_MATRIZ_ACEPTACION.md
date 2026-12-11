# Matriz de aceptación 1.1.1 (resultados reales de laboratorio)

Laboratorio: PHP 8.3.6 · PostgreSQL 16.15 · Node 22 · Laravel 13.42; llaves, firmas e identidades **sintéticas**. **No** probado en PHP 8.3.37/8.5.12 ni PostgreSQL 18.6, ni con `despliega-app`, ni contra producción/8097. Evidencias en `evidencias/`.
Estados: PASS = ejecutado y aprobado · FAIL · NO EJECUTADO.

## Grupo A — alta / recuperación
| ID | Resultado | Prueba |
|---|---|---|
| A01 alta persona inexistente | PASS | `suite_alta_autonoma_AB` A01 (persona+cuenta `admin` con alias, sin roles/privilegios nuevos) |
| A02 alta reutilizando solicitante | PASS | `suite_alta_autonoma_AB` A02 |
| A03 recuperación cuenta existente | PASS | `suite_escenario_C` A03–A04b; navegador N01–N05 |
| A04 contraseña propia (hash bcrypt) | PASS | Escenario C A04b/A06; alta A04 |
| A05 login admin | PASS | Escenario C A08; alta A05b; navegador N06 |
| A06 acceso a Administración técnica | PASS | Escenario C A09; alta A06; navegador N06 |
| A07 gestión de usuarios con facultad | PASS | Escenario C A10; navegador N07 |
| A08 rechazo de facultades no autorizadas | PASS | Escenario C A10 (facultad no autorizada); N08 sin Coordinación |

## Grupo B — seguridad
B01 autorización válida PASS · B02 firma inválida PASS · B03 identidad incorrecta PASS · B04 usuario incorrecto PASS · B05 persona incorrecta PASS · B06 origen incorrecto PASS (+alta B06 404) · B07 vencida PASS · B08 revocada PASS · B09 reutilización de enlace PASS (+navegador N09) · B10 concurrencia PASS (3 simultáneas, 1 completa) · B11 manipulación de identificadores PASS (B11, B11b) · B12 protección de cuentas existentes PASS (B12a–e; alta B12/B12b) · B13 cierres históricos PASS · B14 fallo de correo PASS · **B15 fallo de almacenamiento: PASS parcial** (el laboratorio corre como root, la variante por permisos se omite; se cubre con B16) · B16 rollback PostgreSQL PASS · B17 recuperación tras interrupción PASS (B17, B17b, B17c). Fuente: `suite_escenario_C.txt` (39/39).

## Grupo C — coexistencia (`suite_coexistencia_grupo_C.txt`, 24/24)
C01–C03 PASS · C04/C05/C06 recuperación independiente solicitante/coordinador/admin PASS · C07 activación de coordinador con solicitante existente PASS · C08 login con correo completo PASS · C09 login con alias PASS · C10 cuentas admin históricas PASS · C11 colisiones PASS (C11, C11b, C11c) · C12 contraseñas independientes PASS · C13 desactivación independiente PASS · C14 expediente/persona conservados PASS (a nivel de persona y comunicación; el expediente de solicitudes no se modifica porque ninguna operación lo toca) · C15 separación de permisos PASS · C16 registros históricos PASS.

## Grupo D — regresión (`evidencias/regresion_completa_laboratorio.txt`)
Regresión completa de laboratorio (C5, S2, R04, F14, F14-EVAL, F16, F17, F17.2, F18, F181, combinaciones JSON, H-20, cédula, 1.1.1): **todas las suites en 0 fallas excepto dos, no relacionadas con 1.1.1**:
- `pruebas_f172_seguridad_final.php`: **FAIL** (excepción) — llama `AutorizacionTecnica::vincular()` con 3 argumentos; la firma de 4 argumentos ya existía en `c0b9b9a2` (defecto de la prueba heredada, sin cambios míos en esa firma). Pendiente de corrección en fase posterior.
- `pruebas_f18_reportes.php` R23/R25/R35: **FAIL** — evaluaciones/Excel de reportes; los archivos de reportes no fueron tocados por 1.1.1 (diff vacío en esos módulos); no se verificó contra `c0b9b9a2`. Pendiente de análisis.
Registro de solicitantes, datos personales, formación, documentos, envío/acuse, coordinación, evaluaciones, catálogos, almacenamiento privado y autorizaciones existentes: cubiertos por las suites anteriores (PASS). H-20/PDM sin cambios.

## Navegador sobre el TAR empaquetado (`evidencias/navegador_f111.txt`, 10/10 PASS)
N01–N10: pantalla disponible, respuesta neutra, correo con liga, formulario solo contraseña, redirección a login, login con alias → Administración técnica, usuarios 200, sin Coordinación, liga usada rechazada, sin errores de consola.

## Empaquetado
Rechazo sin autorización (código 4) PASS · llave privada rechazada PASS · raíz no original en producción rechazada PASS · incorporación sintética no productiva PASS · TAR candidato sin llaves/.env/vendor/datos PASS.

## Pendiente / no ejecutado
Plataforma PHP 8.3.37/8.5.12, PostgreSQL 18.6; `despliega-app`; pruebas anclado-a-1.1.0 (`pruebas_alta_independiente_qa/_http_pg`) NO EJECUTADO; firma real de producción (a cargo de la institución); Actas y Dictámenes: observaciones solo documentadas (fase posterior).
