# Fase 17.1 (cierre definitivo) — Activación del Admin técnico desde el navegador con autorización firmada en el paquete

> **NOTA (Fase 17.2, cierre definitivo):** este documento es ANTERIOR a la autorización institucional del rol `admin` (ID 4) y a la integración de los privilegios 1–4. Donde diga que el Admin técnico es un «superusuario», que usa el rol `superusuario` o que no se consultan privilegios, **prevalece** `docs/fase17_2/21_ACTIVACION_ADMINISTRATIVA_Y_FIRMA_PRODUCCION.md`.


**Estado:** implementada y probada **solo en laboratorio** (PHP 8.3.6, PostgreSQL 16.15; datos y llaves ficticios). **No se ha probado en el 8097** ni se ha emitido ninguna autorización real: la identidad institucional se entrega por canal privado y **nunca** se guarda en el repositorio. Sustituye al mecanismo previo basado en variables del `.env` (retirado).

## 1. Requisito prioritario: el responsable del despliegue solo despliega el TAR
| Operación | ¿La requiere quien despliega? |
|---|---|
| Comandos Artisan adicionales | **No** |
| SQL | **No** (el catálogo del perfil `admin` lo registra la propia activación **solo si la firma lo autoriza expresamente**) |
| Editar el `.env` / agregar variables | **No** (el mecanismo no usa variables) |
| Generar credenciales | **No** (la persona fija su propia contraseña en el navegador) |
| Registrar al Admin | **No** (alta administrativa transaccional desde `/activacion-admin`) |
| Permisos/servicios fuera del procedimiento habitual | **No** (el almacén privado y `storage/` ya existen y son escribibles por PHP-FPM) |

**Demostración técnica:** `pruebas_f17_despliegue_sin_operaciones.sh` extrae el commit versionado como si fuera el TAR (`git archive`), añade `autorizacion_admin/` firmada y **no** ejecuta Artisan, SQL ni cambia el `.env` (huella SHA-256 idéntica antes y después): 13/13, incluida la activación completa, el login habitual y el cierre.

### Condición técnica que se identifica expresamente (no se oculta)
La aplicación **no puede darse a sí misma** la autorización inicial: la **institución debe producir y firmar `autorizacion_admin/` al empaquetar** (herramienta incluida, ver §3) e incluirla en el TAR, porque el empaquetado del repositorio solo toma archivos versionados y esa carpeta se ignora a propósito (no se versiona identidad alguna). Es una acción de **empaquetado institucional**, no de despliegue. Sin esos dos archivos, la activación no existe.

## 2. Mecanismo de confianza (sin credenciales fijas, secretos, contraseñas maestras ni bypass)
1. **Paquete aprobado:** `autorizacion_admin/llave_publica.pem` (pública) y `autorizacion_admin/autorizacion.json` (payload + firma RSA-SHA256 de la institución). La llave **privada** nunca sale de la institución. Alterar el payload o firmar con otra llave → `autorizacion_invalida` (probado).
2. **Contenido firmado:** `id`, `ambiente` (`pruebas-8097` / `produccion`), `origen` (puerto/host de `APP_URL`: una autorización del 8097 **no abre producción**), identidad como **PBKDF2-SHA256** (600 000 iteraciones, sal aleatoria; el correo no está en claro en ningún archivo del paquete), `ventana_horas` (≤ 24), `no_despues` opcional (límite absoluto), `catalogo {autoriza, sha256}` y `emitido`.
3. **Identidad ≠ autorización:** que el correo capturado coincida con la identidad firmada **solo habilita el envío del enlace**. El privilegio lo concede el rol `admin` de `ROL_PRIVILEGIO`, tras demostrar la **titularidad del buzón** (enlace de un solo uso) y completar el alta con verificación efectiva de acceso. Ninguna coincidencia de correo concede permisos.

## 3. Emisión institucional (fuera de línea, en la máquina de la institución)
```bash
php scripts/operacion/autorizacion_admin/emitir_autorizacion.php claves   --privada=/ruta/segura/privada.pem --publica=/ruta/salida/llave_publica.pem
php scripts/operacion/autorizacion_admin/emitir_autorizacion.php firmar   --privada=/ruta/segura/privada.pem --publica=/ruta/salida/llave_publica.pem --salida=/ruta/autorizacion_admin \
      --id=<id único> --ambiente=pruebas-8097 --puertos=8097 [--hosts=host] [--horas=24] [--no-despues=<fecha ISO>] [--autoriza-catalogo]     # el correo se pide por la entrada estándar
php scripts/operacion/autorizacion_admin/emitir_autorizacion.php verificar --dir=/ruta/autorizacion_admin --app-url=<APP_URL del ambiente> [--probar-correo]
```
* **Dos autorizaciones distintas:** una `pruebas-8097` (puerto 8097) y otra `produccion` (host/puerto de producción), con `id` diferentes y paquetes distintos: las pruebas del 8097 **no consumen** la activación definitiva (otro origen, otro almacén privado, otro `id`).
* `--autoriza-catalogo` es la **autorización expresa** de las **cinco filas** (§5); atada a su huella SHA-256. **La decide la institución al firmar; sin ella, si el catálogo falta, la activación se niega.**
* La llave privada se guarda **fuera** del repositorio y del paquete. La identidad llega por canal privado y solo se teclea al firmar.

