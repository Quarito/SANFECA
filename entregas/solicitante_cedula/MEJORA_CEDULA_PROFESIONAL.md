# Mejora · Número de cédula profesional en Formación académica (módulo solicitante)

**Rama:** `mejora/solicitante-cedula-profesional` · **Repositorio:** `Quarito/SANFECA` · **Commit base:** `77bd07164f78cb04202a6c2a98102e2e704439d5` · **Código fuente del paquete:** commit `88d2242` (ver `GIT.md` del paquete para el SHA final publicado).

## 1. Versión base (documentada antes de modificar código)
- **Producción:** 1.0.4 (`certificacion_anfeca-1.0.4.tar.gz`). **Ese paquete no está disponible en el repositorio ni en este entorno**, por lo que **no se puede demostrar la correspondencia byte a byte** entre GitHub y lo instalado.
- GitHub contiene: `ANFECA-2027-1.0.0` (521eb6f), 1.0.1 (4d2fca4), `ANFECA_SISTEMA_FINAL` (e35c5f3) y el commit `77bd071` «baseline: código maestro validado en 8097 al 2026-12-01» (201 archivos del maestro, verificados en su momento contra `codigo_actual.sha256`).
- **Base elegida: `77bd071`**, porque es el único commit que contiene las últimas correcciones del acuse de recepción (`AcuseRecepcionController`, 64 líneas distintas respecto de e35c5f3) y de selección de certificación. No incluye ningún desarrollo posterior de coordinación (R01/R02), ni ADMIN-xxx.
- Los 7 archivos de Formación académica y flujo (`FormacionPdm`, `FormacionAcademicaController`, `RequisitosFormacion`, `FormacionAcademica.vue`, `formacion-academica.blade.php`, `RegistroCompletadoController`, `Tramites`) son **idénticos** entre `e35c5f3` y `77bd071`: la ambigüedad de base no afecta a los archivos modificados.
- **Mitigación:** el paquete incluye `HUELLAS_BASE_77bd071.sha256` de los 5 archivos que modifica; el procedimiento exige compararlos contra la instalación **antes** de copiar. Si alguno difiere, detener y reportar (no se asumen equivalencias).
- Árbol limpio al iniciar; sin cambios locales preexistentes. Rama creada desde 77bd071 en un worktree aislado.

## 2. Hallazgo confirmado
`FormacionPdm::guardar()` insertaba `'pees_cedula' => null` y nunca actualizaba el atributo; `cargar()` no lo entregaba a Vue. Confirmado en la base; corregido.

## 3. Cambios (5 archivos + recursos compilados; ningún archivo nuevo de código)
| Archivo | Cambio |
|---|---|
| `app/Services/Anfeca/FormacionPdm.php` | `cargar()` entrega `cedula_origen_numero` y `cedula_ultimo_grado_numero` (texto) y su protección; `guardar()` escribe `pees_cedula` en INSERT y UPDATE; el UPDATE identifica la fila por la **llave primaria completa**; `cedulaProtegida()` y `numeroAGuardar()` |
| `app/Services/Formacion/RequisitosFormacion.php` | reglas/mensajes de cédula, `camposCedula()`, `cedulaFaltante()`; **`campos()` no se modifica** |
| `app/Http/Controllers/FormacionAcademicaController.php` | reglas por escenario en `store()`; verificación en PostgreSQL antes del evento FA en `autorizar()` |
| `resources/views/registro/formacion-academica.blade.php` | solo datos para Vue en `data-formacion` (sin CSS ni JS nuevos) |
| `resources/js/components/FormacionAcademica.vue` | campos en cada zona, validación equivalente, limpieza al cambiar de estudio, modo consulta |
| `public/build/**` | Vite 8.3.5 compilado (portable) |

No se tocaron: `RegistroCompletadoController`, `SeguimientoRegistros`, `AcuseRecepcionController`, `Tramites`, `SolicitudVista`, composer.json/lock, package*.json, rutas, config, catálogos, permisos.

## 4. Correspondencia campos ↔ PostgreSQL
| Campo Vue / formulario | Atributo | Tipo | Llave |
|---|---|---|---|
| `cedula_origen_numero` | `persona_estudio_profesional.pees_cedula` de la fila del estudio de **licenciatura de origen** | `VARCHAR(20)` NULL (confirmado en el esquema institucional de 38 tablas y en el laboratorio) | PK `(pees_id_persona_estudio_profesi, pees_id_estuido_profesional, pees_id_persona)`; FK a `estudio_profesional` y `persona` existentes |
| `cedula_ultimo_grado_numero` | idem, fila del **último grado** | idem | idem |
No se usa `pees_url_cedula` (ruta del PDF) ni `pees_url_titulo`; no hay tablas, columnas, llaves, índices, vistas, triggers, funciones ni migraciones nuevas.

