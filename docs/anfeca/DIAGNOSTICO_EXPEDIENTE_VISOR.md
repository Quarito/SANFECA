# Diagnóstico de lectura: expediente del solicitante y visor documental (coordinación)

Fuente: código maestro (commit «baseline») y evidencias de PostgreSQL del 2026-12-01. **Solo lectura de código; no se ejecutó nada contra la base ni el servidor, y no se modificó ningún archivo.** Estado: pendiente de auditoría independiente.

## 1. Lo que ya existe
- Rutas `coordinacion/solicitudes/{id}` y `…/documentos/{campo}` bajo `auth` + `coordinacion`; Policy `SolicitudCertificacionPolicy` exige rol de coordinación, privilegio `consultar_expedientes` y que la solicitud esté dentro de la consulta con alcance (`ConsultaSolicitudes::permite`). Fuera de alcance responde 404.
- Descarga de documentos: valida el campo contra una lista cerrada (9 campos), rechaza borradores con 403, usa la ruta del disco (nunca expuesta), exige prefijo `anfeca/` sin `..`, y responde con `Cache-Control: private, no-store`, `nosniff` y `inline`/`attachment`.
- Fichas: folio, estado, modalidad, organismo, tipo de personal, área, fecha de envío, compromiso (aceptado/pendiente), datos personales básicos, institución, facultad, campus, zona (con advertencias), formación académica, certificado histórico y artículo 13/14 (solo refrendo). Documentos con estado de carga y «No aplica» para artículos 13/14 y último grado.
- Los documentos del solicitante se registran en `solicitud_documento` + `estado_solicitud_documento` (estado «Entregado», observación «Documento cargado por la persona solicitante.») y el comprobante digital también en `pago.pago_url_comprobante`. La ruta del archivo se deriva de `socu_id_documentacion` (no hay columna de ruta).

## 2. Hallazgos (propuestos; ninguno corregido)
| ID | Hallazgo | Severidad | Propuesta |
|---|---|---|---|
| EXP-01 | **Coordinador regional sin zonas con el modelo actual.** `AlcanceZona` deriva zonas de privilegios `alcance_zona_N` y de roles `coordinador_zona_N` (comando `AnfecaCoordinadorAlta`), pero la base solo tiene los roles solicitante/coordinador/superusuario y los privilegios consultar_solicitudes, consultar_expedientes y alcance_nacional. Un coordinador sin esos privilegios obtiene `[]` y no ve nada (falla segura), pero la asignación regional no es posible sin crear roles/privilegios. | Alta (funcional) | Decisión institucional: mecanismo de asignación de zona compatible con las tablas existentes. No crear roles ni privilegios sin autorización. |
| EXP-02 | El expediente no muestra el **acuse de recepción**; la descarga del acuse existe solo para el solicitante (`registro.acuse.descargar`). | Media | Definir si coordinación lo consulta; requeriría ruta con Policy y alcance propios. |
| EXP-03 | **Datos de contacto** incompletos: solo CURP y correo; no teléfono ni domicilio. Faltan **certificados históricos** como lista (solo el número en refrendo) y el comprobante de pago se trata como un documento más sin distinguirlo de uno físico. | Media | Verificar columnas reales de `persona`/`comunicacion` antes de proponer campos. |
| EXP-04 | Leyenda técnica visible en el expediente: «Revisión documental: pendiente (fase 6.3)». | Baja | Retirar como en COORD-013. |
| EXP-05 | Los 9 documentos están fijos en código (`DocumentosAplicables::DOCUMENTOS`) y se resuelven por campos del modelo, no por el catálogo `documento`. El catálogo ya incluye 5 (comprobante), 6 (fotografías físicas) y 7 (pago original) que no aparecen en el expediente. | Media | Mantener separados digital y físico; ver matriz COORD-019 a 026. |
| EXP-06 | «Entregado» ya significa «cargado por la persona solicitante»; reutilizarlo para recepción física mezclaría significados. | Alta (diseño) | Confirmar semántica antes de COORD-020. |
| EXP-07 | Respuestas diferenciadas: fuera de alcance → 404, borrador dentro de alcance → 403. Solo se distingue dentro del alcance autorizado; sin fuga entre zonas. | Informativa | Sin acción. |
| EXP-08 | El PDF se sirve `inline` en el mismo origen. Con `nosniff` y sin ejecución de scripts de PDF no es explotable por sí solo, pero no hay cabecera `Content-Security-Policy: sandbox` en esa respuesta. | Baja | Evaluar `Content-Security-Policy: sandbox` para respuestas de documentos. |
| EXP-09 | `rutaSegura` valida prefijo y `..`, pero la ruta proviene de la base/derivación; no hay validación de que el archivo pertenezca al folio solicitado más allá de la derivación por `socu_id`. | Baja | Prueba reproducible de correspondencia documento↔solicitud en 8097. |
| EXP-10 | La revisión documental está detrás de `ANFECA_COORDINACION_REVISION` y no debe activarse. | Informativa | Verificar en 8097 que la bandera esté en `false` (rutas devuelven 404). |

## 3. Pruebas reproducibles propuestas (en 8097, con datos ficticios)
1. Coordinador sin privilegio `consultar_expedientes` → 404 en expediente y documento.
2. Solicitud ajena a la zona (cuando exista mecanismo regional) → 404; `?v=` con token alterado → 409.
3. Documento de un borrador → 403; ruta con `../` o campo inexistente → 404.
4. Solicitante abriendo `/coordinacion/*` → denegado; coordinador abriendo `/registro/*` de solicitantes → denegado.
5. Cabeceras de la descarga (`no-store`, `nosniff`) con `curl -I` autenticado.
6. Revisión documental desactivada: `GET …/revision` → 404.
7. Visor modal: abrir PDF, cerrar con Esc, descarga, y comportamiento en 390 px.

## 4. No hecho
No se probó el visor PDF en navegador contra datos reales, ni la correspondencia con PostgreSQL por consulta (solo con las evidencias estructurales), ni los roles. No se habilitó revisión, evaluación ni dictaminación.
