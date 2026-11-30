# Resultados de pruebas · entrega final (30/11/2026)

**Laboratorio:** contenedores con PHP 8.5.4 y 8.4.11, PostgreSQL 18.6 y Chromium al 100 % de zoom. La base de laboratorio se restauró desde `anfeca_modelo_38_tablas_vigente.sql` (estructura institucional real), con catálogos institucionales y datos ficticios. **No se probó en AlmaLinux, Apache, PHP-FPM ni SELinux reales.**

## A. Instalación nueva desde `aplicacion/anfeca_aplicacion.tar.gz` del paquete candidato (PHP 8.5)

| Prueba | Resultado |
|---|---|
| Integridad del TAR y `SHA256SUMS` interno | Correcta |
| `/login` | 200 |
| Recursos Vite y PDF.js por HTTP (200, MIME y SHA-256) | Correctos |
| `anfeca:verificar-esquema --referencia=fisica` | 38/38 tablas, 190/190 atributos, 38/38 FK, 98 índices, sin diferencias |
| Catálogo y privilegios (H-015, H-019) | Verificados |
| H-023 a H-027 (HTTP + PostgreSQL) | 27/27 |
| H-020 | 11/11 |
| Regresión H-013 a H-019 | 54/54 |
| Navegador (cuatro resoluciones, captura y consulta) | 44/44 |
| Recuperación de contraseña (seguridad) con el código SMTP integrado | 10/10 |

## B. Actualización de la réplica de 8095

**Estado de partida:** `f44eca0` y `manifest.json` `7c2c20ec…`, con los archivos SMTP reales de 8095 y la excepción local de convocatoria.

| Prueba | Resultado |
|---|---|
| `verificar_compatibilidad_8095.php` | «compatible» (38 tablas, organismo, privilegios) |
| Simulación | 18 sustituciones |
| Aplicación | Respaldo sellado. `EnlaceRecuperacion.php`, `config/mail.php` y `Convocatorias.php` (excepción) con huella intacta. `AppServiceProvider.php` integrado (anfeca-smtp y scoped) |
| H-023 a H-027 | 27/27 (con `upload_max_filesize` de la plantilla institucional; con el valor de 2 MB por omisión de PHP fallan los PDF de exactamente 5 MB) |
| H-020 | 11/11 |
| Navegador | 44/44 |
| H-013 a H-019 con la excepción activa | 44/49. Las 5 fallas son H-014 «futura», porque la excepción simula que la convocatoria ya está abierta |
| H-013 a H-019 sin la excepción | 54/54 |
| Reversión | 0 diferencias con `f44eca0`; archivos nuevos retirados; locales intactos; `/login` 200 |

## C. Actualización de la réplica de 8090 (`923ad5d` con modificaciones locales, PHP 8.4)

| Prueba | Resultado |
|---|---|
| Simulación | Preimágenes correctas, sintaxis PHP 8.4, catálogo y privilegios |
| Aplicación | `/login` 200, nueve recursos Vite, `/.env` 404, esquema sin diferencias |
| H-023 a H-027 | 27/27 |
| H-020 | 11/11 |
| Navegador | 44/44 |
| Reversión | 0 diferencias con `923ad5d`; fecha simulada y corrección del histórico intactas |

## Otras pruebas

| Prueba | Resultado |
|---|---|
| Paridad PHP/JS de H-016 | 54/54 (PHP 8.4 y 8.5) |
| Lint de PHP 8.4 y 8.5 | 0 errores |
| PHPUnit | 8/8 |
| `vendor/` | Exige PHP 8.4.1 o superior; `check-platform-reqs` correcto con PHP 8.5 |

Las salidas completas están en `docs/evidencias/` (`validacion_paquete/val_nueva`, `val_8095`, `val_8090`).

## No ejecutadas

- Instalación nativa en AlmaLinux con Apache, PHP-FPM y SELinux.
- Envío SMTP real.
- HTTPS.

Deben ejecutarse en 8095 con los comandos de `LEEME.md`.

## Validación del TAR final entregado (SHA-256 32d3c51a6f8dfac716115e8b6e5bf172a36e3263bfa055e49efc39e975c85753)

Este documento, dentro del TAR, describe la validación del paquete candidato. El TAR final se generó del mismo commit, con estas diferencias:
- `vendor/` sin `tests/` ni `.github/` de las dependencias.
- Sin `entregas/`, `CLAUDE.md`, `AGENTS.md` ni `__pycache__`.

Con **ese archivo exacto** se volvió a ejecutar:

| Modalidad | Resultado |
|---|---|
| Instalación nueva | H-023 a H-027 27/27; H-020 11/11; H-013 a H-019 54/54; navegador 44/44; recuperación 10/10 (146/146) |
| Actualización de 8095 | Compatible; 18 sustituciones; 27/27, 11/11 y 44/44; reversión limpia; archivos locales intactos |
| Actualización de 8090 (PHP 8.4) | 27/27 y 11/11; reversión limpia; archivos locales intactos |

Evidencias: `evidencias_final/validacion_tar_final/`.

**Nota.** El generador de CURP ficticias de las pruebas se ajustó para no repetir prefijos de RFC (colisión aleatoria en la base de laboratorio); no es un cambio del producto.

## Validación del TAR definitivo con AUD-003 y AUD-010 (SHA-256 92709ea601b8e20f0ef08c59da661f0f71a0da8d2ff0bc5fe717ae1bcfb29c1c)

| Modalidad | Resultado |
|---|---|
| Instalación nueva (PHP 8.5) | Verificadores: `/login` 200, recursos Vite, esquema 38/38 sin diferencias, catálogo y privilegios. AUD-003/010 9/9; H-023 a H-027 27/27; H-020 11/11; H-013 a H-019 54/54; navegador 44/44; recuperación 10/10 (**155/155**) |
| Actualización de 8095 | Compatible; 20 sustituciones (incluye `VerificarEsquemaOficial.php` y el esquema de referencia); `anfeca:verificar-esquema` sin diferencias dentro de 8095; AUD 9/9, 27/27, 11/11 y 44/44; reversión limpia; SMTP local y excepción de convocatoria intactos |
| Actualización de 8090 (PHP 8.4) | Esquema sin diferencias; AUD 9/9, 27/27 y 11/11; reversión limpia; archivos locales intactos |
| Variante AUD-010 | Con `certificado.cert_id_evaluacion` NULL, el verificador no reporta diferencias; un cambio de tipo en esa columna sí se reporta |

Evidencias: `evidencias_final/validacion_tar_definitivo/`.