## 5. Reglas de validación (Vue y Laravel equivalentes)
Obligatorio por estudio aplicable · se recorta inicio/fin · vacío o solo espacios → rechazo · máximo 20 caracteres · solo letras y dígitos, sin espacios internos ni caracteres especiales (`/^[A-Za-z0-9]+$/`) · se conserva como **texto** (ceros iniciales) · sin longitud exacta (no hay regla institucional de 7/8 dígitos; se admiten alfanuméricos) · sin unicidad global · sin consultas externas.
Mensajes: «Debes proporcionar el número de cédula profesional de tus estudios de origen.» · «…de tu último grado académico.» · «El número de cédula profesional no debe exceder los 20 caracteres.» · «…solo admite letras y números, sin espacios ni caracteres especiales.»
*Supuesto documentado:* si hubiera cédulas institucionales con guion u otro símbolo, la regla actual las rechazaría; no hay evidencia de ellas. Ajustar el patrón (una constante: `RequisitosFormacion::PATRON_CEDULA`) tras revisar los registros reales.

## 6. Escenarios académicos
1. **Solo licenciatura** (casilla desmarcada): un campo, obligatorio; el del último grado queda prohibido en servidor (`prohibited`); no se crea fila adicional ni se copia el número.
2. **Licenciatura y posgrado** (o bandera `ANFECA_DECLARACION_POSGRADO` inactiva, que equivale a este escenario): ambos obligatorios, cada uno en su fila; nunca se intercambian ni copian.
3. **Áreas que exigen posgrado:** reglas vigentes intactas (`faltaPosgradoObligatorio`); al exigirse posgrado se exige también su cédula.

## 7. Edición, autorización y bloqueo
- Antes de autorizar: se guarda con el botón **Guardar** existente (mismo formulario); se recupera desde PostgreSQL en cada carga (no de sesión).
- **Cambio de estudio:** la fila anterior se retira (comportamiento ya existente) y la nueva se inserta con el número **capturado para ese estudio**; el servidor nunca hereda el número anterior y Vue lo limpia para exigir una nueva captura (probado en Chromium). Si se vuelve al estudio guardado, se restaura su número.
- **Autorizar:** `autorizar()` lee la formación desde PostgreSQL dentro de la transacción con `SELECT … FOR UPDATE` de la solicitud y rechaza si falta alguna cédula obligatoria; no se registra el evento FA.
- **Después de autorizar o enviar:** `store()` conserva el bloqueo vigente (rechaza cualquier POST, también tras bloquear la fila dentro de la transacción); la interfaz muestra los valores en modo consulta sin `<input>`. Guardado y autorización comparten el mismo bloqueo de fila y se serializan (probado con procesos PHP simultáneos en ambos órdenes).
- **Transacción:** todo `guardar()` va dentro de la transacción existente; un fallo (p. ej. número protegido del último grado) revierte también el origen (probado).

## 8. Refrendos y números compartidos
`persona_estudio_profesional` pertenece a la **persona**, no a la solicitud: un número existente es visible en todos sus trámites. Tratamiento:
- Se recupera y se muestra el número existente; no se vuelve a pedir.
- Si el estudio **no tiene número**, se puede completar mientras la formación no esté autorizada, **actualizando solo esa fila** (sin estudios nuevos ni duplicados).
- Si **ya tiene número** y es compartido (el trámite es refrendo **o** la persona tiene otra solicitud enviada con evento `EN`), el campo es de solo lectura y el servidor rechaza cualquier cambio («ya está registrado y no puede modificarse en este trámite… comunícalo a Coordinación»). No se escribe ninguna marca: se deduce de eventos existentes.
- No se tocan histórico de certificados, números históricos, vinculación, años de refrendo, vigencia, documentos de origen protegidos ni la regla que impide sustituir título/cédula PDF de origen.
- Limitación preexistente (no modificada): al **cambiar de estudio** se retira la fila anterior, aunque esté compartida; esto ya ocurría antes de la mejora.

## 9. Compatibilidad con registros anteriores
La exigencia rige para **nuevas** autorizaciones. `RequisitosFormacion::campos()`, `RegistroCompletadoController`, `SeguimientoRegistros`, el acuse y la consulta no exigen el número; una formación ya autorizada o enviada sin número conserva su evento, estado, avance y acuse, y se muestra «No registrado» en modo consulta. No hay actualizaciones masivas ni columnas de marca.

## 10. Compatibilidad tecnológica
Laravel 13 (`composer.json`: `laravel/framework ^13.17`, platform `php 8.3.37`); **composer.json/composer.lock/package*.json sin cambios**; sin dependencias nuevas; sin `--ignore-platform-reqs`. Pruebas con **PHP 8.3.6** y **PostgreSQL 16.15** (laboratorio con el esquema institucional de 38 tablas); Vite 8.3.5, Vue 3.5. **PHP 8.3.37 y PostgreSQL 18.6 no se probaron**: la compatibilidad con 8.3.37 no se declara validada.
