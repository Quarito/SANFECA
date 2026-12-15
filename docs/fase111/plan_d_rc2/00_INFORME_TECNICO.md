# ANFECA 1.1.1 · Plan D · RC2 de QA — informe técnico breve

**Estado: candidato de QA. NO APTO para producción** hasta cerrar los pendientes de la sección 6 (SMTP institucional, `despliega-app`, PHP 8.3.37/8.5.12, PostgreSQL 18.6, copia poblada real del 8097).
Rama `integracion/anfeca-1.1.1-plan-d` (base verificada: `7360b3f`, código Plan D de referencia `c5ab366`). Issue de seguimiento: Quarito/SANFECA#30.

## 1. Qué se corrigió (H-D01…H-D04)
| Requisito | Resultado |
|---|---|
| **H-D01** Alta desde el superusuario | Coordinación Nacional → **Altas administrativas**: el operador captura correo, alias y vigencia (1–168 h) y facultades, confirma con **su propia contraseña**; ANFECA envía el correo; el destinatario confirma correo, CURP/RFC y fija su contraseña; el alta se concluye en **una transacción PostgreSQL**; ingresa a Administración técnica con sus credenciales. Desde el navegador se **consulta, renueva, reenvía y revoca**. **Alta** y **recuperación controlada** son operaciones **distintas**: la recuperación solo se ofrece para cuentas `admin` existentes SIN vínculo técnico, el correo debe ser el registrado de esa persona y la cuenta no se modifica hasta que el titular confirma. El superusuario no adquiere facultades técnicas. |
| **H-D02** Preservación | No hay migraciones, ni `migrate:*`/`db:wipe`/seeders, ni cambios al PDM; el TAR no trae respaldos, SQL, `.env`, llaves privadas ni datos. Comparación antes/después sobre base poblada: ver `02_PRESERVACION.md`. |
| **H-D03** Sin firmas ni mandatos | Se **eliminó** `MandatoAdmin`, la emisión de mandatos, `invitaciones_b64` y los requisitos de RSA/JSON firmados/ratificación de catálogos/TAR por destinatario. La autorización es **interna**: facultad institucional de emisión (`FacultadEmision`) verificada en backend, que el propio operador no puede otorgarse. Los vínculos históricos de los planes A, B y C **no se tocan** (la llave pública histórica se conserva en el paquete solo para ellos). |
| **H-D04** Autonomía | Tras instalar un único TAR todo es desde el navegador: sin Artisan, SQL, scripts, comandos, JSON, firmas, llaves ni TAR por destinatario. |

## 2. Diseño de la autorización interna
* **Facultad de emisión** (`app/Services/Admin/FacultadEmision.php`): superusuario nacional con alcance nacional, cuenta habilitada, persona activa y la facultad. Se concede (a) como **emisor inicial** designado al armar el TAR (`incorporar_en_paquete.sh --emisor-inicial=<identificador>`; solo se guarda su huella SHA-256, no hay firmas) o (b) **desde Administración técnica** (pantalla «Emisores de invitaciones») por un **administrador técnico con la facultad `usuarios` de OTRA persona**, con reautenticación y auditoría. Nadie puede otorgársela a sí mismo ni a otra cuenta de su propia persona; un retiro/renuncia prevalece sobre la designación inicial; el registro lleva MAC con APP_KEY y falla cerrado.
* **Invitaciones** (`InvitacionesAdmin`, almacén privado `admin_invitaciones/<id>.json`, MAC con APP_KEY): token de 256 bits aleatorios guardado **solo como SHA-256**, correo **cifrado**, enlace temporal y de un solo uso (el secreto va en el fragmento de la URL y se retira del historial), renovación/reenvío que **invalida el enlace anterior**, revocación, intervalo mínimo de 60 s, respuesta pública neutra, CSRF, limitadores de intentos con cubetas propias, bloqueo (archivo + `pg_advisory_xact_lock` + `lockForUpdate`) y duplicados impedidos.
* **Consistencia PostgreSQL ↔ almacén privado**: estado «confirmando» con testigo `pg_current_xact_id()` dentro de la transacción; **consumo efectivo solo tras COMMIT**; conciliación con `pg_xact_status()` (confirmado → completada; abortado → vínculo huérfano resguardado e invitación pendiente; no verificable → se deniega). El acceso técnico exige además que el testigo esté confirmado.
* **Vínculo técnico interno** (`admin_tecnico/cuenta_<id>.json`, tipo `vinculo`, HMAC con APP_KEY): evaluado por `AutorizacionTecnica` sin RSA, junto con rol `admin` + privilegio `admin_tecnico`, revocaciones existentes y facultades `tecnico`/`usuarios`.
* **Protecciones**: sin autoinvitación; CURP ajena rechazada; correo ambiguo rechazado; alias en uso/colisión con histórico denegado (no se renombra); persona con cuenta admin → solo «recuperar»; recuperación de cuenta con vínculo o revocada denegada; operador revocado o retirado no emite ni deja invitaciones vivas.
* **Auditoría** (cadena de huellas en el almacén privado): operador, destinatario (solo huella del correo), operación, serie y resultado; sin contraseñas, tokens ni datos personales.

