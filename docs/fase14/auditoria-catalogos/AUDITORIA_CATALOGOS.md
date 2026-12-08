# Fase 14 · Auditoría integral de catálogos (estructura y contenido)

**Alcance:** análisis estático del repositorio (código, configuración, scripts, documentación) + comando de solo lectura
`php artisan anfeca:auditar-catalogos [--json]` (nuevo; no escribe, no usa DDL). **No se ejecutó nada en 8097 ni en producción.**
La salida adjunta (`salida_laboratorio_NO_PRODUCCION.txt`) proviene de la base de laboratorio con datos ficticios y **no representa**
el contenido del 8097: sirve para mostrar el formato. Para auditar un ambiente real, ejecutar el comando en él (solo lectura) y adjuntar la salida.

## 1. Fuentes de referencia y su límite
| Fuente | Qué contiene | Límite |
|---|---|---|
| `database/sql/oficial/*` (PowerDesigner, 36/38 tablas) | **Estructura**; 0 `INSERT` | No hay contenido de catálogo original autorizado en el repositorio |
| `database/modelo_actual_8088/catalogos.sql` | Datos reales exportados de 8088: `area_certificacion` (5) y `c_estado_solicitud` (9) | Es un volcado de un ambiente de desarrollo: **no demuestra** qué filas eran originales |
| Instrucción institucional Fase 14 | `documento` (7 ids), `estado_documento` (3 ids), estados administrativos (En borrador/Enviado/Completado) | Es la única referencia de contenido autorizado disponible |
| `docs/anfeca/INVENTARIO_CATALOGOS.md` | Catálogos exportados vs. pendientes | Reconoce que el resto «no se exportó» |

**Conclusión:** el contenido *original autorizado* solo puede confirmarse parcialmente. Toda clasificación «original» marcada abajo como *candidato* requiere confirmación institucional (backup/modelo original del catálogo).

## 2. Mecanismos que insertan o modifican catálogos (hallazgos)
| # | Mecanismo | Qué hace | Riesgo |
|---|---|---|---|
| M-1 | `php artisan anfeca:catalogos` (`CargarCatalogosAnfeca`), tomando valores de `config/anfeca_8088.php` | **INSERTA** filas faltantes en `c_estado_solicitud`, `tipo_comunicacion`, `documento`, `estado_documento`, `nivel_profesional`, `area_certificacion`, `articulo_subindice`, `tipo_convocatoria`, `privilegio`, `rol`, `rol_privilegio` (y `convocatoria` de laboratorio con `--convocatoria-anio`) | **ALTO**: es la fuente probable de las filas 1–6 de `c_estado_solicitud` y puede introducir documentos/estados/roles no autorizados |
| M-2 | `anfeca:catalogos --solo-documentos` | Inserta 10 tipos de documento y 5 estados documentales de la configuración | **ALTO** si se ejecuta en un ambiente con catálogo institucional (ver C-2, C-3) |
| M-3 | `Catalogo::estadoSolicitud/documento/estadoDocumento` | Solo **lee** por *descripción exacta*; si falta lanza error (no inserta) | Medio: acopla el código a descripciones |
| M-4 | `Tramites::registrarEvento` | Inserta en `estado_solicitud` (no en el catálogo) con `esso_id_c_estado_solicitud` + `esso_siglas` | Medio (ver C-1) |
| M-5 | `scripts/anfeca_8090/parche_h013_h019/sql/h015_corregir_personal.sql` | `UPDATE`/`DELETE` sobre `tipo_personal_academico` (script manual, no automático) | Medio: distribuido dentro de paquetes previos |
| M-6 | `database/modelo_actual_8088/catalogos.sql`, scripts de laboratorio (`SembrarLaboratorioAnfeca`, `scripts/.../pruebas/*.sql`) | Cargas de datos | Bajo si solo se usan en laboratorio (incluidos en el repositorio, **excluidos del TAR**) |
| M-7 | `database/seeders/DatabaseSeeder.php`; migraciones | **No hay migraciones** en el repositorio; el seeder no carga catálogos | Sin hallazgo |

