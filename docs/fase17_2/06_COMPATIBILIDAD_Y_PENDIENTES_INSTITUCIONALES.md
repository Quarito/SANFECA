# Fase 17.2 · Compatibilidad realmente probada y validaciones pendientes

## Entorno de laboratorio (versiones REALES)
| Componente | Versión probada | Versión institucional objetivo | Estado |
|---|---|---|---|
| PHP | 8.3.6 (CLI, NTS) | 8.3.37 y 8.5.12 | **No probado** en 8.3.37 ni en 8.5.12: validación institucional pendiente. |
| PostgreSQL | 16.15 | 18.6 | **No probado** en 18.6: validación institucional pendiente (testigo de commit `pg_xact_status`, `has_table_privilege`, catálogos del sistema). |
| Node (build Vite) | 22.x | el del servidor | Compilación local; el candidato recompila `public/build`. |
| Laravel | 13 (según `composer.lock`) | igual | Sin cambios de dependencias (sin `composer update`; `composer.lock` y `package-lock.json` intactos). |

## Análisis estático para PHP 8.4/8.5
`php scripts/operacion/escaneo_compatibilidad_php.php`: 225 archivos revisados; los 10 avisos son **falsos positivos** (acentos graves dentro de comentarios y cadenas; `mixed $x = null` no es nulable implícito). No hay `utf8_encode`, `strftime`, interpolación `${}` ni casts no canónicos. **Esto no sustituye ejecutar la suite en 8.3.37 y 8.5.12.**

## Uso de OpenSSL
La autorización técnica usa RSA-SHA256 con `openssl_*` (sin `sodium`, sin dependencias nuevas). `scripts/operacion/verificar_compatibilidad.sh` comprueba la extensión en el servidor.

## Pendientes de validación institucional
1. Ejecutar `scripts/operacion/verificar_compatibilidad.sh` y la suite de regresión en PHP 8.3.37, PHP 8.5.12 y PostgreSQL 18.6.
2. `anfeca:auditar-catalogos` y `anfeca:verificar-liberacion` en 8097 (solo lectura): contenido real de los catálogos.
3. Colocar `config/institucional/llave_publica_admin.pem` y emitir las autorizaciones (inicial y, en su caso, por cuenta).
4. Diagnóstico del caso real del superusuario (`anfeca:acceso <identificador>`).
5. Decisión de conciliación de datos (documento 04) y de los 4 certificados históricos sin evaluación (documento 09).
6. Confirmar `MAIL_MAILER` real y la configuración de sesión/cookie frente a `APP_URL`.
7. Fijar `ANFECA_AUTORIZACION_JSON=true` (con testigo de commit disponible) **antes** de recibir autorizaciones nuevas de datos personales: sin ello se rechazan (no hay recurso a PostgreSQL). Es decisión del responsable institucional; el código no cambia interruptores.
8. Confirmar que 8097 conserva las asignaciones `rol_privilegio` confirmadas (superusuario→1,2,3; coordinador→1,2; admin→4): si faltan, el acceso se deniega (`SIN_PRIVILEGIO_ASIGNADO`).
9. Definiciones institucionales pendientes: privilegio `admin_usuarios`, asignación del participante (solicitante), futuro de los 5 solicitantes con `DATOS_AUTORIZADOS`, catálogos NO_DISPONIBLES (`18_MATRIZ_DOMINIOS.md`), `espr_estado`.
