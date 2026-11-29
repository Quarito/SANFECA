# OBS-027 · Convocatorias desde PostgreSQL: diagnóstico, estructura, matriz de elegibilidad y decisiones pendientes

## 1. Diagnóstico de la implementación anterior (3480c68)

| Punto | Antes (3480c68) | Ahora (V2) |
|---|---|---|
| Certificaciones ofrecidas | Lista fija en Vue: `const certificaciones = ['ANFECA']` | `Convocatorias::estadoPantalla()` desde `convocatoria` + `tipo_convocatoria` + `certificacion` |
| Validación del servidor | `Rule::in(['ANFECA'])` | `Rule::in(certificacionesPermitidas())`: certificaciones con convocatoria vigente (más la del borrador en curso) |
| Convocatoria de la solicitud | Constante `ANIO_CONVOCATORIA_8090` y `CASE` por año | `Convocatorias::aplicable()` por certificación, modalidad, tipo de personal y fecha |
| Fechas de registro | No se consultaban | `conv_fecha_inicio_registro` ≤ hoy ≤ `conv_fecha_fin_registro` (inclusivo), hoy = fecha del servidor de aplicación en `America/Mexico_City` |
| Folio sin convocatoria | Se consumía `nextval` antes de validar | La convocatoria se resuelve **antes** de `nextval`: un inicio rechazado no consume folio ni crea solicitud |
| Envío fuera de plazo | Sin control | Revalidación dentro de la transacción de `confirmar`; el borrador se conserva y el envío se bloquea |

## 2. Estructura utilizada (solo lectura, sin cambios)

| Tabla.columna | Tipo | Uso |
|---|---|---|
| `convocatoria.conv_id_convocatoria` | integer PK | Identificador asignado a `solicitud.soli_id_convocatoria` |
| `convocatoria.conv_fecha_inicio_registro` / `conv_fecha_fin_registro` | DATE NOT NULL | Periodo de registro (inclusivo) |
| `convocatoria.conv_id_tipo_convocatoria` | FK | `tipo_convocatoria.tico_estado` (habilitación, `ACT`) y `tico_siglas` (referencia) |
| `convocatoria.conv_id_certificacion` | FK | `certificacion.certi_nombre` (prioritaria cuando existe) |
| `convocatoria.conv_anio`, `conv_nombre` | — | Presentación y avisos |
| `solicitud.soli_id_convocatoria` | FK, admite NULL | Vínculo de cada solicitud con su convocatoria; históricas intactas |

No existen columnas de **modalidad** (primera vez/refrendo) ni de **tipo de personal**. Se resuelven con la regla aprobada en
`config/anfeca_8088.php` → `convocatorias_reglas` (por id de convocatoria), conforme a las asociaciones verificadas para OBS-033 (ver sección 4).

Precedencia para la certificación de una convocatoria: 1) `certificacion.certi_nombre`; 2) regla de configuración; 3) `tico_siglas`.
Si 1 y 2 discrepan, la convocatoria es **inconsistente** y no se ofrece. Una discrepancia solo de siglas se informa (diagnóstico) sin bloquear.

## 3. Matriz de elegibilidad

