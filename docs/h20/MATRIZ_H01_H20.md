# Matriz integral H-01 a H-20 (Fase 15)

Leyenda — **Impl.:** implementado en la rama. **Lab:** validación de laboratorio (PHP 8.3.6, PostgreSQL 16.15, datos sintéticos). **Inst.:** validación institucional (servidor 8097/producción): **ninguna realizada**.

| H | Tema | Impl. | Lab | Inst. | Riesgo / pendiente |
|---|---|---|---|---|---|
| H-01 | Menú sin opciones pendientes | Sí | F14-01..03, navegador | Pendiente | — |
| H-02 | Menú ampliado | Sí (280 px) | F14-04, N02, capturas antes/después | Pendiente | Visual sujeta a revisión |
| H-03 | Visor en borrador sin descarga | Sí | F14-05..14 | Pendiente | — |
| H-04 | Edición administrativa en borrador | Sí (servicio y fichas) | F14-15..19 | Pendiente | Recorrido campo por campo en borrador no automatizado |
| H-05 | Acuse: sin generación anticipada | Sí | F14-20, R04, aceptación | Pendiente | — |
| H-06 | Encabezados/pies homologados | **No** | — | — | Pendiente de diseño |
| H-07 | Consecutivo en Evaluaciones | Sí | EV-23..27 | Pendiente | — |
| H-08 | Evaluación numérica | Sí | EV-01..17, N09..N17 | Pendiente | — |
| H-09 | Mínimo 2 000 | Sí | EV-01,16 | Pendiente | Máximo 5 000 por verificar con convocatoria |
| H-10 | Todas las modalidades | Parcial: primera vez y refrendo normal con puntuación; arts. 13/14 con NULL | A17-A22 | Pendiente | Otras modalidades sin puntuación: sin regla institucional |
| H-11 | Filtro de Evaluaciones | Sí | EV-09,10 | Pendiente | — |
| H-12 | Estado «Completada» en bandejas | Sí | F14-22..26 | Pendiente | — |
| H-13 | Integridad documental y recepción física | Sí: CO exige integridad electrónica y física | A13-A16 | Pendiente | Un CO histórico no se reevalúa |
| H-14 | Elegibilidad de Evaluaciones | Sí | EV-05..07, A15 | Pendiente | — |
| H-15 | Persistencia de evaluaciones | Sí en `evaluacion` | EV-13..15,30 | Pendiente | Dictamen y folio de evaluación: impedimento institucional (tipo_dictamen vacío, formato sin definir) |
| H-16 | Auditoría de reglas de negocio | Parcial (`docs/fase14`, `docs/h20`) | — | — | Matriz funcional completa por operación pendiente |
| H-17 | Depuración controlada | Parcial | Escaneo estático | — | Sin eliminaciones masivas (por regla) |
| H-18 | Pruebas obligatorias | Parcial | Ver `docs/h20/evidencias/` | **No** | PHP 8.3.37/8.5.12 y PG 18.6 sin probar |
| H-19 | Paquete de entrega | **No generado** (instrucción) | Verificación de exclusiones en 1.0.7 | — | Pendiente tras aceptación |
| H-20 | Estados 7/8/9 + etapas JSON | Sí (bandera apagada por omisión) | Matriz de fallos 26, aceptación 37, operación 22, navegador con bandera 6 | **No** | `despliega-app` sin comprobar; DT-001 |
| Auditoría de catálogos | | Sí (`anfeca:auditar-catalogos`) | Salida de laboratorio | **No** | Contenido original autorizado solo parcialmente confirmado |
