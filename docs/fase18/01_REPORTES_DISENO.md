# Fase 18 · Módulo Reportes (coordinación nacional y regional)

* Ruta `/coordinacion/reportes` (menú «Reportes», después de Evaluaciones/Dictamen), API `/coordinacion/api/reportes/{registros|solicitudes|evaluaciones}` y exportación `/coordinacion/reportes/{tipo}/exportar`. Solo lectura (GET); sin escrituras en PostgreSQL ni en el almacén.
* **Acceso**: coordinación nacional y regional con `consultar_solicitudes`; se deniega a solicitantes, anónimos y cuentas técnicas (aunque sean superusuarios con autorización técnica).
* **Alcance**: se reutiliza `ConsultaSolicitudes::base()` y `SeguimientoRegistros::filas()` (que ya aplican `AlcanceZona`). La zona regional se determina en el servidor; un filtro de zona ajena o «sin zona» se rechaza con 403 en tabla, filtros, catálogos, paginación y exportación.
* **Filtros con soporte real** (`ReportesCoordinacion::FILTROS_POR_TIPO`):

| Filtro | Registros | Solicitudes | Evaluaciones |
|---|---|---|---|
| Nombre/institución/folio (`q`) · folio | sí | sí | sí |
| Convocatoria (`soli_id_convocatoria`) | — | sí | sí |
| Institución · zona | sí | sí | sí |
| Área · tipo de personal | — | sí | área (sí) |
| Modalidad (primera vez/refrendo) · artículo 13/14 | trámite | sí | sí |
| Organismo de certificación | sí | sí | — |
| Estado general (borrador/enviada/completada) | — | sí | — |
| Situación del registro (clasificación de Seguimiento) | sí | — | — |
| Estado y resultado de la evaluación | — | — | sí |
| Rango de fechas | registro | envío | evaluación |

  **No existe en el modelo** (no se inventa): folio/consecutivo de evaluación (`eval_folio_evaluacion` permanece NULL), filtro por situación de la evidencia Excel (se muestra la columna), convocatoria en registros sin solicitud.
* **Evaluaciones**: una fila por solicitud enviada (LEFT JOIN a `evaluacion`, sin duplicados 1-N); puntaje, resultado (≥ 2000 Aprobado), fecha y «Evidencia Excel»: *Evidencia registrada* / *Pendiente* / *Evaluación histórica sin evidencia Excel* / *No aplica*. No se exportan rutas ni archivos.
* **Exportación XLSX real** (`XlsxFlujo`): escritura en flujo (memoria constante; 20 000 filas < 64 MB), todas las filas filtradas, encabezados institucionales con acentos, hoja «Contexto» (tipo, fecha/hora, alcance, total y filtros), nombre `ANFECA_Reporte_<Tipo>_AAAAMMDD_HHMMSS.xlsx`, sin fórmulas ni enlaces (cadenas que inician con `= + - @ TAB CR` se guardan con estilo `quotePrefix`), ceros iniciales como texto, nulos como celdas vacías. Sin CURP, RFC, contraseñas, tokens, ids de autorización ni rutas privadas.
* Interfaz: encabezado REPORTES, selector Registros/Solicitudes/Evaluaciones, filtros, Buscar/Limpiar, total, tabla numerada, paginación que conserva filtros, mensaje de carga y de «sin resultados», botón «Exportar a Excel» con icono.