| Situación | Condición | ¿Se ofrece? | ¿Inicia solicitud? | Mensaje |
|---|---|---|---|---|
| Vigente | `ACT`, certificación soportada, regla aplicable, inicio ≤ hoy ≤ fin | Sí | Sí, con la convocatoria asignada | — |
| Sin convocatoria | Ninguna fila o ninguna aplicable | No | No (sin folio) | «Actualmente no existe una convocatoria vigente para iniciar su solicitud de certificación. Consulte los periodos de registro establecidos por la ANFECA.» |
| Futura | hoy < inicio | No | No | «El periodo de registro de esta convocatoria aún no ha iniciado. Consulte las fechas establecidas para realizar su solicitud.» |
| Vencida | hoy > fin | No | No | «El periodo de registro de esta convocatoria ha concluido. Por el momento no es posible iniciar una nueva solicitud.» |
| Día exacto de inicio / cierre | hoy = inicio o hoy = fin | Sí | Sí | — |
| Deshabilitada | `tico_estado` ≠ `ACT` | No | No | Mensaje de «sin convocatoria» |
| Periodo inconsistente | inicio > fin | No | No | Mensaje de «sin convocatoria» |
| Certificación de la BD contraria a la regla | 1 ≠ 2 | No | No | Mensaje de «sin convocatoria» (diagnóstico la reporta) |
| Otra certificación (CACECA, CACSLA) | No está en `certificaciones_soportadas` | No | No (también por HTTP manipulado) | — |
| Sin regla autorizada | Vigente sin entrada en `convocatorias_reglas` y sin certificación en BD | No | No | — |
| Modalidad no admitida | p. ej., solo primera vez vigente y se pide refrendo | Parcial | No para la modalidad excluida | «no aplica» / cierre |
| Tipo de personal no admitido | Tipo fuera de la regla | Se filtra en pantalla | No | Mensaje de validación |
| Múltiples aplicables | Dos vigentes para la misma combinación | — | No (ambigüedad) | Mensaje institucional; requiere corrección de datos |
| Borrador y convocatoria cerrada | Solicitud no enviada, fin < hoy | — | — | Borrador conservado; envío bloqueado: «El periodo de registro de la convocatoria de su solicitud ha concluido. Su información se conserva, pero no es posible enviarla fuera del plazo.» |
| Solicitud enviada / acuse | Cualquier estado de la convocatoria | — | — | Consulta y acuse disponibles |
| PostgreSQL no disponible | Error de conexión | — | No | Error 500 genérico sin detalles técnicos |

## 4. Consulta de diagnóstico (solo lectura)

`scripts/anfeca_8090/parche_obs_025_028/diagnostico_convocatorias.sql` lista cada convocatoria con su situación calculada a la fecha de
`America/Mexico_City`, la certificación por cada fuente y las discrepancias. **Debe ejecutarse en 8090 antes de aplicar el parche.**

### Cotejo institucional comunicado para OBS-033

| Convocatoria | Modalidad | Personal activo autorizado | Inicio | Cierre | Año | Estado |
|---|---|---|---|---|---:|---|
| 1, PTC-PMT-PV | Primera vez | 1 y 2 | 2026-11-30 | 2027-02-26 | 2027 | ACT |
| 2, PTC-PMT-REF | Refrendo | 1 y 2 | 2026-11-30 | 2027-02-26 | 2027 | ACT |
| 3, PAES-PV | Primera vez | 3 | 2026-11-30 | 2027-02-26 | 2027 | ACT |

Las fechas y el estado de la tabla son evidencia comunicada por la administración. La aplicación consulta PostgreSQL en ejecución. En America/Mexico_City ambos días extremos están incluidos. Los trámites nuevos se bloquean antes de la apertura y el envío se bloquea después del cierre. Los borradores ya registrados y los acuses siguen disponibles conforme a sus reglas.

## 5. Pruebas (30 obligatorias + servicio)

`prueba_obs_027_028.py` (grupo 9 de la batería): 38/38 aprobadas (30 casos OBS-027 numerados 01–30 y 8 de OBS-028).
`prueba_convocatorias_servicio.php`: 9/9 aprobadas (fecha institucional a las 03:30 UTC, ambigüedad, sin regla, inconsistencia,
tabla vacía; transacción revertida). Prueba 28 de PostgreSQL caído: aprobada (500 sin SQLSTATE ni traza).
Las fechas se simulan modificando únicamente filas de la base de **laboratorio** y se restauran al terminar.

## 6. Decisiones institucionales pendientes

1. Cotejar las conexiones reales de 8080 y 8090 antes de generar el paquete de datos.
2. Conservar la regla de clasificación autorizada para las tres convocatorias y revisar expresamente cualquier convocatoria futura.
3. Activación futura de CACECA/CACSLA solo con soporte funcional completo.
