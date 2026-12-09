# Fase 17.2 · Plan de instalación y reversión sobre 8097

**Regla principal:** el desarrollo se adapta al modelo y a los catálogos institucionales, nunca al contrario. Este plan **no crea roles, privilegios, asignaciones ni valores de catálogo**, no ejecuta migraciones ni seeders institucionales y no modifica permisos PostgreSQL. **No se generó TAR**: la institución construye `certificacion_anfeca-1.0.9.tar.gz` con su procedimiento.

## Prerrequisito institucional: el rol `admin` (ID 4)
La aplicación **no crea** el rol admin. En 8097 el rol 4 ya existe. En cualquier otro ambiente, la institución lo registra (operación autorizada) **antes** de activar el perfil técnico; sin él la activación se niega (`rol_admin_no_existe`). Ninguna otra fila de catálogo se agrega.

## 0. Antes de instalar (solo lectura; sin `DELETE/UPDATE/TRUNCATE/ALTER` ni reinicio de secuencias)
1. Respaldo coordinado de archivos y metadatos, `.env` (no se sobrescribe; `APP_KEY` no cambia), almacén privado y PostgreSQL.
2. `php artisan anfeca:version` → versión verificable del código instalado.
3. `php artisan anfeca:auditar-catalogos --exportar=…` → exportación **de solo lectura** del contenido de los 15 catálogos protegidos con `--exportar=/ruta/antes.json` (no sobrescribe; es el «antes» del control). Código de salida: 0 verificado · 1 hallazgos · 2 sin conexión · 3 referencia ilegible · 4 NO VERIFICABLE.
4. `php artisan anfeca:verificar-esquema` (modelo institucional vigente de 38 tablas).
5. `php artisan anfeca:acceso <identificador del superusuario>` → diagnóstico (rol, estatus, persona, hash, destino, sesión).
6. Confirmar `MAIL_MAILER` real (no `log`/`array`).

## 1. Instalación
1. Extraer el paquete en un directorio nuevo (`tar --no-same-owner --no-same-permissions`), copiar con `cp`/`install -m`, propietario del servicio web y modos 755/644 en `public/` y `public/build/`.
2. `php /ruta/artisan config:clear && route:clear && view:clear`.
3. Validar **todos** los recursos de `public/build` por HTTP (`scripts/operacion/verificar_recursos_vite.sh`), `/login` y `/coordinacion` con HTTP 200.
4. Predeterminados del paquete (el código **no cambia interruptores**): `ANFECA_ETAPAS_JSON=false`, `ANFECA_DICTAMENES_DEMO=false`. **Autorización de datos personales:** el único mecanismo de escritura es el JSON de `AutorizacionDatos`; requiere `ANFECA_AUTORIZACION_JSON=true` en el `.env` (lo fija el responsable institucional tras la aceptación) y almacenamiento privado persistente incluido en el respaldo. Con la bandera apagada **las nuevas autorizaciones se rechazan con un mensaje claro** (no hay recurso a PostgreSQL ni se escribe `DATOS_AUTORIZADOS`); la lectura de los 5 casos históricos y el bloqueo de sus datos siguen funcionando. Diagnóstico → Auditoría muestra «configurada → efectiva».
4b. **Privilegios institucionales:** la autorización efectiva requiere que `rol_privilegio` conserve las asignaciones confirmadas (superusuario→1,2,3; coordinador→1,2; admin→4). Si una asignación faltara, el acceso se **deniega** y `anfeca:acceso <identificador>` informa `SIN_PRIVILEGIO_ASIGNADO`; la aplicación no la crea. Verificación de solo lectura previa: `anfeca:auditar-catalogos` (clases `AUTORIZADO` / `FALTANTE`).
5. **Llave pública institucional:** la institución coloca `config/institucional/llave_publica_admin.pem` (la llave privada permanece en la institución). Sin ella, ninguna autorización técnica es válida (denegación por defecto).
6. `php artisan anfeca:verificar-liberacion --antes=<archivo exportado en 0.3>` → debe terminar en **0** (sin escrituras a catálogos, sin objetos nuevos, integridad referencial y permisos sin cambios). En 8097 se espera código **1** mientras existan los valores no institucionales (rol 4, privilegios 4/5, organismos duplicados): son **hallazgos de datos**, no de código, y se resuelven con la propuesta separada (documento 04), nunca con el instalador.

## 2. Activación del perfil técnico (opcional, firmada)
- **Admin técnico = rol institucional `admin` (ID 4) con autorización explícita, diferenciada y firmada, validada en backend en cada operación.** Sin privilegios artificiales; el superusuario nacional no obtiene facultades técnicas y el admin no obtiene facultades académicas.
- Autorización inicial (ventana ≤ 24 h, origen = `APP_URL`, facultades `tecnico`/`usuarios`): la emite la institución con `scripts/operacion/autorizacion_admin/emitir_autorizacion.php firmar …` y se coloca en `autorizacion_admin/`. La activación vincula la cuenta en el **almacén privado** (`admin_tecnico/cuenta_<id>.json`); no escribe en catálogos.
- Autorización para una cuenta con rol admin ya existente: `emitir_autorizacion.php autorizar-cuenta …`.
- Revocación: `php artisan anfeca:admin-revocar <usuario> --motivo=…` (solo quita facultades; sin firma).

## 3. Validación posterior
`scripts/operacion/validar_posterior.sh`, `anfeca:verificar-liberacion` (después), comparación de inventarios (`comparar_inventarios.sh`) y huellas del almacén privado.

## 4. Reversión
1. Restaurar archivos y metadatos desde el respaldo; retirar residuales que no existían antes: `app/Services/Admin/{AutorizacionTecnica,AuditoriaAdmin,VersionCandidato}.php`, `app/Services/Anfeca/Autenticacion/ResolucionIdentificador.php`, `app/Console/Commands/{VerificarLiberacionAnfeca,AdminRevocarAnfeca,VersionAnfeca}.php`, `config/institucional/`, `database/referencia_institucional/`.
2. La base **no requiere reversión**: esta versión no escribe en catálogos ni crea objetos. Las cuentas creadas por la activación (persona/usuario/comunicación) son datos operativos: si se decide retirarlas, se hace con un procedimiento institucional explícito, no automático.
3. Almacén privado: conservar `admin_tecnico/` y `auditoria_admin/` (evidencia); no se borran en la reversión.
4. Verificar HTTP 200 (login, Coordinación, recursos).
5. Autorizaciones JSON ya registradas (`autorizacion_datos/`) se conservan: son evidencia; el código anterior las ignoraría y los datos volverían a quedar editables, por eso se restaura el almacén privado coordinado con la base (`anfeca:autorizacion tras-restauracion`).

## 5. Lo que este plan NO hace
Reiniciar secuencias, ejecutar migraciones/seeders institucionales, modificar permisos PostgreSQL, usar propietarios para ocultar permisos, deshabilitar restricciones, sanear datos automáticamente, intervenir 8097 o producción.