## 3. Desviaciones por catálogo
Riesgo: **A**lto (afecta datos/flujo de Solicitantes en producción), **M**edio, **B**ajo.

### C-1 `c_estado_solicitud` — Riesgo A
- Contenido 8097/8088 (9 filas): 1 Datos de refrendo registrados · 2 Formación académica autorizada · 3 Enviada · 4 Documentos probatorios registrados · 5 Borrador · 6 Compromiso de entrega aceptado · 7 En borrador · 8 Enviado · 9 Completado.
- **Autorizadas (candidatas):** 7, 8, 9 (por denominación; confirmar identificadores).
- **Incorporadas por el desarrollo (M-1):** 1–6, mapeadas desde `config('anfeca_8088.estados_solicitud')` = BO, RF, FA, DP, CA, EN. CO usa el ID 9.
- **Dependencia funcional:** `Catalogo::estadoSolicitud` resuelve por descripción → los eventos nuevos usan **5 (Borrador)** y **3 (Enviada)**, no 7 ni 8. `estado_solicitud.esso_siglas` (BO/RF/FA/DP/CA/EN/CO) es la que consumen `Tramites`, `SolicitudActiva`, `ConsultaSolicitudes`, `SeguimientoCertificaciones`, `RecepcionDocumental` y los acuses. Los eventos RF/FA/DP/CA además sirven de **evidencia de autorización con fecha y hora**.
- **Impacto en producción:** las solicitudes existentes referencian 1–6 por FK; eliminar o renumerar rompería históricos y bloquearía el flujo vigente.
- **Compatibilidad histórica:** el código lee por `esso_siglas`, nunca por el ID. Esto permite una transición sin tocar datos antiguos.

### C-2 `documento` — Riesgo M/A
- Autorizado (7): 1 Constancia de antigüedad · 2 Carta solicitud Art. 14 · 3 Constancia Art. 14 · 4 Documento probatorio Art. 14 · 5 Comprobante de pago · 6 Fotografías físicas · 7 Comprobante de pago original.
- La configuración exige además **cinco** descripciones **no autorizadas**: «Título de licenciatura (origen)», «Cédula de licenciatura (origen)», «Título del último grado», «Cédula del último grado», «Enlace de evidencias» (M-2).
- `Catalogo::documento()` falla si la descripción no existe → en un catálogo estrictamente autorizado, los flujos que dependan de esas cinco claves (documentos académicos en `DocumentosPdm`) dejarían de funcionar o forzarían a ejecutar `anfeca:catalogos` y **contaminar** el catálogo.
- «Fotografías físicas» y «Comprobante de pago original» (6, 7) **no están en la configuración**: `RecepcionDocumental` las usa por ID fijo (6 y 7). Funciona solo si el ambiente conserva los IDs institucionales.
- **Riesgo adicional:** los IDs institucionales (1–7) no coinciden con los que crea la aplicación en una base nueva (ver salida de laboratorio); el código por descripción lo tolera, el código por ID fijo no.

### C-3 `estado_documento` — Riesgo M
- Autorizado (3): 1 Entregado · 2 Rechazado · 3 Validado.
- La configuración define 5: añade «Sustituido por una versión posterior» y «Con observaciones de la coordinación» (M-2). `DocumentosPdm` escribe `SUSTITUIDO` en sustituciones y `Catalogo::estadoDocumento('SUSTITUIDO')` fallará si esa fila no existe.
- `CARGADO`=«Entregado» y `NO_VALIDO`=«Rechazado» coinciden con filas autorizadas.

### C-4 `rol`, `privilegio`, `rol_privilegio` — Riesgo M
- La configuración crea `coordinador_zona_1..7`, y los privilegios `alcance_nacional`, `alcance_zona_1..7`, `consultar_*`, `revisar_documentos`, `solicitar_certificacion`.
- La instrucción institucional habla de tres perfiles (Solicitante, Superusuario, Coordinador de zona). En la base de laboratorio ya existe un rol genérico `coordinador`. **Confirmar** cuáles roles/privilegios son los autorizados; el código de `AlcanceZona` usa los de zona. No cambiar sin autorización.
- Observado en laboratorio: privilegios duplicados por nombre (`alcance_zona_5`, `alcance_zona_7`) → verificar en 8097 (no hay UNIQUE por nombre).

