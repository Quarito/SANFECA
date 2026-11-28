# Pendientes de autorización y bloqueos

| # | Tema | Situación | Impacto | Propuesta mínima |
|---|---|---|---|---|
| 1 | **Domicilio completo** (`domicilio.domi_id_colonia`) | `domicilio` solo guarda calle, números y entidad. El código postal, la colonia y el municipio se validan contra SEPOMEX pero **no se persisten**. La propuesta de FK a `colonia` sigue sin autorizar | **Bloqueo crítico para la liberación**: según la regla vigente, un domicilio sin CP, colonia ni municipio persistidos es incompleto. El flujo funciona en laboratorio, pero **no debe habilitarse en producción** | Autorizar `domicilio.domi_id_colonia → colonia` (la colonia determina CP, municipio y entidad), con respaldo y reversión |
| 2 | Clasificación formal de ampliaciones A-01..A-08 | Conservadas físicamente; A-04 con uso operativo instruido | Documental | Registrar la autorización en `CORRECCIONES_AUTORIZADAS.md` |
| 3 | `c_estado_solicitud` 7, 8 y 9 (En borrador, Enviado, Completado) | No se usan; posibles duplicados semánticos | Riesgo de interpretación en reportes | Decidir su uso; no se fusionan |
| 4 | `certificacion` y `conv_id_certificacion` | Catálogo no exportado; el rol de la aplicación no tenía SELECT | Selección de certificación por `tipo_convocatoria` | Exportar el catálogo y conceder SELECT (ver #5) |
| 5 | Permisos de `anfeca_8088` | Sin evidencia completa | Operaciones que fallen en producción | Ejecutar `diagnostico_catalogos_permisos.sql` §1 y preparar GRANT mínimos (SELECT en catálogos; SELECT/INSERT/UPDATE/DELETE solo donde la aplicación escribe; USAGE en secuencias usadas) |
| 6 | CI `.github/workflows/pdm-postgresql18.yml` con contenedores | Histórico; su retiro fue bloqueado por el entorno | Contradice la prohibición de contenedores si se ejecuta | Desactivarlo o sustituirlo por CI nativa (decisión de la responsable) |
| 7 | Revisión documental | Desactivada | — | Requiere autorización expresa |
| 8 | Evaluación académica (fase 6.4) | No iniciada | — | Esperar instrumentos de la convocatoria |
| 9 | Historial documental al sustituir documentos | `solicitud_documento` + `estado_solicitud_documento` conservan cada carga como fila; no hay tabla de versiones | Suficiente si cada carga es una fila nueva (verificar en 8088) | Confirmar el criterio con Coordinación |
| 10 | Zona de los coordinadores regionales | Se determina por el **rol** (`coordinador_zona_<n>`) y `institucion.inst_zona`, no por texto del navegador | Debe confirmarse con los roles reales | Exportar `rol` y `rol_privilegio` y validar |
| 11 | «X innecesaria» del acuse | La «X» actual del acuse marca los documentos recibidos (funcional). La corrección histórica del acuse de 8086 (`762caac`) no trata de una «X» | No se elimina a ciegas | Indicar la «X» exacta (pantalla o captura) |
