# Matriz de correspondencia con PostgreSQL (R02)

Fuente de verdad: modelo institucional de 38 tablas. Estructura verificada en laboratorio: 516 elementos, **0 diferencias** antes/después. Todas las operaciones de R02 son **lecturas**; ninguna relación se infiere por nombre.

| Función | Tabla.campo (tipo) | PK | FK existente | Relación · cardinalidad | Catálogo / valores | Servicio · componente | Regla | Evidencia |
|---|---|---|---|---|---|---|---|---|
| Documentos de formación (título, cédula) | `persona_estudio_profesional.pees_url_titulo` varchar(300) NULL, `pees_url_cedula` varchar(180) NULL, `pees_cedula` varchar(20) | `(pees_id_persona_estudio_profesi, pees_id_estuido_profesional, pees_id_persona)` | `fk_persona__relations_persona`, `fk_persona__relations_estudio_` | N filas : 1 persona. **Es por persona, no por solicitud** (sin historial por trámite) | `estudio_profesional.espr_estado` (3), `espr_id_nivel_profesional` → `nivel_profesional` | `FormacionPdm::cargar`, `DocumentosAplicables::ruta` | La ruta en `pees_url_*` ES la referencia; cargado si el archivo existe | R02 pruebas 1, 10 |
| Nivel (origen/último) | `estudio_profesional.espr_id_nivel_profesional` int | `espr_id_estudio_profesional` | `fk_estudio__reference_nivel_pr`, `fk_estudio_area_certificacion` | N : 1 | `nivel_profesional` (Licenciatura, Especialidad, Maestría, Doctorado) | `FormacionPdm`, `RequisitosFormacion` | Sin posgrado declarado: los documentos del último grado no aplican | R02 (formación) |
| Documentos probatorios y de artículo 13/14 | `solicitud_documento.socu_id_documento` int, `socu_id_solicitud` int, `socu_fecha` date, `socu_hora` time, `sodo_url` varchar NULL | `socu_id_documentacion` | `fk_solicitu_relations_document`, `fk_solicitu_tiene_as_solicitu` | 1 solicitud : N filas (versiones). Archivo en `{carpeta}/{SOLI}/{SOCU}.ext` (el modelo no tiene columna de ruta) | `documento.docu_descripcion` varchar(150) + `docu_estatus='ACT'`, resuelto por la descripción de `config/anfeca_8088.php` (mecanismo ya existente) | `DocumentosPdm::vigentes/rutaDe`, `DocumentosAplicables::referenciaRegistrada` | Fila vigente (último estado ≠ «Sustituido») sin archivo = **No disponible** | R02 pruebas 10, 10b |
| Estado de la versión del documento | `estado_solicitud_documento.esdo_id_estado_documento` int, `esdo_observacion` varchar(300) | `esdo_id_estado_solicitud_docume` | `fk_estado_s_relations_solicitu`, `fk_estado_s_relations_estado_d` | 1 fila de documento : N estados | `estado_documento.esdo_estado_documento` (Entregado, Sustituido, Validado, Con observaciones, Rechazado) | `DocumentosPdm::vigentes` | Solo se distingue «Sustituido»; los de revisión no se usan (revisión desactivada) | R02 |
| Comprobante de pago | `pago.pago_url_comprobante` varchar(255) | `pago_id_pago` | `fk_pago_reference_solicitu` | 1 solicitud : N | — | `DocumentosPdm::guardar` (módulo de solicitantes) | La consulta usa `solicitud_documento` (mismo criterio que seguimiento y acuse) | — |
| Supuesto e inciso art. 13/14 | `solicitud.soli_art13`, `soli_art14` bool, `soli_id_articulo` int → `articulo_subindice.arce_subindice` varchar(10) | `soli_id_solicitud` | FK de `solicitud.soli_id_articulo` a `articulo_subindice` | N : 1 | 13.1, 14, 14.1, 14.2, 14.3 | `Tramites::vista`, `RequisitosArticulo::documentos` | 13.1/14.1 → solicitud + constancia; 14/14.2/14.3 → solicitud + probatorio | R02 pruebas 3, 4 |
| Envío, compromiso, refrendo, formación autorizada | `estado_solicitud.esso_siglas` varchar(2) (EN, CA, RF, FA, DP, BO), `esso_fecha`, `esso_hora` | `esso_id__estado_solicitud` | `fk_estado_s_reference_solicitu`, `fk_estado_s_relations_c_estado` | 1 solicitud : N eventos | `c_estado_solicitud` (6 filas) | `Tramites` | Enviada = existe evento EN | R02 2, 5, 6; seguimiento |
| Acuse (disponibilidad) | evento `EN` anterior | — | — | Se genera al vuelo; no se almacena | — | `AcuseRecepcionController` (sin cambios) | Disponible solo si enviada | R02 13, 14 |
| Estado de revisión administrativa | — | — | — | **No se muestra**: no hay funcionalidad habilitada ni datos | — | `RevisionDocumentalController` (404) | — | R02 7 |

## Discrepancias catálogo ↔ configuración (sin resolver agregando registros)
1. `config/anfeca_8088.php` lista 10 documentos: los 4 de formación **no se guardan en `solicitud_documento`** (viven en `pees_url_*`), por lo que no necesitan fila en `documento`; `Catalogo::documento()` solo se invoca para los 5 probatorios/artículo y el enlace. Las filas de formación en `documento` solo las usa `anfeca:catalogos`.
2. «Enlace de evidencias» se exige en `documento` solo si se guarda un enlace (primera vez).
3. Estados de documento: carga usa «Entregado»; «Sustituido» se necesita al reemplazar; los otros tres solo la revisión documental (desactivada).
4. Estados de solicitud: BO, RF, FA, DP, CA, EN coinciden con `c_estado_solicitud` (6 filas) en el laboratorio; **8097 por confirmar**.
5. Roles y alcance regional: código espera `coordinador_zona_N` + `alcance_zona_N`; no están demostrados en 8097 (EXP-01).

**Consulta de solo lectura sugerida para 8097** (confirma 1–4; no modifica nada):
`SELECT docu_id_documento, docu_descripcion, docu_estatus FROM documento ORDER BY 1;` ·
`SELECT esdo_id_estado_documento, esdo_estado_documento, esdo_estado FROM estado_documento ORDER BY 1;` ·
`SELECT ceso_id_c_estado_solicitud, ceso_estado_solicitud FROM c_estado_solicitud ORDER BY 1;` ·
`SELECT arce_id_articulo, arce_subindice FROM articulo_subindice ORDER BY 1;`
