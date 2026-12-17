# Matriz de pruebas RC4 (resultados reales)

**Todo lo ejecutado es de LABORATORIO** (PHP 8.3.6, PostgreSQL 16.15, Chromium, `php -S`, correo por transporte `log`/`array`, base poblada de laboratorio). **Nada se ejecutó en infraestructura institucional** (8097/060). Candidato probado: `certificacion_anfeca-1.1.1-plan-d-rc4-qa.tar.gz` SHA-256 `a528720ed94b046f930ac3544d2cfb9b41f1587d49b84c298917e51cd09edb9e` — **el mismo archivo** que se entrega (no el directorio de desarrollo).

## Confirmaciones solicitadas
| # | Confirmación | Resultado | Evidencia |
|---|---|---|---|
| 1 | El superusuario genera altas sucesivas sin depender de otro administrador | **PASS (lab)**: 2 altas en navegador (A9–A10) y 3 + 1 concurrentes sin administradores (D09a/b) | `aceptacion_produccion.txt`, `banco_cero_admin.txt` |
| 2 | Quitar emisores preconfigurados no afecta autorizaciones, revocaciones ni cierres históricos | **PASS (lab)**: administrador histórico (plan C) conserva acceso (W20); administrador con revocación histórica sigue **sin** acceso (W20b); cierre del Plan A y archivos privados preexistentes idénticos (comparador); revocaciones por cuenta respetadas (B08b) | `preservacion_redespliegue_navegador.txt` |
| 3 | El TAR definitivo reproduce la prueba principal | **PASS (lab)**: 16/16 con el TAR entregado, instalado en release nuevo con `APP_ENV=production` | `aceptacion_produccion.txt` (`== Candidato: a528720e…`) |
| 4 | El despliegue conserva BD, configuración y almacenamiento privado | **PASS (lab)** en base poblada aislada: ninguna fila preexistente borrada/alterada (salvo la cuenta recuperada autorizada), estructura/permisos/secuencias/configuración/archivos privados idénticos; redespliegue del mismo TAR 6/6 sin cambios. **Copia real del 8097: NO EJECUTADO** | `preservacion_redespliegue_navegador.txt`, `snap*/` |
| 5 | Publicación en GitHub (resultados, commits, archivos, TAR, SHA-256, manifiesto verificado) | Ver Issue #30 y rama `integracion/anfeca-1.1.1-plan-d-rc4`; manifiesto: `MANIFIESTO VERIFICADO` tras extraer el TAR (huella recalculada = declarada) | `manifiesto_verificado_tras_extraer.txt`, `sha256_tar.txt` |

## PRUEBA PRINCIPAL (§13/§21) — navegador real, HTTP, `APP_ENV=production`, TAR instalado
Escenario verificado antes de empezar (P0/P1): superusuario nacional operativo, **0** administradores, **0** vínculos, **sin** `emisores.json`, Plan A cerrado, destinatario inexistente, sin variables ni configuración de laboratorio. Pasos 1–18: **16/16 PASS** (A1–A14 + P0/P1). Control negativo: el TAR **RC3** en el mismo escenario **FALLA** (no aparece «Altas administrativas»): `control_negativo_rc3_aceptacion.txt`.

## Bloques solicitados
| Bloque | Resultado (laboratorio) | Fuente |
|---|---|---|
| A01–A07 alta (primera sin admin, segunda, inexistente, solicitante existente, coexistencia, recuperación, acceso efectivo) | PASS | navegador A4–A11; `banco_integrado.txt` T01–T04, T20 |
| B01–B10 autorización | PASS (B01 nacional activo; B02 regional; B03 solicitante; B04 sin sesión; B05 inactivo; B06 contraseña incorrecta; B07 autoinvitación; B08 revocación expresa; B09 ausencia de administradores no la elude; B10 sin privilegios técnicos) | `banco_cero_admin.txt` |
| C01–C10 invitaciones (envío, válido, expirado, token/correo incorrecto, renovación, revocación, consumo único, reutilización, rehabilitación sin reactivar) | PASS | `banco_integrado.txt` T07–T10, T19; `banco_concurrente_obs_e01.txt` E04–E08, E11; `banco_cero_admin.txt` C10 |
| D01–D10 concurrencia/transacciones (procesos con conexión PostgreSQL propia) | PASS (D01, D02, D09 en `banco_cero_admin`; D03/D04 retiro/revocación vs alta/emisión: E02, E03, E11e; D05–D08: T12–T14, E09; D10 integridad) | `banco_concurrente_obs_e01.txt` 25/25, `banco_cero_admin.txt` 18/18 |
| E01–E10 preservación | PASS (lab, base poblada): estructura, registros, cuentas, autorizaciones privadas, revocaciones, cierres, expedientes/documentos/catálogos (conteos), configuración, reinstalación idempotente | `preservacion_redespliegue_navegador.txt` |
| F navegador (login real, menú, Vue, validaciones, pendientes/consumidas/invalidadas/revocadas, renovaciones, cierre de sesión, perfiles independientes, JS) | PASS 26/26 (+16/16 de la prueba principal) | `preservacion_redespliegue_navegador.txt` |

## Regresión completa de laboratorio (`regresion_completa_laboratorio.txt`, 56 suites)
Todas las suites en 0 fallas **excepto** 3 expectativas de menú que dejaron de ser ciertas por OBS-D02 (el superusuario nacional ve ahora «Altas administrativas»): `F14-01` (3 ejecuciones) y `F16-05` (bandera apagada/activa). Se actualizaron las pruebas (no el código) y se **re-ejecutaron**: F14 31/0, F16 10/0 y 18/0, combinaciones JSON 0 fallas (`reejecucion_menu_f14_f16.txt`). Incluye planes A, B y C, R04, f172_seguridad_final, f18_reportes (corregidas en RC3), OBS-E01 25/25.

## Compilación y paquete
Vite compila y el TAR incluye 458 archivos (391 de código con huella), sin `.env`, llaves `.pem`, `.sql`, `.dump`, `.log`, `node_modules`, `tests`, `scripts` ni arneses (0 hallados) y sin rastro de emisores preconfigurados (0 coincidencias). `VERSION_CANDIDATO.json` generado con `VersionCandidato` y verificado tras extraer: **MANIFIESTO VERIFICADO**; con una alteración a propósito el verificador la detecta.

## NO EJECUTADO / pendiente institucional
PHP 8.5.12 y 8.3.37 · PostgreSQL 18.6 · SMTP institucional real · Apache/PHP-FPM/SELinux/TLS · `despliega-app` real · copia real del 8097 · aceptación funcional en 8097 (procedimiento en `02_ACEPTACION_8097.md`) · verificación del socket PHP-FPM tras reinicio (`verificar_despliegue_http.sh`, entregado pero solo validada su sintaxis).
