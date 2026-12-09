# F17-04 · Auditoría integral estructural y semántica del modelo

**Referencia principal (precisión Fase 17.1): modelo institucional vigente de 38 tablas.** Las referencias de 36 y 37 tablas son antecedentes históricos; sus diferencias no se clasifican como ampliaciones no autorizadas. Alcance: la totalidad del modelo (38 tablas; 36/37 solo históricos) frente al código 1.0.8 (RC3) y al código de la fase 17. Rama `integracion/anfeca-fase17`.
**Limitación explícita:** la estructura realmente instalada en **producción no estuvo disponible**; la «base» auditada es la de laboratorio (PostgreSQL 16.15), que coincide **exactamente** con el modelo físico de 38 tablas. Compatibilidad física **no es** autorización institucional.
**Nota de trazabilidad:** el prompt específico «F17-04» mencionado en el encargo no estaba en la conversación de esta sesión; la auditoría se ejecutó con los requisitos del encargo consolidado (fuentes a comparar, tablas de atención especial, verificación de certificado/evaluación, inventarios, `anfeca:verificar-esquema` y controles permanentes). Si el prompt original contiene requisitos adicionales, se atenderán sin rehacer lo entregado.

## 1. Fuentes y resultado estructural
| Fuente | Tablas | Atributos | Archivo |
|---|---|---|---|
| ANTECEDENTE HISTÓRICO · PowerDesigner anterior (con C-01) | 36 | 173 | `database/sql/oficial/anfeca_modelo_36_tablas_vigente.sql` |
| ANTECEDENTE HISTÓRICO · modelo físico de 8088 | 37 | 185 | `database/modelo_actual_8088/esquema.sql` |
| **MODELO INSTITUCIONAL VIGENTE (referencia principal)** | 38 | 190 | `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` |
| Base de laboratorio | 38 | 190 | esquema `public` |
Resultados (`anfeca:verificar-esquema`, `anfeca:auditar-modelo`; matriz completa en `MATRIZ_ESTRUCTURAL_36_37_38_BASE.md`):
* Laboratorio **= 38 tablas**: sin diferencias (`--referencia=fisica`).
* Laboratorio frente a 37 tablas: 3 diferencias (tabla `organismo_accede_certificacion`, `persona.pers_id_organismo_accede_certificacion`, FK asociada) — **antes «NO DOCUMENTADAS»; ahora A-09 y A-10**.
* Laboratorio frente a PowerDesigner de 36: 20 diferencias, todas clasificadas (A-01…A-10, T-01, T-02) como **elementos incorporados al modelo vigente de 38 tablas** (no como ampliaciones no autorizadas); su FK, índices y secuencias se verifican individualmente en la matriz.
* 23 diferencias de atributos entre las cuatro fuentes (tabla en la matriz); tras normalizar `SERIAL`/`INT4` no quedan diferencias de tipo salvo `tico_tipo_convocatoria` (50 → 150) ni de nulabilidad salvo `institucion.{numero_afiliacion, facultad, zona}` (T-01).
* **Corregido en el verificador:** la referencia `fisica` apuntaba a un archivo inexistente (`certificacion_anfeca_final.sql`); ahora usa el modelo de 38 tablas y se añade `fisica37`. Se registraron A-09 y A-10 en el inventario (`config/anfeca_8088.php`, `docs/anfeca/AMPLIACIONES_MODELO.md`).

## 2. Operaciones de lectura y escritura
`INVENTARIO_OPERACIONES_LECTURA_ESCRITURA.md` (escaneo estático de `app/`). 38 tablas: 17 reciben escrituras desde la aplicación; 21 solo lectura o sin uso (`acta`, `dictamen`, `tipo_dictamen`, `certificacion`, `convocatoria` (solo lectura), `rol`, `privilegio`, `rol_privilegio`, catálogos…). **`dictamen`, `tipo_dictamen` y `acta` no tienen ninguna lectura ni escritura** (coherente con dictámenes demostrativos sin persistencia). Los catálogos del modelo no se escriben, con la excepción del hallazgo H-F17-05.

