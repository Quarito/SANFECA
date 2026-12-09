# Fase 17.1 · C01 — Inicialización segura del Admin técnico desde el navegador

**Estado:** implementada y probada **solo en laboratorio** (datos ficticios; PostgreSQL 16.15, PHP 8.3.6). **No está habilitada en ningún ambiente institucional** hasta que la institución (a) registre o autorice el catálogo del perfil `admin` y (b) fije la identidad autorizada en el despliegue. Sustituye a la propuesta `PROPUESTA_INICIALIZACION_ADMIN.md` (opción D).

## 1. Qué hace y qué no hace
| Elemento | Decisión |
|---|---|
| Quién puede activar | Únicamente la persona titular del **correo institucional autorizado en el despliegue** (`ANFECA_ADMIN_INICIAL_CORREO`), que demuestre el control del buzón con un **enlace firmado de un solo uso** (30 min). |
| ¿Basta el correo? | **No.** El correo solo habilita el envío del enlace. El privilegio lo concede el **rol `admin`** de `ROL_PRIVILEGIO` tras la activación; ninguna coincidencia de correo, ruta oculta, contraseña fija ni usuario escrito en el código concede acceso. |
| Dónde viven los valores | `.env` del despliegue (nunca en el código ni en el TAR). Sin valor, la inicialización está **cerrada**. |
| Cierre | **Persistente:** marca privada (`admin_inicializacion/cierre.json` en el almacén privado) **o** existencia de cualquier cuenta con rol `admin` (cualquier estatus). **No se reabre porque no haya un Admin activo.** La recuperación del acceso es otro procedimiento (`anfeca:admin-alta --restablecer`, o un Admin/superusuario). Si el almacén privado no responde, **falla cerrado**. |
| Concurrencia | Bloqueo asesor `pg_advisory_xact_lock` + revalidación del cierre dentro de la transacción: con 4 procesos simultáneos y el mismo enlace, **exactamente uno** activa. |
| Cuentas existentes | Se reutiliza una cuenta de **solicitante solo si** no tiene solicitudes, la CURP declarada coincide con su persona y el correo es el autorizado (se evita duplicar personas). Cuentas de otros perfiles, con solicitudes o con datos duplicados: se rechaza. **El Admin nunca tiene solicitudes** (verificado antes de confirmar). |
| Verificación de acceso | Antes de confirmar, la cuenta debe poder entrar de verdad (credencial, estatus, persona, rol y privilegio); si no, se revierte. |
| Correo simulado | En **producción** con transporte `log` o `array` la activación **no se abre** (el enlace quedaría en un archivo). Además, el registro de producción **enmascara** enlaces y tokens (`OcultarEnlacesSensibles`). |
| Respuesta pública | Idéntica exista o no la identidad, esté o no abierta la activación (sin enumeración); intentos limitados (`recuperacion`, `restablecer`). |
| Auditoría | `admin.inicializacion` en el registro, sin correo, sin token, sin contraseña, sin datos personales (solo acción, resultado y código del motivo). |
| Estructura | **Sin tablas, columnas, llaves, índices ni secuencias nuevas.** Solo se usan las secuencias existentes. |

## 2. Intervención mínima indispensable (qué no se puede provisionar solo con el despliegue habitual)
La aplicación **no puede conceder su propia autorización inicial**: alguien con autoridad institucional debe fijarla. Se redujo a:

1. **Una línea en el `.env` del servidor** (la fija quien despliega o la institución; es un valor, no un comando de Artisan ni SQL):
   ```
   ANFECA_ADMIN_INICIAL_CORREO=<correo institucional autorizado>
   ```
   Si la configuración está en caché, el despliegue habitual que ya limpia/reconstruye la configuración basta (no se pide ningún comando adicional). Tras la activación **debe retirarse** la línea (el cierre ya no depende de ella).
2. **El catálogo del perfil `admin`** (5 filas; ver §3). Dos vías, **a elección de la institución**:
   * **Vía A (recomendada, mínima exposición):** la institución/DBA registra las 5 filas con su procedimiento. La activación no toca catálogos.
   * **Vía B (cero SQL, requiere su autorización expresa):** añadir `ANFECA_ADMIN_INICIAL_CATALOGO=true`. La activación registrará **exactamente** esas 5 filas en la misma transacción y, si falta cualquiera, nada más. **Por omisión está apagada: sin esta línea, si el catálogo falta, la activación se niega.**
3. Un **transporte de correo real** (SMTP institucional) en el `.env`, ya requerido por la recuperación de contraseñas.

