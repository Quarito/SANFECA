# Fase 18 · Activación administrativa: causa raíz, solución y diseño (1.1.0)

Incidencia: [Quarito/SANFECA#27](https://github.com/Quarito/SANFECA/issues/27). Rama: `integracion/anfeca-1.1.0-recuperacion-admin` (parte de `c9336c8`, código validado `6f12a35`).
No se intervino en producción ni en 8097. Todo lo aquí descrito se comprobó en el laboratorio (PHP 8.3.6, PostgreSQL 16.15) con datos y llaves ficticias.

## 1. Causas comprobadas

| Incidencia | Causa | Cómo se comprobó |
|---|---|---|
| INC-01 `sin_autorizacion_en_el_paquete` | La autorización firmada y la llave pública vivían en `autorizacion_admin/` y `config/institucional/`. El despliegue (`despliega-app`, no modificable) no conserva directorios adicionales de la raíz. | Revisión de código + suite `F18A-01..04`: con `config/anfeca_institucional.php` (valores incorporados) la autorización es válida **sin** directorio. |
| INC-03 «activación cerrada» sin usuario en PostgreSQL | `InicializacionAdmin::completar()` escribía el vínculo JSON (`admin_tecnico/cuenta_<id>.json`) **dentro** de la transacción y después verificaba el acceso. Si la verificación fallaba (p. ej. el rol `admin` sin la asignación `admin_tecnico`, que mi integración de privilegios de la 1.0.9 exige), PostgreSQL se revertía pero el archivo permanecía. `cerrada()` trataba cualquier `cuenta_*.json` como activación concluida. | **Reproducción** `reproducir_f18_inc03.php` sobre el código 1.0.9: `resultado=error_de_activacion usuarios_creados=0 vinculos_json=1 estado_abierta=false motivo=inicializacion_cerrada`. |
| INC-02 `rol_admin_no_existe` / asignación | La activación no verificaba la asignación `admin_tecnico` antes de escribir. | Con el código 1.1.0 el mismo escenario produce `rol_admin_sin_privilegio` **antes** de escribir nada (`F18A-40`). |

## 2. Solución

1. **Autorización incorporada** (`config/anfeca_institucional.php`, Base64, vacío en Git). `AutorizacionInicialAdmin::documento()` lee primero la configuración y, como respaldo, el archivo del directorio configurado; `AutorizacionTecnica::llavePublica()` usa la llave de laboratorio (solo local/testing) → llave incorporada → archivo. Compatible con `config:cache`. La llave **privada** nunca se acepta (`incorporar_autorizacion.php` la rechaza). Procedimiento: `03_PROCEDIMIENTO_INCORPORACION_AUTORIZACION.md`.
2. **Consistencia PostgreSQL ↔ JSON** (sin tablas nuevas):
   * *Preparación*: el vínculo se escribe con el testigo `pg_current_xact_id()` dentro de la transacción protegida por `pg_advisory_xact_lock(hashtext('anfeca:inicializacion-admin'))` (bloqueo existente).
   * *Compensación*: si la activación falla, `compensar()` resguarda el vínculo de esa operación.
   * *Reconciliación*: `cerrada()` ya no se deriva de la sola existencia de archivos; un vínculo cuyo usuario no existe se evalúa bajo el mismo bloqueo (`reconciliar`).
   * Antes de escribir se verifica rol `admin` y privilegio `admin_tecnico` (si falta: diagnóstico y denegación; la aplicación nunca inserta roles ni asignaciones).
3. **Recuperación segura de huérfanos**: solo con evidencia inequívoca — vínculo tipo «vinculo», firma RSA-SHA256 válida con la llave institucional, HMAC del vínculo válido (APP_KEY), mismo `id` que la autorización vigente, usuario inexistente, sin marca de cierre, sin revocación, `vinculado` dentro de la ventana de 24 h y, si hay testigo, transacción **abortada** (`pg_xact_status`). Se **resguarda** (`admin_inicializacion/resguardo/…`) y la evidencia queda en `admin_inicializacion/recuperaciones.json`. En cualquier duda (firma/HMAC alterados, otra autorización, fuera de ventana, transacción en curso o confirmada, cierre legítimo previo, revocación, tipo distinto) **se deniega con diagnóstico** y no se toca el archivo (`F18A-20..30`).
4. **Renovación de ligas**: dos vigencias independientes (autorización 24 h; liga 30 min). `estadoEnlace()` distingue `vigente|vencido|sustituido|invalido|autorizacion_vencida|cerrada|almacen|configuracion_incompleta`; un enlace vencido **no** cierra la activación. El contador usa la hora del servidor (`ahora/expira`), avisa a 5 min, y al vencer muestra «Tu enlace de activación ha vencido…» con «Solicitar nuevo enlace». Fallos de envío no consumen la cuota y se registran en `admin_inicializacion/eventos.json`. Respuestas públicas neutras (no enumeran cuentas). Nada sensible en `localStorage/sessionStorage`.
5. **Modelo de roles**: Escenario A (rol `admin` + `admin_tecnico` + autorización firmada); si el rol existe sin el privilegio se diagnostica y se deniega. Escenario B (instalación sin rol `admin`): superusuario técnico solo con autorización **individual** firmada (`Cuenta::esPerfilTecnico()`); un superusuario ordinario nunca adquiere acceso técnico, una cuenta técnica (aun revocada) nunca es coordinación nacional ni se gestiona como tal, y el conteo del último coordinador nacional activo la excluye (`F18A-42..45`).
6. **Diagnóstico**: grupos «Activación y autorización técnica» (estado, autorización incorporada, rol/privilegio, cuentas, recuperaciones, fallos de correo) y «Evidencias Excel de evaluación».

## 3. Archivos modificados (activación)

`config/anfeca_institucional.php` (nuevo), `config/anfeca_admin.php`, `app/Services/Admin/{AutorizacionInicialAdmin,AutorizacionTecnica,InicializacionAdmin,CuentasAdmin,PanelTecnico}.php`, `app/Models/Cuenta.php`, `app/Http/Controllers/Admin/ActivacionAdminController.php`, `app/Http/Middleware/IniciarVentanaActivacion.php`, `resources/js/components/admin/AdminActivacion.vue`, `resources/js/app.js`, `resources/views/admin/activacion-completar.blade.php`, `scripts/operacion/paquete/{incorporar_autorizacion.php,incorporar_en_paquete.sh,construir_paquete_qa.sh}`.
`AlmacenPrivado`, `EtapasSolicitud`, `EstadoSolicitud`, `RepositorioEtapas*` y la autorización de datos (`AutorizacionDatos`) **no** se modificaron (H-20 intacto).

## 4. Limitaciones

* La autorización real y las llaves de producción no están en este repositorio ni se probaron: las pruebas usan llaves ficticias. La activación en producción queda **pendiente de aceptación institucional**.
* No se acredita el SMTP de producción (pruebas con transporte de laboratorio).
* Si el almacén privado no responde, la activación falla cerrada con el mensaje «almacenamiento privado no disponible» y no simula éxito.
