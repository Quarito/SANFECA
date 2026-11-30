# Resultados del TAR definitivo · ANFECA_SISTEMA_FINAL.tar.gz

| Dato | Valor |
|---|---|
| SHA-256 del TAR | `0e165683aa86ebc49a9ea7e3ca9abbf59718bfe86e9c4e6fa4368411c78ec02d` |
| Commit del código empaquetado | `e35c5f3b77c60fe7b65d76b696895d78ed7f622e` |
| Base | `certificacion_anfeca` (PostgreSQL 18.6, 38 tablas, firma `38|190|38|38|38|98`, datos **ficticios**) |
| Rol de la aplicación | `anfeca_app`: sin superusuario, sin ser propietario, con privilegios otorgados a mano con `permisos_minimos_rol_operativo.sql` |

Este **mismo archivo** (verificado con `sha256sum -c` antes de cada instalación) se instaló desde cero con `instalar_anfeca.sh` en contenedores limpios con Apache 2.4 y PHP-FPM reales. No se reconstruyó después de las pruebas.

## Instalación desde cero

| Verificación | PHP 8.5.4 | PHP 8.4.11 |
|---|---|---|
| `--verificar` (requisitos, extensiones, puerto, conexión, huellas) | Aprobado | Aprobado |
| Extracción y `HUELLAS_APLICACION.txt` | Aprobado | Aprobado |
| `anfeca:verificar-esquema --referencia=fisica` | Sin diferencias | Sin diferencias |
| `verificar_instalacion.php` (catálogos, privilegios mínimos completos, sin privilegios de más) | Verificada | Verificada |
| `.env`, `.git`, `vendor`, `storage`, `composer.json`, `artisan`, SQL, `.bak` | 403 | 403 |
| Límites efectivos de PHP-FPM: 20 MB → 419; 30 MB → 413 (Apache) | Aprobado | Aprobado |
| `/restablecer` conserva `Referrer-Policy: no-referrer` | Aprobado | Aprobado |
| Recursos Vite, Vue y PDF.js (200, MIME, SHA-256) | Aprobado | Aprobado |
| VirtualHost y pool ajenos sin cambios | Aprobado | Aprobado |
| Respaldo inicial (0600 con SHA-256) | Creado | Creado |

## Suites funcionales (sobre la instalación anterior)

| Suite | PHP 8.5 | PHP 8.4 |
|---|---|---|
| AUD-003/AUD-010 | 9/9 | 9/9 |
| H-023 a H-027 | 27/27 | 27/27 |
| H-020 | 11/11 | 11/11 |
| H-013 a H-019 | 54/54 | 54/54 |
| Navegador (Chromium) | 44/44 | 44/44 |
| Recuperación y seguridad (sin Password Broker) | 10/10 | 10/10 |
| **Total** | **155/155** | **155/155** |

## Publicación, recuperación y casos negativos (PHP 8.5)

- Instalar sobre una instalación existente: **se detiene** (no sobrescribe el VirtualHost).
- `--publicar` pasa de 127.0.0.1 a la dirección pública: deja de responder en la local y responde en la pública.
- `desinstalar_anfeca.sh`:
  - la simulación no cambia nada;
  - `--ejecutar` retira solo su VirtualHost y su pool y mueve `APP_DIR` a respaldos, sin tocar los ajenos ni la base;
  - después se reinstala sin problemas.
- Base inexistente: **se detiene** sin crear nada.
- Base con una nulabilidad distinta (`certificado.cert_id_evaluacion` NULL en una copia de laboratorio): **se detuvo** en `verificar-esquema`, sin VirtualHost ni pool. **Superado por H-INST-002** (entrega de producción ANFECA-2027-1.0.0): esa nulabilidad está autorizada y el verificador la acepta.

## Revisión del contenido del TAR (incluido el TAR interno de la aplicación)

- **Sin** `.env`, `APP_KEY`, llaves, contraseñas, `.git`, `node_modules`, registros, `.sqlite` ni respaldos.
- **Sin** pruebas, seeders, sembrado de laboratorio, expedientes ni sesiones.
- Sin otros archivos comprimidos dentro. `scripts/` de la aplicación solo contiene los 2 archivos del verificador de esquema.
- `Convocatorias.php` usa la fecha real del servidor (sin excepción temporal). La fecha límite es fija: 26/02/2027.

## No probado (pendiente institucional)

- **AlmaLinux 9 y SELinux** (enforcing, `semanage`, `restorecon`, booleanos): sus repositorios no fueron accesibles. Se usó Ubuntu 26.04 y 25.10 con Apache y PHP-FPM.
- **HTTPS/TLS** (la plantilla lo admite; no hubo certificado de prueba) y **SMTP real**: condiciones para la apertura pública.
- Las modalidades secundarias (actualización de 8095 y 8090) no se repitieron con este TAR. Su última validación fue con el TAR `92709ea6…` (`RESULTADOS_PRUEBAS_FINAL.md`). El kit de 8095 de este paquete agrega `HUELLAS_LOCALES_POSTERIORES.txt` (AppServiceProvider.php **cambia a propósito**).

Evidencias: `docs/anfeca/evidencias_final/instalacion_desde_cero/`.