No se requieren comandos de Artisan ni SQL adicionales para la persona responsable técnica: ella solo usa el navegador (`/activacion-admin`).

## 3. Filas de catálogo — **SE SOLICITA AUTORIZACIÓN INSTITUCIONAL** antes de habilitar la vía B (o de que el DBA las registre)
| Tabla | Fila (columnas) | Cantidad |
|---|---|---|
| `rol` | `rol_nombre = 'admin'` | 1 |
| `privilegio` | (`priv_nombre = 'admin_tecnico'`, `priv_descripcion = 'Acceso al módulo técnico (consultas de solo lectura)'`) | 1 |
| `privilegio` | (`priv_nombre = 'admin_usuarios'`, `priv_descripcion = 'Gestión de cuentas administrativas (superusuario y coordinador regional)'`) | 1 |
| `rol_privilegio` | (`admin` → `admin_tecnico`) y (`admin` → `admin_usuarios`) | 2 |

El rol `admin` **no** recibe `consultar_solicitudes`, `consultar_expedientes`, `alcance_*`, `revisar_documentos` ni `solicitar_certificacion`: no adquiere facultades académicas. **Precaución:** las llaves primarias usan secuencias; si estuvieran desalineadas con los ID sembrados, el `INSERT` fallaría por llave duplicada y la activación **se revierte sin cambios** (en el laboratorio se detectó `rol_privilegio` desalineada; la institución debe verificar sus secuencias antes). La aplicación **no** modifica secuencias.

## 4. Procedimiento
**Instalación (una vez):** respaldo previo → (vía A) registrar las 5 filas / (vía B) autorizar `ANFECA_ADMIN_INICIAL_CATALOGO=true` → fijar `ANFECA_ADMIN_INICIAL_CORREO` → verificar con `php artisan anfeca:admin-estado` (solo lectura; no imprime el correo): debe decir **ESTADO: ABIERTA**.
**Activación (persona responsable):** abrir `/activacion-admin` → escribir el correo institucional → abrir el enlace recibido (vigencia 30 min) → capturar nombre, apellidos, CURP, RFC y contraseña (mín. 12) → «Activar perfil técnico» → iniciar sesión → llega a `/admin/usuarios` (Usuarios, Seguimiento, Diagnóstico, Auditoría).
**Cierre:** retirar la línea `ANFECA_ADMIN_INICIAL_CORREO` (y `ANFECA_ADMIN_INICIAL_CATALOGO` si se usó la vía B) del `.env`; `anfeca:admin-estado` debe decir *cerrada*.
**Reversión (antes de uso productivo):** borrar la cuenta/persona/comunicación creadas, las 5 filas (si las registró la activación) y la marca `admin_inicializacion/cierre.json` (el cierre se reabre **solo** por decisión explícita con respaldo), y retirar las líneas del `.env`. La tabla de impacto está en `PROPUESTA_INICIALIZACION_ADMIN.md` §5.

## 5. Pruebas (laboratorio; no son comprobaciones institucionales)
| Evidencia | Resultado |
|---|---|
| `pruebas_f17_inicializacion.php` | 27/27 (cerrada sin identidad; sin catálogo se niega; correo ajeno sin enlace; token en fragmento; enlace manipulado/caducado; activación; perfil sin acceso a Coordinación/Solicitantes; uso único; cierre persistente con Admin inactivo, sin marca y sin cuenta; reutilización; **concurrencia 4 procesos**; 5 filas exactas; producción+`log`; estado sin secretos) |
| `pruebas_f17_activacion_navegador.js` | 16/16 (Chromium: formulario, enlace manipulado, token retirado de la barra, validaciones, activación, inicio de sesión, cuatro secciones, enlace de un solo uso, cierre persistente; capturas en `evidencias/activacion_admin/`) |

## 6. Limitaciones y verificaciones institucionales pendientes
* Varios enlaces solicitados dentro de su vigencia son válidos hasta que uno se use (como en la recuperación).
* Si el buzón institucional está comprometido, el atacante puede activar: la identidad autorizada **debe** ser un buzón institucional controlado, y la línea del `.env` retirarse tras activar.
* Si el `.env` se deja con la identidad y se pierden **a la vez** el almacén privado y toda cuenta `admin`, la inicialización se reabriría: por eso se pide retirar la línea.
* Pendiente de la institución: correo autorizado, SMTP efectivo, elección de vía A/B, verificación de secuencias, y prueba en el ambiente institucional (no ejecutada).
