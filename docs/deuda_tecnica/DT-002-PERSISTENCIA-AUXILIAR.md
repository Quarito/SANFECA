# DT-002 — Inventario de la persistencia auxiliar heredada (JSON y archivos operativos fuera de PostgreSQL)

- **Estado:** abierta (solo inventario; **no se modifica ningún mecanismo**). **Complementa** DT-001 (etapas RF/FA/DP/CA, ADR-001).
- **Método:** lectura del código de la rama `integracion/anfeca-h20-1.0.8` (`AlmacenPrivado`, repositorios y servicios que escriben archivos) y de las pruebas de laboratorio. Las rutas son relativas a `config('anfeca_8088.almacen_privado')` (`ANFECA_ALMACEN_PRIVADO`, por omisión `storage/app/private/anfeca`) salvo que se indique otra.
- **Sin evidencia institucional** sobre el contenido real de producción: lo que sigue describe el diseño del código, no archivos existentes en el 8097.

## 1. Infraestructura común (`AlmacenPrivado`)
Escritura atómica (temporal + `fsync` verificado + `rename` + `fsync` del directorio), `flock` por archivo `.lock`, permisos 0750/0640, rutas relativas validadas (sin `..`), lectura que **lanza** ante JSON corrupto. Sin versionado, sin replicación, sin bitácora de cambios, sin cifrado en reposo. Los mecanismos de §2 a §8 comparten estas propiedades y, por tanto, el mismo riesgo básico: **dependen de que el despliegue y el respaldo conserven el directorio** (bloqueante institucional vigente: `despliega-app`).

