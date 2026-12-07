# Resolución de hallazgos AUD-01 a AUD-11 (y ajuste final de alcance 1.0.6)

Todas las pruebas son de laboratorio (datos ficticios; PHP 8.3.6, PostgreSQL 16.15). Resultado: `evidencias/pruebas_aud_01_11.txt` (56/56) y `evidencias/evid_regresion_php.txt`.

| ID | Resolución | Pruebas |
|---|---|---|
| AUD-01 | Incidencias acotadas por persona + folio canónico (alias por corrección sin duplicar) + organismo; la incidencia de otro certificado no bloquea. | AUD01-1..8 (incl. guardado HTTP) |
| AUD-02 | Confirmación por antecedente invalidada de forma persistente al registrar y al resolver; tras resolver se exige un nuevo Sí aunque la huella sea idéntica; registrar/confirmar/resolver/envío comparten el bloqueo por usuario; fallos parciales archivo/PostgreSQL seguros (descartar sin borrar, conciliación). | AUD02-1..7, AUD02-E1..E5 (6 rondas concurrentes) |
| AUD-03 | Conciliación acotada a la titularidad (`certificadosDe`); un certificado huérfano o ajeno no bloquea a terceros; diagnóstico sin datos personales. | AUD03-1..3 |
| AUD-04 | `fuenteAntecedente()`: una sola fuente para consulta, guardado, datos de refrendo, solicitud activa y envío. Bandera apagada = histórico; encendida = operativo con respaldo histórico mientras no exista transferencia. | AUD04-1..2 |
| AUD-05/09 | `DatosRefrendo.vue` del 8097: Refrendo solicitado / otorgado (solo con evaluación real) / Próximo; el número no otorgado es un cálculo con nota; sin prefijo en mensajes de revisión. | SOL-07..09 (navegador) |
| AUD-06 | **Reformulado por el ajuste final**: la transferencia ya NO ocurre en la consulta; es automática, individual y transparente tras autorizar el trámite de refrendo (flujo HTTP real), con transacción propia, compuerta estructural, idempotencia, concurrencia y pendientes reintentables. | AUD06-1..16, TT-1..4 |
| AUD-07 | Reglas de `coordinacion-validaciones.js` y `coordinacion-nombre-propio.js` (recuperados exactos en `recuperados-8097/`) portadas a `validacionesCaptura.js` + `useCampoValidado`; sin truncado silencioso. | NAV-13, 34, 40..42 |
| AUD-08 | Edición directa en los campos (solicitud, formación, solicitante), corrección de estudio (nivel, área ANTES del título, cédula, dos PDF), certificados, recepción física: todo declarativo en Vue (sin mover nodos). | NAV-01..47 |
| AUD-10 | Almacén privado auxiliar documentado (`DECISIONES_PROVISIONALES`); permisos 0750/0640, atómico, lectura tolerante a datos corruptos, no público, sin archivos en Git/TAR. | AUD10-1..6 |
| AUD-11 | Organismo canónico del servidor (validación de catálogo/titularidad), folio no verificado con respuesta genérica, incidencias no verificadas que no bloquean; acción disponible en la UI. | AUD11-1..8, SOL-01..06 |
| Verificador | `nulabilidad_autorizada` vacía: una diferencia de modelo no es autorización. | revisión |
| conciliarPendientes | Sin borrado (marca «descartada»), simulación por omisión, comando `anfeca:conciliar-pendientes`. | AUD06-15, C5-87..88 |

## Ajuste final de alcance (1.0.6)
- Tres banderas independientes: `transferencia_automatica_antecedentes` (activa), `consulta_operativa_refrendo` (apagada), `confirmacion_antecedentes` (apagada).
- Acuses: el solicitante recibe siempre su acuse **original** (archivo previo 1.0.5 o versión 1); el acuse actualizado y su historial son exclusivos del superusuario (ACU-11..15).
- Cédula profesional: se incorpora sin exigirse a formaciones ya autorizadas (suite de cédula, 63/63 y 67/67).