## 3. Atributos reutilizados con otra finalidad y usos semánticos (hallazgos)
| Id | Gravedad | Hallazgo | Evidencia | Estado / acción |
|---|---|---|---|---|
| H-F17-01 | Alta | `anfeca:coordinador-alta … coordinador_zona` crea el rol `coordinador_zona_N`; la aplicación solo reconoce `coordinador` como regional (`Cuenta::esCoordinadorZona`). Las cuentas así creadas no pueden operar | Diagnóstico F17-01, `DiagnosticoAcceso` (`ROL_HEREDADO_COORDINADOR_ZONA_N`) | **Abierto**: requiere decisión (no se cambia sin autorización) |
| H-F17-02 | Alta (decisión estructural) | `certificado.cert_id_evaluacion` es **NOT NULL** en 36/37/38 y base; `PersistenciaAntecedentes` intenta registrar antecedentes con `NULL`. El código **ya se bloquea** en una base estricta (`estructuraAptaParaTransferencia`) y no inventa evaluaciones, pero **el 8097 permitía NULL** (diferencia de nulabilidad previamente identificada) y las pruebas de laboratorio ejecutan `ALTER … DROP NOT NULL` en su copia | `PersistenciaAntecedentes.php:37-60`, `config/anfeca_8088.php` (`nulabilidad_autorizada = []`), `ejecutar_regresion.sh`, `pruebas_c5_*` | **Abierto**: no se modifica la nulabilidad. Verificar en producción con la consulta §4. Las pruebas que relajan la columna son de laboratorio y se rotulan así |
| H-F17-03 | Media | `usuario.usua_estatus` mezclaba cuenta y autorización de datos | F17-02/F17-03, ADR-003 | **Resuelto en código con transición** (bandera apagada por omisión); histórico conservado |
| H-F17-04 | Media | Con `ANFECA_ETAPAS_JSON=false` (omisión) las etapas RF/FA/DP/CA se siguen escribiendo en `estado_solicitud` con IDs 1–6 del catálogo `c_estado_solicitud` (filas creadas por el desarrollo, no por el modelo institucional) | `Tramites::registrarEvento`, `EtapasSolicitud` | **Abierto (OBS-JSON)**: el estado efectivo en producción debe confirmarse (`Estado del sistema`) |
| H-F17-05 | Media | La aplicación **inserta** en el catálogo `estudio_profesional` (títulos nuevos) con el marcador `espr_estado='ACT'` y `espr_id_area_certificacion` (A-04) y las clases se llaman `*AnuiesPostgres` | `RegistrarTituloProfesional.php:42` | **Abierto**: confirmar autorización de escritura de catálogo y que no se consulte ninguna fuente ANUIES externa (la clase solo lee PostgreSQL) |
| H-F17-06 | Media (reclasificado) | La aplicación **escribe** tres atributos que **pertenecen al modelo vigente de 38 tablas** (ya no se consideran ampliaciones no autorizadas); queda por confirmar su semántica y uso funcional: `persona.pers_id_organismo_accede_certificacion` (A-10), `solicitud_documento.sodo_url` (A-08), `estudio_profesional.espr_id_area_certificacion` (A-04) | Inventario de escrituras | **Reclasificado**: la dependencia es sobre elementos del modelo vigente; se mantiene la auditoría semántica de cada uno (C04) |
| H-F17-07 | Baja | `persona.pers_id_institucion`/`pers_num_afiliacion_institucion` definen la zona de los coordinadores regionales (reutilización de «afiliación» como «adscripción») | `RegistroCoordinador`, `AlcanceZona` | Documentado (semántica aceptada en fases previas) |
| H-F17-08 | Baja | `usuario.usua_nombre` es el correo y no hay unicidad en el modelo; el acceso rechaza duplicados | `ProveedorCuentas` | Documentado; el diagnóstico lo reporta |
| H-F17-09 | Baja | `evaluacion.eval_folio_evaluacion` (A-07) no se escribe: no hay regla de folio | inventario | Documentado |
| H-F17-10 | Media | Los privilegios del rol `coordinador` (regional vigente) no existen en `rol_privilegio` del laboratorio; las cuentas creadas por interfaz «permanecen bloqueadas» hasta que la institución los asigne | `RegistroCoordinador` (comentario), `rol_privilegio` | **Abierto**: propuesta en `docs/fase17/PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md` (no se insertan registros) |
| H-F17-11 | Baja | `SembrarLaboratorioAnfeca` escribe `institucion`, `sede`, `historico_certificado`; está **excluido del paquete** (lista permitida) | `LISTA_PERMITIDA.txt` | Controlado |

## 4. Certificados y evaluaciones (verificación solicitada)
* En el modelo estricto **todo `certificado` tiene `cert_id_evaluacion`** por restricción NOT NULL + FK; la aplicación **no emite certificados nuevos** (emisión suspendida) y **sí crea una `evaluacion` para toda solicitud evaluada**, incluso sin puntuación (arts. 13/14 → `eval_puntuacion = NULL`, «Pendiente de dictamen»).
* Las únicas altas de `certificado`/`refrendo_certificado` son de **antecedentes históricos** (H-F17-02) y requieren que la base admita NULL; en una base estricta no se ejecutan.
* Consultas de verificación para producción (solo lectura):
```sql
SELECT is_nullable FROM information_schema.columns WHERE table_name='certificado' AND column_name='cert_id_evaluacion';
SELECT count(*) FROM certificado WHERE cert_id_evaluacion IS NULL;                       -- debe ser 0 si la columna es NOT NULL
SELECT count(*) FROM refrendo_certificado WHERE rece_id_evaluacion IS NULL;               -- antecedentes sin evaluación (permitido por el modelo)
SELECT count(*) FROM evaluacion e WHERE NOT EXISTS (SELECT 1 FROM solicitud s WHERE s.soli_id_solicitud = e.eval_id_solicitud);  -- 0
```
## 5. Controles preventivos permanentes
Ver `docs/arquitectura/CONTROL_LIBERACION.md`, `AGENTS.md` y `CLAUDE.md` (regla 14). Herramientas: `anfeca:verificar-esquema` (`oficial`, `fisica`, `fisica37`), `anfeca:auditar-modelo`, `escanear_persistencia.py`.