## 3. Pruebas ejecutadas (laboratorio aislado, datos @lab.invalid, base POBLADA)
Detalle PASS/FAIL/NO EJECUTADO en `01_MATRIZ_PRUEBAS.md` y evidencias en `evidencias/`.
* Banco PHP integrado HTTP+PostgreSQL (`plan_d/banco.php`): 74/74, incluye 4 emisiones y 4 consumos **concurrentes en procesos con conexión PostgreSQL propia**, fallos de correo, fallo de escritura/rollback, interrupciones antes y después del COMMIT, conciliación, coexistencia con administradores históricos y comparación antes/después. Flujo completo **sin llave pública alguna** (2/2).
* Banco de **navegador** (Chromium) sobre el **TAR empaquetado** (21/21): alta, renovación, revocación, recuperación, otorgamiento/retiro de la facultad, CSRF 419, limitadores 429, histórico intacto.
* **Preservación** sobre base poblada (snapshot antes/después: filas, estructura, permisos, secuencias, archivos privados, configuración) y **redespliegue** del mismo TAR en otro release (6/6).
* **Regresión completa** de laboratorio (suites anteriores y de los planes A, B y C): ver la matriz.

## 4. Hallazgos durante el desarrollo (corregidos)
Estado guardado antes de enviar el correo (carrera con el destinatario) · límite `throttle:5,1` heredado y cubetas numéricas compartidas por IP · menú de Coordinación aún llamaba al servicio anterior · pantalla de emisores fuera del grupo de reautenticación · pruebas heredadas dependientes del reloj o de archivos de laboratorio obsoletos (ver matriz).

## 5. Entrega
`certificacion_anfeca-1.1.1-plan-d-rc2-qa.tar.gz` (+ `.sha256`, manifiesto `VERSION_CANDIDATO.json`/`INVENTARIO_ARCHIVOS.txt`), banco `scripts/anfeca_verificacion/laboratorio/plan_d/`, bloque Bash para 060 en `05_VALIDACION_060.md`.

## 6. Pendientes y limitaciones (NO se declara apto)
1. **SMTP institucional**: no probado (laboratorio usa el transporte `log`/`array`); falla de transporte probada con un transporte inexistente.
2. **`despliega-app`**: no ejecutado ni reproducido; la prueba de redespliegue es equivalente (releases nuevos sobre la misma base y almacén).
3. **PHP 8.3.37 / 8.5.12 y PostgreSQL 18.6**: no probados (laboratorio: PHP 8.3.6, PostgreSQL 16.15). Apache, PHP-FPM, SELinux, TLS y MIME de Vite en 060: no probados.
4. **Copia poblada real del 8097**: no disponible aquí; la preservación se probó sobre una base poblada de laboratorio y el banco queda listo para una copia protegida (`PLANTILLA`).
5. **Designación del primer emisor**: la institución debe indicar al armar el TAR el identificador del superusuario autorizado (`--emisor-inicial`); sin él nadie puede emitir hasta que un administrador técnico otorgue la facultad (si el único administrador no tiene vínculo, queda sin cadena de confianza). Ver `04_EMPAQUETADO.md`.
6. Suites heredadas con fallas no relacionadas con Plan D: ver la matriz (Grupo D).
7. Actas y Dictámenes: sin cambios (fase posterior).