### C-5 `tipo_dictamen` — Riesgo B
- Vacío en 8097. **No se inserta nada.** Impide integrar dictámenes (ver impedimento en H-15).

### C-6 Demás catálogos (`nivel_profesional`, `area_certificacion`, `articulo_subindice`, `tipo_convocatoria`, `tipo_comunicacion`, `tipo_personal_academico`, `organismo_accede_certificacion`, `convocatoria`) — Riesgo B/M
- `area_certificacion` 8088: 5 filas reales (la 5.ª «Otras Disciplinas Vinculadas al Ámbito Económico Administrativo» difiere de la configuración «Disciplinas vinculadas al ámbito económico-administrativo»; la aplicación tolera la equivalencia por `areas_certificacion_equivalentes`, sin insertar).
- `tipo_convocatoria` y `articulo_subindice`: valores por configuración (ANFECA/CACSLA/CACECA; 13.1, 14, 14.1–14.3). Si faltan, M-1 los inserta: confirmar contra el catálogo institucional.
- `convocatoria` con `--convocatoria-anio`: **solo laboratorio** (monto 0, puntuación 0–100); jamás en producción.
- `tipo_personal_academico`: el parche M-5 modifica/borra filas.

## 4. Impacto potencial sobre producción
- Producción (1.0.5) **ya contiene** las filas 1–6 y los documentos/estados que la aplicación necesitó (si se ejecutó M-1/M-2). Todo ello está referenciado por FK desde solicitudes reales → **no eliminar ni renumerar**.
- Riesgo de regresión de Solicitantes: cualquier cambio que haga escribir eventos con otros IDs o que exija descripciones diferentes, o que ejecute `anfeca:catalogos` en un ambiente institucional.
- El paquete 1.0.6/1.0.7 **no ejecuta** `anfeca:catalogos` en el despliegue. Verificar que ningún procedimiento de instalación lo invoque (revisar `scripts/` y manuales previos).

## 5. Estrategia de regularización NO destructiva (propuesta; requiere autorización expresa)
1. **Congelar la inserción automática:** `anfeca:catalogos` pasa a *solo diagnóstico* en ambientes con catálogo institucional (propuesta de código; no se aplica a producción).
2. **Compatibilidad histórica permanente:** mantener lectura por `esso_siglas`; añadir (sin escribir) una vista lógica «sigla → estado administrativo» en código (BO/…→ En borrador; EN→ Enviado; CO→ Completado; RF/FA/DP/CA → *etapas*, no estados).
3. **Escritura futura sin catálogos nuevos:** nuevos eventos BO/EN/CO podrían referenciar los IDs autorizados 7/8/9 **ya existentes**; RF/FA/DP/CA seguirían apuntando a 1/2/4/6 mientras no exista una evidencia alternativa de autorización. No requiere INSERT ni DDL.
4. **Documentos y estados:** sustituir la dependencia de las cinco descripciones no autorizadas por claves resueltas sobre el catálogo institucional (o por almacenamiento ya autorizado) tras decidir con la institución; no insertar.
5. **Verificación previa a cualquier cambio:** ejecutar `anfeca:auditar-catalogos --json` en 8097 (solo lectura) y en una copia de producción; contrastar con respaldo verificable.
6. **Reversión:** al no modificar datos, la reversión es retirar el código; si en el futuro se actualizan IDs de eventos, conservar respaldo previo y un registro por solicitud.

## 6. Pendientes institucionales (no resueltos por código)
- Confirmar el contenido original autorizado de **todos** los catálogos (hoy solo `documento` y `estado_documento` están confirmados por instrucción).
- Confirmar si 7/8/9 de `c_estado_solicitud` son los autorizados y su origen (el orden de IDs sugiere que 1–6 se insertaron primero).
- Decidir el destino de los cinco documentos y dos estados documentales incorporados por la aplicación.
- Confirmar roles/privilegios autorizados.