## 4. Ventana de activación de 24 horas
| Requisito | Implementación | Evidencia |
|---|---|---|
| Inicio | Con la **primera solicitud web** tras el despliegue autorizado (no con comandos de consola); se guarda en el almacén privado (`admin_inicializacion/ventana.json`) | F17I-05; F17X-02 |
| No reinicio | Mismo `id` ⇒ mismo plazo, aunque se reinicien Apache/PHP-FPM o se redespliegue; solo otra autorización firmada (otro `id`) abre otra ventana (recuperación excepcional) | F17I-06/07/08 |
| Vencimiento | Cierre automático a las 24 h exactas (un segundo antes sigue abierta); límite absoluto `no_despues` | F17I-24/26; navegador `ventana` |
| Enlace | Vigencia de **30 min**; **uno nuevo invalida el anterior**; solo se guarda el hash del token | F17I-11/13 |
| Frecuencia | Mínimo 1 min entre enlaces y máximo 5 por hora (temporal, sin bloqueo permanente), más los limitadores de ruta | F17I-11/12 |
| Intentos fallidos | Rechazo con mensaje claro; transacción revertida (ni las 5 filas de catálogo quedan); **no consume** el enlace ni la ventana; se reintenta mientras estén vigentes | F17I-14/15/16 |
| Cierre | Anticipado y permanente al activar (marca privada) o por existir cualquier cuenta `admin`; **no se reabre** si el Admin queda inactivo ni por reinicios | F17I-21/22/23 |
| Concurrencia | Bloqueo `pg_advisory_xact_lock`: de 4 procesos con el mismo enlace, **uno** activa | F17I-32 |
| Alcance | La ventana rige **solo la inicialización**, no la vigencia de la cuenta Admin | — |

## 5. Persistencia (sin estructuras nuevas) — cinco filas de catálogo
Tablas existentes: `persona`, `usuario`, `comunicacion`, `rol`, `privilegio`, `rol_privilegio`; **solo** las secuencias existentes.
| Tabla | Fila | Cantidad |
|---|---|---|
| `rol` | `rol_nombre = 'admin'` | 1 |
| `privilegio` | `admin_tecnico` («Acceso al módulo técnico (consultas de solo lectura)») y `admin_usuarios` («Gestión de cuentas administrativas (superusuario y coordinador regional)») | 2 |
| `rol_privilegio` | (`admin` → `admin_tecnico`), (`admin` → `admin_usuarios`) | 2 |
Se verifica la existencia antes de insertar (sin duplicados). **La inserción institucional requiere autorización expresa**: o el DBA registra las filas, o la institución firma `--autoriza-catalogo`. El perfil `admin` **no** recibe `consultar_solicitudes`, `consultar_expedientes`, `alcance_*`, `revisar_documentos` ni `solicitar_certificacion`. Si las secuencias estuvieran desalineadas con los ID sembrados, el `INSERT` fallaría y la activación **se revierte sin cambios** (la aplicación no modifica secuencias; verificar antes en el 8097).
Impacto exacto de una activación (probado F17I-19): +1 `persona`, +1 `usuario`, +1 `comunicacion` (+5 filas de catálogo si procede); **0** en `solicitud`, `estado_solicitud`, `evaluacion`, `certificado`, `refrendo_certificado`, `solicitud_documento`, `pago`… El Admin **no es solicitante**, no genera expedientes ni indicadores.

## 6. Procedimiento esperado
1. (Institución, al empaquetar) generar/usar la llave, firmar `autorizacion_admin/` del ambiente y añadirla al TAR (§3; `EMPAQUETADO_FINAL.md`).
2. Despliegue habitual del TAR (sin operaciones adicionales).
3. La persona abre `/activacion-admin` (se inicia la ventana) → correo institucional → enlace por correo → datos y contraseña personal → «Activar perfil técnico» → login habitual → `/admin/usuarios` (Usuarios, Seguimiento, Diagnóstico, Auditoría).
4. Cierre persistente automático. Para verificar (solo lectura, lo ejecuta quien valida, no quien despliega): `php artisan anfeca:admin-estado` o Admin → Diagnóstico («Activación inicial del Admin»).

## 7. Recuperación excepcional (si la ventana vence o el Admin pierde el acceso)
* **Ventana vencida sin activar:** la institución emite **otra autorización firmada** (otro `id`) y la incluye en un paquete: abre una ventana nueva. No hay reapertura automática.
* **Admin existente sin acceso:** `anfeca:admin-alta --restablecer` (ejecuta quien valida, con credenciales en archivo 0600 fuera del proyecto) o el restablecimiento de contraseña propio.
* Un ambiente de pruebas **no reabre** producción ni al revés (origen e `id` distintos).

## 8. Correo (bloqueante institucional a verificar en el 8097)
La activación **requiere un transporte de correo efectivo** ya configurado en el `.env` del ambiente (el mismo que la recuperación de contraseñas): no se solicita configuración adicional, pero **se desconoce si el 8097 la tiene**. Si el transporte es simulado (`log`/`array`) en un ambiente `production`, la activación **no se abre** (`correo_simulado_en_produccion`) y los registros enmascaran enlaces. **Verificación pendiente:** solicitar el enlace con la identidad de `pruebas-8097` y confirmar la **recepción real**.
**Alternativa segura (propuesta; NO implementada; requiere autorización previa):** si no existe transporte efectivo, sustituir el enlace por correo por un **código de activación de un solo uso** entregado por la institución por canal privado cuyo hash vaya dentro de la autorización firmada. Pierde la prueba de titularidad del buzón, por lo que debe aprobarse expresamente.

## 9. Pruebas (laboratorio; no son comprobaciones institucionales)
`pruebas_f17_inicializacion.php` 36/36 · `pruebas_f17_despliegue_sin_operaciones.sh` 13/13 · `pruebas_f17_activacion_navegador.sh` (activación 17/17; ventana 6/6) · capturas en `evidencias/activacion_admin/`. En la reescritura se detectó y corrigió un defecto real: un rechazo de negocio (p. ej. datos duplicados) podía confirmar las filas de catálogo ya insertadas; ahora cualquier rechazo revierte toda la transacción (F17I-14).
