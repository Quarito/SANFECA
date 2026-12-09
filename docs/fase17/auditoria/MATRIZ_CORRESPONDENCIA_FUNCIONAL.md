# F17-04 · Matriz de correspondencia funcional (función → tablas/atributos → operación)

| Función | Tablas y atributos principales | Lee | Escribe | Observación semántica |
|---|---|---|---|---|
| Registro de solicitante | `persona` (nombre, CURP, RFC, género, activo), `usuario`, `domicilio`, `comunicacion` | sí | sí | `usua_estatus=ACTIVO` al alta |
| Autorización de datos | `usuario.usua_estatus` (histórico) / JSON `autorizacion_datos/p{persona}` | sí | sí (según bandera) | Fase 17 |
| Acceso (login) | `usuario`, `persona.pers_activo`, `rol`, `rol_privilegio`, `privilegio` | sí | solo normalización de hash | F17-01 |
| Selección de certificación | `solicitud` (área, tipo personal, convocatoria), `persona.pers_id_organismo_accede_certificacion` (A-10) | sí | sí | A-10 sin autorización |
| Formación académica y cédulas | `estudio_profesional`, `persona_estudio_profesional`, `nivel_profesional`, `area_certificacion` | sí | sí | H-F17-05 |
| Refrendos / arts. 13 y 14 | `solicitud` (soli_art13, soli_art14, soli_id_articulo, soli_numero_certificado), `articulo_subindice`, `refrendo_certificado`, `certificado`, `historico_certificado` | sí | sí (solicitud) | `certificado` solo antecedentes (H-F17-02) |
| Documentos probatorios | `solicitud_documento` (sodo_url, A-08), `documento`, `pago`, `estado_documento` | sí | sí | H-F17-06 |
| Compromiso / envío | `solicitud`, `estado_solicitud` (BO/EN/CO) | sí | sí | IDs 7/8/9 |
| Etapas RF/FA/DP/CA | `estado_solicitud` (IDs 1–6, histórico) / JSON `etapas/s{N}` | sí | sí (según bandera) | H-20 |
| Acuses PDF | archivos privados de acuses (`PublicacionAcuse`) | — | archivos | No usa tablas |
| Recepción documental y física | `estado_solicitud_documento`, `solicitud_documento` | sí | sí | — |
| Evaluaciones | `evaluacion` (puntuación NULL en arts. 13/14) | sí | sí | folio A-07 no se escribe |
| Seguimiento de registros | `usuario`, `persona`, `solicitud`, `estado_solicitud`, etapas JSON | sí | no | solo lectura |
| Coordinadores (alta/administración) | `persona`, `usuario`, `comunicacion`, `rol` | sí | sí | H-F17-01, H-F17-10 |
| Dictámenes (demostración) | ninguna | no | no | `dictamen`/`tipo_dictamen`/`acta` sin uso |
| Certificados y refrendos (corrección) | `certificado`, `refrendo_certificado`, `historico_certificado` | sí | sí (corrección) | Solo superusuario |
| Zonas | `institucion.inst_zona`, `persona.pers_id_institucion` | sí | `persona` (adscripción) | H-F17-07 |