## 2. Inventario por mecanismo
| # | Mecanismo / ruta | Finalidad | Productores | Consumidores | Criticidad | Contenido (sin datos sensibles directos salvo lo indicado) |
|---|---|---|---|---|---|---|
| 1 | `etapas/s{solicitud}.json` (DT-001) | Evidencia de RF, FA, DP, CA con fecha/hora | `EtapasSolicitud` vía `RepositorioEtapas` (solo con `ANFECA_ETAPAS_JSON=true`) | `Tramites`, `ConsultaSolicitudes`, `SeguimientoRegistros`, acuses, bloqueo de formación, envío | **Crítica** (autorización) | ids, etapa, estado, fecha/hora, operación, xid, OID de base, huella |
| 2 | `procedencia/antecedentes.json` (archivo **único**) | Evidencia de que un certificado operativo proviene del histórico (transferencia de antecedentes): identidad del titular y folio acreditados | `ProcedenciaCertificados` (`registrarPendiente`/`confirmar`/`descartar`), dentro de la transacción de transferencia | `ProcedenciaCertificados::certificadosDe`, `ConsultaRefrendo` (fuente operativa), `PersistenciaAntecedentes`, `TransferenciaTransparente` | **Crítica** (decide si un antecedente es operativo y de quién) | base (nombre de la BD), lista de antecedentes: fila de certificado y refrendos, folio, ids de persona/usuario, estado, fechas. Puede contener identificadores de la persona |
| 3 | `auditoria-certificados/{certId}-{hex}.pendiente \| .confirmado.json \| .descartada.json` | Auditoría de correcciones administrativas de certificados (antes/después, motivo, vigencia, solicitudes a revisar) con protocolo pendiente→confirmado | `CorreccionCertificados` (dentro de la corrección de `certificado`/`refrendo_certificado`) | `CorreccionCertificados` (recuperación), `ProcedenciaCertificados` (alias de folios corregidos), pantalla de Certificados | **Alta** (trazabilidad de datos históricos y alias de folio usados por AUD-01) | usuario_id, certificado_id, folios, persona_id, motivo (texto libre), cambios |
| 4 | `transferencias-pendientes/u{usuario}-f{folio}.json` | Traza de transferencias individuales pendientes/omitidas por estructura (reintento seguro) | `TransferenciaTransparente` (tras autorizar la formación de un refrendo) | `TransferenciaTransparente::reintentarPendientes`, comando `anfeca:reintentar-transferencias` | Media (recuperación; la transferencia es idempotente) | usuario_id, folio, estado, motivo, intentos, fechas |
| 5 | `incidencias/{id}.json` + `bloqueos/*.lock` | Incidencias de antecedentes reportadas por solicitantes y su atención por Coordinación | `IncidenciasAntecedentes` vía `RepositorioIncidenciasArchivo` (el reporte lo origina el solicitante) | Bandeja de Coordinación (superusuario), campana, bloqueo del avance del solicitante | Alta (bloquea el avance mientras hay incidencia abierta; solo con la bandera `confirmacion_antecedentes`) | usuario_id, folio, organismo, **observación de texto libre**, huella, estado, responsables y evidencia de resolución |
| 6 | `confirmaciones/usuario-{N}-folio-{F}.json` | Confirmación «Sí/No» del solicitante sobre sus antecedentes (con huella) | `IncidenciasAntecedentes::confirmar` | Envío (`RegistroCompletadoController`), consulta de antecedentes | Alta (condición del envío cuando la bandera está activa) | usuario_id, folio, huella de antecedentes, fechas |
| 7 | `acuses/solicitud_{id}/v{NNNNNN}/{acuse.pdf, metadatos.json}` y `acuses/acuse_anfeca_{id}.pdf` (legado 1.0.5) | Acuses de recepción y sus versiones (original y actualizados) | `VersionesAcuse`, `PublicacionAcuse`, `GeneradorAcuse` | Solicitante (original), superusuario (actualizado e historial) | **Crítica** (documento entregado al solicitante) | PDF con datos personales del expediente; metadatos con huellas de expediente y PDF. **Ruta fija `storage/app/private/anfeca/acuses`** (no sigue `ANFECA_ALMACEN_PRIVADO`) |
| 8 | `acuses/solicitud_{id}/correccion_pendiente.json` | Registro de recuperación de una corrección administrativa que debe regenerar el acuse | `PendienteAcuse` (bajo `BloqueoAcuse`) | `PublicacionAcuse::vigente`, `EdicionAdministrativa` | Media-alta (consistencia de versiones) | huellas antes/después, sección, usuario. **Ruta fija**, fuera de `AlmacenPrivado` |
| 9 | Documentos de solicitantes (disco `config('anfeca_8088.disco')`, `anfeca/expedientes/...`) | PDF cargados (títulos, cédulas, constancias, comprobantes) | `DocumentosPdm`, controladores de formación/documentos, sustitución administrativa | Solicitante, Coordinación (visor) | **Crítica** | Documentos personales. Su **ruta** sí está en PostgreSQL (tablas de documentos); el binario no |
| 10 | Sesiones / caché (`storage/framework`) | Operación de la aplicación | Laravel | Laravel | No crítica | No es fuente permanente de nada (regla vigente) |

