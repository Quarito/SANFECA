# F17-05 · Revisión integral de la recuperación de contraseñas

Mecanismo **propio** (`RecuperacionCuentas`, `RecuperacionPasswordController`, `EnlaceRecuperacion`/`EnlaceActivacionCoordinador`); **no** se usa Laravel Password Broker ni existe tabla de tokens. No se creó una segunda implementación.

## 1. Inventario revisado
| Elemento | Hallazgo |
|---|---|
| Pantallas y rutas | `/recuperar` (CURP + correo), `/recuperacion-enviada`, `/restablecer` (formulario Vue, token en el **fragmento** `#t=…&e=…`), `POST /restablecer/validar`, `POST /restablecer`. Rutas bajo `guest`; límites `recuperacion` (3/min IP, 5/h correo) y `restablecer` (5/min IP, 10/h correo) |
| Validaciones | CURP 18 con patrón y correo en la solicitud; nueva contraseña `min(12)` + confirmación (no exige mayúsculas/símbolos, a diferencia del alta del Admin: **decisión de política pendiente**) |
| Token | `base64url(usuario.expiración).HMAC-SHA256(APP_KEY; usuario\|expiración\|correo\|hash vigente)`; **no se almacena**; vigencia 60 min (24 h la liga de activación del coordinador) |
| Uso único e invalidación | Atado al hash vigente: al restablecer cambia el hash y todo enlace anterior deja de servir; el restablecimiento bloquea la fila (`FOR UPDATE`) |
| Prevención de enumeración | Respuesta pública idéntica exista o no la cuenta; el correo se envía con `defer` (tras responder) |
| Mensajes | «El enlace es inválido, ya fue utilizado o ha expirado» y «Contraseña actualizada» (visibles) |
| Sesiones anteriores | Se cierran: `AuthenticateSession` compara el hash de contraseña (**probado por HTTP real**) |
| Cuentas elegibles | Solo cuentas habilitadas (proveedor de acceso) con **CURP** coincidente y una fila de **COMUNICACION** «Correo electrónico» con el mismo correo |

## 2. Resultados de pruebas
* `pruebas_f17_recuperacion.php`: **19/19** (laboratorio; el **envío de correo se SIMULA** con `Notification::fake`, y se comprueba a quién se enviaría y qué contiene el mensaje).
* `pruebas_f17_recuperacion_sesiones.sh`: **6/6** por **HTTP real** (curl, cookies y CSRF): dos sesiones abiertas → restablecer → ambas quedan invalidadas; acceso con la contraseña nueva; la anterior ya no ingresa; el enlace usado no sirve.
* Cubierto: idéntica respuesta pública (cuenta existente, inexistente, CURP o correo equivocados), INACTIVA/sin COMUNICACION no reciben enlace, firma alterada, correo distinto, token vencido, token de A sobre B, contraseña corta/confirmación distinta (mensajes visibles, token intacto), uso único, **concurrencia** (de dos usos simultáneos solo uno restablece), hash `$2y$`, superusuario con correo registrado, cuenta que pasó a INACTIVA, ausencia de Password Broker y de tabla de tokens.

## 3. Hallazgos y decisiones (no se cambió comportamiento sin autorización)
| Id | Gravedad | Hallazgo | Acción |
|---|---|---|---|
| H-F17-12 | **Alta (institucional)** | `.env.example` fija `MAIL_MAILER=log`. Si el `.env` de producción lo conserva, **no se entrega ningún correo** y el cuerpo del mensaje (con el enlace y su token) queda **escrito en el registro de la aplicación** | Comprobar en el servidor `MAIL_MAILER`/SMTP y que no se registre el cuerpo; pendiente de comprobación institucional de correo real |
| H-F17-13 | Media | Una cuenta dada de alta por SQL sin fila de `COMUNICACION` (o sin CURP) **no puede recuperar** su contraseña (respuesta pública idéntica, sin aviso al interesado) | Dar de alta con persona + comunicación (el alta por interfaz, Artisan y Admin ya lo hacen); para el superusuario existente: `anfeca:coordinador-alta … --restablecer` |
| H-F17-14 | Media | La liga de activación solo existe para el coordinador **regional**; superusuario y admin se recuperan por Artisan o por el flujo público (si tienen CURP y correo registrados) | Documentado |
| H-F17-15 | Baja | Varios enlaces solicitados dentro de su vigencia son válidos hasta que uno se use (limitación ya documentada) | Sin cambio |
| H-F17-16 | Baja | El texto del correo saluda «Estimado(a) solicitante» también a cuentas administrativas | Cosmético; sin cambio |
| H-F17-17 | Media | La política de la nueva contraseña (`min 12`) es menos exigente que la del alta administrativa (12 + mayúsculas/minúsculas/números/símbolos) | Decisión institucional de unificación |

## 4. No verificado (pendiente institucional)
Entrega real por SMTP, tiempos de entrega, filtros antispam, contenido final del correo y ausencia de registro del enlace en el servidor.

## 5. Fase 17.1 · C07 — Exposición de enlaces y tokens en registros; correo simulado frente a efectivo
* **Dónde podía quedar un enlace:** (a) el cuerpo del correo cuando `MAIL_MAILER=log` (escribe el mensaje completo, con el enlace, en el registro por omisión); (b) registros de acceso del servidor web (**descartado por diseño**: el token va en el *fragmento* `#t=…`, que el navegador no envía); (c) `Referer` (descartado: `no-referrer`); (d) auditoría `admin.auditoria` / `admin.inicializacion` (no registran tokens: probado).
* **Mitigación nueva (H-F17-12):** `App\Logging\OcultarEnlacesSensibles` (aplicado a los canales `stack`, `single`, `daily`, `monthly`, `errorlog`, `syslog`) **enmascara en producción** `t=`/`token=`, `e=`/`email=` y `Authorization: Bearer`. En laboratorio no actúa (las pruebas leen el correo simulado). No afecta la entrega real por SMTP.
* **Simulado frente a efectivo:** con `log`/`array` **no se entrega ningún correo**: la persona no recibe el enlace. Admin → Diagnóstico distingue «Transporte de correo: SIMULADO» (error en producción) de «efectivo». La activación inicial del Admin se niega en producción con transporte simulado.
* **Sin Password Broker:** se mantiene el mecanismo propio (sin tablas ni tokens guardados).
* **Pruebas:** `pruebas_f17_recuperacion.php` 19/19 y `pruebas_f17_recuperacion_sesiones.sh` 6/6 se conservan (sin repetir cambios); `pruebas_f17_acceso_ampliado.php` F17M-11…14: enmascarado en producción, enlace conservado en laboratorio (condición identificada), la recuperación entrega el enlace solo por correo y no lo escribe en el registro, el Admin marca el transporte simulado.
* **Pendiente de verificación institucional:** entrega real por SMTP (tiempos, antispam, contenido), que el `.env` productivo **no** tenga `MAIL_MAILER=log`, y revisar que `laravel.log` histórico del servidor no contenga enlaces anteriores (si los contiene, rotarlo/depurarlo según la política de la institución).
