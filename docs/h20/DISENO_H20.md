# H-20 · Diseño: estados generales 7/8/9 y etapas RF/FA/DP/CA como evidencia JSON recuperable

Rama `integracion/anfeca-h20-1.0.8`. Sin tablas, columnas, llaves, índices, secuencias ni catálogos nuevos. PDM apagado; sin Password Broker ni ANUIES.

## 1. Estados generales (siempre activos)
- Las nuevas escrituras de ESTADO_SOLICITUD usan: **BO → 7 «En borrador»**, **EN → 8 «Enviado»**, **CO → 9 «Completado»** (`config anfeca_8088.estados_generales`). La aplicación **no inserta** esos registros: verifica que el catálogo institucional los contenga (ID y descripción) y se detiene si faltan (`Catalogo::estadoSolicitud`).
- Se conservan las siglas BO/EN/CO. Las lecturas son por **sigla**, nunca por ID: los históricos BO=5 y EN=3 se reconocen sin modificarse y con sus fechas.
- `anfeca:catalogos` ya no inserta nada en C_ESTADO_SOLICITUD.
- Estado general = `EstadoSolicitud` (recuperado del 8097): 7 sin EN; 8 con EN; 9 solo con CO (ID 9) + recepción física completa + integridad electrónica. `RecepcionDocumental::confirmar` ya **no registra CO** si la integridad electrónica está incompleta (la recepción física se conserva).

## 2. Etapas RF, FA, DP, CA (activables: `ANFECA_ETAPAS_JSON=true`, apagado por omisión)
`EtapasSolicitud` guarda `etapas/s{solicitud}.json` con `AlmacenPrivado` (temporal + fsync verificado + rename + fsync del directorio + flock). Contenido por etapa: solicitud, etapa, estado (pendiente/confirmada/descartada/ambigua), fecha y hora ORIGINALES, operación, xid, OID de base y huella SHA-256. Solo ids y metadatos: nada de datos personales ni documentos.
Con la bandera activa `Tramites::registrarEvento` ya **no escribe filas con los IDs 1-6**; sin ella (o si el testigo no está disponible) se conserva el comportamiento 1.0.7 (modo de compatibilidad y reversión).

### Atomicidad PostgreSQL ↔ archivos: testigo de commit
PostgreSQL y el sistema de archivos no comparten transacción. Mecanismo:
1. Dentro de la transacción de negocio, con la fila de SOLICITUD bloqueada, se obtiene `pg_current_xact_id()` (se asigna aunque la operación no cambie datos relacionales, como FA y CA) y se escribe la evidencia **pendiente** con ese xid. Si la escritura falla se lanza la excepción y **toda la transacción se revierte**.
2. Tras el commit (`afterCommit`) se pasa a **confirmada**.
3. Una evidencia pendiente **nunca** vale como autorización. Al leer (o con `anfeca:etapas recuperar`) se consulta `pg_xact_status(xid)` en la misma base: `committed` → se confirma con la fecha y hora originales; `aborted` → se descarta; `in progress` → se ignora; cualquier otra cosa o una base distinta (otro OID, p. ej. restaurada) → **ambigua**, que no cuenta.
Esto distingue commit de rollback incluso cuando FA/CA no cambian ningún dato relacional (el propio registro de commit de PostgreSQL es el árbitro), sin usar un campo ajeno ni una tabla.

### Lectura
`estado()` combina: 1) evento histórico en ESTADO_SOLICITUD (siempre reconocido); 2) evidencia JSON confirmada; 3) pendiente resuelta por testigo. No infiere autorizaciones a partir de datos completos. JSON corrupto o alterado (huella) → «corrupta»: no se confirma ni se sobrescribe, y lo histórico sigue reconociéndose.

### Consumidores actualizados (por `Tramites`, que concentra la lectura)
Datos de refrendo (RF), Formación académica y bloqueo (FA, incluida la fecha de autorización de `FormacionPdm`), Documentos probatorios (DP), Compromiso (CA), Envío, Acuses (compromiso y fecha), Transferencia transparente (disparada tras FA), Consulta de solicitudes (detalle: compromiso y estado general), Seguimiento de registros (11 etapas), Indicadores, Recepción documental (CO/EN por sigla), Evaluaciones (elegibilidad e integridad electrónica; arts. 13/14 con puntuación NULL) y barra lateral/`SolicitudActiva` (etapas confirmadas).

## 3. Reglas de Coordinación
Estado 9 solo con integridad electrónica y física. Evaluaciones solo de expedientes completos: primera vez y refrendo normal con puntuación obligatoria (mínimo aprobatorio 2 000); artículos 13/14 con su evaluación y `eval_puntuacion` NULL (resultado «Pendiente de dictamen»; no se genera dictamen, acta, certificado ni evaluadores).