## 3. Riesgos
| Riesgo | Mecanismos | Detalle |
|---|---|---|
| **Pérdida** (despliegue, disco, restauración parcial) | 1-8 | Una actualización que sustituya el directorio, o un respaldo incompleto, elimina evidencia de procedencia, auditoría, incidencias, etapas y acuses. El **#2 es un solo archivo**: una pérdida afecta a todos los antecedentes transferidos. Solo #1 tiene detección de «pérdida probable»; #2-#8 **no** tienen diagnóstico equivalente |
| **Corrupción** | 1-8 | Detectada y no interpretada en todos (se lanza o se conserva); #2 y #3 impiden operar sobre antecedentes de esa persona hasta resolverse (diseño conservador: puede **bloquear** operaciones legítimas) |
| **Concurrencia** | 2, 5, 6 | `flock` por archivo. #2 serializa **todas** las transferencias en un solo bloqueo (cuello de botella); #5 y #6 usan bloqueo por usuario. #1, #3, #4 por solicitud/certificado |
| **Desalineación con PostgreSQL** | 1-3, 7-8 | Protocolo «pendiente → commit → confirmado» (#2, #3, #1) con conciliación; #2 y #3 **no** usan el testigo `pg_xact_status` de #1: la conciliación depende de comparar el estado de PostgreSQL (puede ser ambigua si el cambio no es observable). #7-#8 usan el bloqueo de PostgreSQL por solicitud |
| **Confidencialidad** | 2, 3, 5, 7, 9 | Contienen identificadores y texto libre; protegidos por permisos del sistema de archivos, no por cifrado. Un respaldo los copia en claro |
| **Rutas fijas** | 7, 8 | No siguen `ANFECA_ALMACEN_PRIVADO`: mover el almacén auxiliar **no** mueve los acuses |
| **Restauración no coordinada** | 1-8 | PostgreSQL y archivos de instantes distintos producen estados contradictorios; ver `scripts/operacion` (respaldo/restauración coordinados) y la política de persistencia |

## 4. Dependencias funcionales
- #2/#3 → fuente operativa de antecedentes (`ConsultaRefrendo::fuenteAntecedente`), consulta de refrendo, unicidad de folios, `certificadosDe` (AUD-01/03).
- #5/#6 → avance del solicitante y envío (solo con `ANFECA_CONFIRMACION_ANTECEDENTES=true`, apagada por omisión).
- #1 → bloqueo de formación, avance, envío y acuse (solo con `ANFECA_ETAPAS_JSON=true`, apagada por omisión).
- #7/#8 → acuse del solicitante en producción (funcionalidad **vigente**): son el mecanismo auxiliar de mayor exposición real hoy.

## 5. Respaldo y recuperación vigentes
Respaldo coordinado (`scripts/operacion/respaldo_coordinado.sh`: `pg_dump` + almacén privado + documentos + `RESPALDO.sha256`), inventario SHA-256 y validación posterior; restauración **solo en destino nuevo**; `anfeca:etapas` (recuperar, tras-restauracion, diagnosticar, exportar-eventos) **solo para #1**; `anfeca:conciliar-pendientes` (#2) y `anfeca:reintentar-transferencias` (#4); #3 se recupera al operar (`recuperarPendientes`). **No existe** hoy un diagnóstico unificado de #2-#8 ni un respaldo programado. Estado: validación de laboratorio; **ninguna validación institucional**.

## 6. Alternativa relacional futura (únicamente propuesta; requiere autorización institucional)
| Mecanismo | Alternativa | Observaciones |
|---|---|---|
| #1 etapas | Registro relacional de «autorización de etapa» por solicitud (fecha/hora) | `RepositorioEtapas` ya aísla la persistencia (DT-001) |
| #2 procedencia | Atributo/relación que acredite el origen histórico de cada `certificado` (titular + folio histórico) | Eliminaría el archivo único y su bloqueo global |
| #3 auditoría de correcciones | Bitácora relacional de cambios administrativos (quién, cuándo, antes/después, motivo) | Útil también para correcciones de expediente |
| #4 transferencias pendientes | Cola/estado relacional de transferencias o eliminar la traza si la operación pasa a ser transaccional | Hoy existe por la omisión segura ante restricciones NOT NULL |
| #5/#6 incidencias y confirmaciones | Entidades de incidencia y confirmación con estado y responsable | Depende de las reglas de Coordinación aún no autorizadas |
| #7/#8 acuses | Metadatos de versiones en PostgreSQL con huella; binario en disco | Mantiene PDF fuera de la base |
Todas requieren **revisión del modelo con la autoridad institucional** antes de cualquier diseño; no se anticipa ninguna estructura.

## 7. Acciones previstas (no ejecutadas)
1. Registrar #2-#8 en el procedimiento de despliegue y respaldo institucional (misma condición que DT-001).
2. Unificar un diagnóstico de solo lectura para #2-#8 (extender `anfeca:etapas diagnosticar` o comando hermano) — **cambio de código aún no autorizado**.
3. Hacer que acuses y almacén auxiliar compartan una única raíz configurable — **cambio sobre funcionalidad en producción: requiere autorización y pruebas de regresión de Solicitantes**.
