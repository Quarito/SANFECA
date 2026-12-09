# Procedimiento de actualización controlada sobre el 8097 (respaldo, validación, despliegue, verificación y reversión)

**Alcance:** lo ejecuta el equipo institucional (**Claude no interviene el servidor**). Único ambiente de pruebas: **8097** (`/var/www/ANFECA_8097`). No se crea otro puerto, VirtualHost, instancia PostgreSQL ni servicio PHP-FPM; no se reinstala el entorno. Datos de partida **sujetos a comprobación previa**: PHP-FPM 8.5.12, PostgreSQL 18.6, modelo de 38 tablas; el paquete debe seguir siendo compatible con **PHP 8.3.37**. Reglas obligatorias: `docs/arquitectura/REGLAS_DESPLIEGUE.md`. Trabajo y respaldos bajo `/root/CERTIFICACION_ANFECA/`.
**El 8097 no es laboratorio de ensayo y error** (regla 11): este procedimiento se ensaya primero con el candidato ya probado; cualquier paso que falle detiene el proceso (regla 8).

## 0. Comprobación previa (solo lectura; antes de decidir)
```bash
APP_DIR=/var/www/ANFECA_8097 bash scripts/operacion/diagnostico_institucional.sh > /root/CERTIFICACION_ANFECA/diag_previo_$(date +%Y%m%d_%H%M).txt 2>&1
bash scripts/operacion/verificar_compatibilidad.sh        # PHP, extensiones (incluye openssl), PostgreSQL, testigo de commit, permisos
cd /var/www/ANFECA_8097 && php artisan anfeca:verificar-esquema      # contra el modelo vigente de 38 tablas
```
Registrar las versiones reales de PHP/PostgreSQL y el valor efectivo de `MAIL_MAILER` (no `log`/`array`), `APP_URL` (puerto 8097) y `SESSION_*` (`anfeca:acceso` del superusuario, solo lectura).

## 1. Respaldo (verificable, del mismo instante lógico)
Directorio nuevo `/root/CERTIFICACION_ANFECA/respaldo_8097_<fecha>/` (los scripts se niegan a sobrescribir):
| Elemento | Cómo |
|---|---|
| Código activo y **metadatos** (propietario, grupo, modo, contexto SELinux) | `tar --xattrs --selinux -cpf` del directorio activo **solo para el respaldo** + `stat -c '%U %G %a %n' -R`, `ls -lZR`, `getfacl -R` guardados aparte |
| PostgreSQL | `respaldo_coordinado.sh <dir_nuevo> --mantenimiento` (`pg_dump -Fc` + SHA-256) |
| Almacenamiento privado, JSON (`etapas_solicitud/`, `autorizacion_datos/`, `admin_inicializacion/`), documentos, acuses | incluidos por `respaldo_coordinado.sh`; verificar con `inventario_persistente.sh <salida>` |
| `.env` y `APP_KEY` | `--incluir-env` (copia 0600; secreto) — **no se modifica ni se sobrescribe** |
| Recursos Vite | `public/build/` dentro del respaldo de código + `verificar_recursos_vite.sh http://127.0.0.1:8097` |
| Configuración Apache y PHP-FPM | copia de `httpd/conf.d/*8097*`, `php-fpm.d/*` (solo lectura del original) |
Verificar el respaldo: SHA-256 (`RESPALDO.sha256`) y `snapshot_instalacion.sh <dir_nuevo>` (antes).

## 2. Validar el candidato FUERA del directorio activo (sin levantar otro servicio)
1. Extraer el candidato (`--no-same-owner --no-same-permissions`) en `/root/CERTIFICACION_ANFECA/candidato_1.0.9/` (**1.0.9 es solo una propuesta** hasta autorizar la liberación).
2. `find app config routes bootstrap -name '*.php' -exec php -l {} \;`; `scripts/operacion/escaneo_compatibilidad_php.php` y `compat_php_lock.php` (compatibilidad 8.3.37/8.5.12); `composer.lock` y `package-lock.json` sin cambios frente a 1.0.8.
3. `php scripts/operacion/autorizacion_admin/emitir_autorizacion.php verificar --dir=<candidato>/autorizacion_admin --app-url=http://<host>:8097` → firma válida, **origen coincide**, huella de catálogo.
4. Validación de solo lectura con una copia temporal del `.env` (0600, **se borra al terminar**): `php artisan route:list`, `anfeca:verificar-esquema`, `anfeca:admin-estado` (reporta la ventana «no iniciada»; en consola no la inicia).
5. Comparar huellas del candidato con el código activo (`comparar_inventarios.sh`) y listar **archivos residuales nuevos** para la reversión (regla 9).

## 3. Despliegue (habitual, sin operaciones adicionales para el responsable)
Mantenimiento corto → copiar el contenido con los atributos del destino (`cp` sin `-a` / `install -m`; **sin** tocar `.env`, `storage/`, almacén privado) → propietarios, modos 755/644 en `public/` → `restorecon -Rv public/` → `config:clear/route:clear/view:clear` con ruta absoluta y usuario de la aplicación → recursos Vite 200 → salir de mantenimiento. **No** se ejecuta ningún Artisan, SQL ni edición del `.env` para la activación del Admin.
**La ventana de 24 h comienza con la primera solicitud web posterior** (incluida una sonda de salud): coordinar para activar **de inmediato** y no desplegar la víspera.

## 4. Verificación posterior
`validar_posterior.sh <inventario_previo.sha256>` (datos persistentes intactos) · HTTP 200 de `/login`, `/coordinacion`, `/activacion-admin` y recursos · `anfeca:verificar-esquema` = 0 diferencias · activación según `INICIALIZACION_ADMIN_C01.md` §6 con la identidad de **pruebas-8097** (verificar la **recepción real** del correo) · matriz `MATRIZ_ACEPTACION_8097.md` (columna «Institucional»).

## 5. Reversión (verificable)
1. `php artisan down`; restaurar archivos **y metadatos** desde el respaldo; retirar los residuales listados (`app/Services/Admin/{InicializacionAdmin,AutorizacionInicialAdmin}.php`, `app/Http/Middleware/IniciarVentanaActivacion.php`, controlador/vistas/componente de activación, `autorizacion_admin/`, `app/Logging/`, rutas `activacion-admin/*`).
2. Si la activación creó el Admin y los 5 registros de catálogo, y se desea volver a su estado previo: restaurar la base con `restaurar_coordinado.sh <respaldo> <base_nueva> <almacen_nuevo> --confirmo-restaurar` y el intercambio manual autorizado; o borrar cuenta/persona/comunicación y las 5 filas (`PROPUESTA_INICIALIZACION_ADMIN.md` §5) y **la marca** `admin_inicializacion/*` del almacén (reabre la inicialización solo por decisión explícita).
3. `.env`, `APP_KEY` y almacén privado **no se tocan** en la reversión salvo restauración coordinada autorizada.
4. Verificar: `validar_posterior.sh`, HTTP 200, `anfeca:verificar-esquema`, `comparar_inventarios.sh` (nada faltante ni modificado).
