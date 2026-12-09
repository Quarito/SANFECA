# F17 · Instalación y reversión (candidato de pruebas — NO PRODUCCIÓN; no se generó TAR)

Sin migraciones, DDL, cambios de catálogo, `composer update` ni dependencias nuevas; `composer.lock` y `package-lock.json` sin cambios. El TAR institucional lo construye la institución en su servidor (reglas de empaquetado, permisos y almacenamiento). Aplican `docs/arquitectura/REGLAS_DESPLIEGUE.md` y `docs/arquitectura/CONTROL_LIBERACION.md`.

## Antes de instalar (solo lectura)
1. Respaldo coordinado de archivos **y metadatos**, `.env` (no se sobrescribe; `APP_KEY` no cambia), almacén privado y PostgreSQL.
2. `php /ruta/artisan anfeca:acceso <correo del superusuario>` (clase del hash, estatus, privilegios).
3. `php /ruta/artisan anfeca:autorizacion estatus` (cuentas administrativas con el valor histórico; decisión de `DECISION_CUENTAS_ADMINISTRATIVAS_HISTORICAS.md`).
4. `php /ruta/artisan anfeca:verificar-esquema --referencia=oficial|fisica` y `anfeca:auditar-modelo` (diferencias frente a la base real).
5. Confirmar `MAIL_MAILER` real (H-F17-12).

## Instalación (sin `cp -a`)
1. Extraer en directorio nuevo (`tar --no-same-owner --no-same-permissions`), copiar con `cp`/`install -m`, fijar propietario del servicio web y modos 755/644 en `public/` y `public/build/` (no heredar 700/600).
2. Artisan con ruta absoluta y usuario autorizado: `config:clear`, `route:clear`, `view:clear`.
3. Validar **todos** los recursos de `public/build` por HTTP (`scripts/operacion/verificar_recursos_vite.sh`) antes de dar por publicado el manifiesto; HTTP 200 de `/login`, `/coordinacion` y los recursos.
4. Valores predeterminados sin cambios: `ANFECA_ETAPAS_JSON=false`, `ANFECA_AUTORIZACION_JSON=false`, `ANFECA_DICTAMENES_DEMO=false`.
5. Módulo Admin: **no se activa solo**. Requiere que la institución registre `admin`/privilegios (`PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md`); después `anfeca:admin-alta` (`PROCEDIMIENTO_ADMIN_ALTA_Y_RECUPERACION.md`).

## Reversión
1. Restaurar archivos y metadatos desde el respaldo; **retirar los residuales** que no existían antes: `app/Services/Admin/`, `app/Http/Controllers/Admin/`, `app/Http/Middleware/{AccesoAdmin,ReautenticacionAdmin,ParametrosNumericosAcotados}.php`, `app/Services/Anfeca/{AutorizacionDatos,Autenticacion/DiagnosticoAcceso}.php`, `app/Console/Commands/{AccesoAnfeca,AdminAltaAnfeca,AuditarModeloAnfeca,AutorizacionAnfeca}.php`, `config/anfeca_admin.php`, `resources/views/admin/`, `resources/js/components/admin/`, y los recursos compilados de `public/build/assets` ajenos al manifiesto restaurado; `config:clear`, `route:clear`, `view:clear`.
2. Si se activó `ANFECA_AUTORIZACION_JSON` y se volverá al código anterior: **antes**, `anfeca:autorizacion exportar-a-legado` (simulación) y `--aplicar` (ver `PROPUESTA_TRANSICION_Y_REVERSION.md`); conservar `autorizacion_datos/`.
3. Hashes `$2a$/$2b$` normalizados a `$2y$` por el acceso: compatibles hacia atrás (el código anterior los lee como `$2y$`).
4. Cuentas administrativas con el valor histórico: el código anterior restablece el bloqueo previo de las regionales.
5. Verificar HTTP 200 (login, Coordinación, recursos) tras revertir.
