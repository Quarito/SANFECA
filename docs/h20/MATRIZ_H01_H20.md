# Matriz integral H-01 a H-20 (Fase 15)

Leyenda — **Impl.:** implementado en la rama. **Lab:** validación de laboratorio (PHP 8.3.6, PostgreSQL 16.15, datos sintéticos). **Inst.:** validación institucional (servidor 8097/producción): **ninguna realizada**.

| H | Tema | Impl. | Lab | Inst. | Riesgo / pendiente |
|---|---|---|---|---|---|
| H-01 | Menú sin opciones pendientes | Sí | F14-01..03, navegador | Pendiente | — |
| H-02 | Menú ampliado | Sí (280 px) | F14-04, N02, capturas antes/después | Pendiente | Visual sujeta a revisión |
| H-03 | Visor en borrador sin descarga | Sí | F14-05..14 | Pendiente | — |
| H-04 | Edición administrativa en borrador | Sí (servicio y fichas) | F14-15..19 | Pendiente | Recorrido campo por campo en borrador no automatizado |
| H-05 | Acuse: sin generación anticipada | Sí | F14-20, R04, aceptación | Pendiente | — |
| H-06 | Encabezados/pies homologados | Sí (CSS de Coordinación; marcado ya compartido con Solicitantes; 60→12 diferencias medidas) | Medición de estilos computados y capturas antes/después (`docs/h06/`), navegador coordinación 48/48 y solicitantes 15/15 | Pendiente | Resta la **variante del texto legal del pie** (el proceso de Solicitantes usa una frase más corta que el componente compartido): decisión institucional. No se tocó Solicitantes. OBS-01..04 no se reconstruyeron |
| H-07 | Consecutivo en Evaluaciones | Sí | EV-23..27 | Pendiente | — |
| H-08 | Evaluación numérica | Sí | EV-01..17, N09..N17 | Pendiente | — |
| H-09 | Mínimo 2 000 | Sí | EV-01,16 | Pendiente | Máximo 5 000 por verificar con convocatoria |
| H-10 | Todas las modalidades | Parcial: primera vez y refrendo normal con puntuación; arts. 13/14 con NULL | A17-A22 | Pendiente | Otras modalidades sin puntuación: sin regla institucional |
| H-11 | Filtro de Evaluaciones | Sí | EV-09,10 | Pendiente | — |
| H-12 | Estado «Completada» en bandejas | Sí | F14-22..26 | Pendiente | — |
| H-13 | Integridad documental y recepción física | Sí: CO exige integridad electrónica y física | A13-A16 | Pendiente | Un CO histórico no se reevalúa |
| H-14 | Elegibilidad de Evaluaciones | Sí | EV-05..07, A15 | Pendiente | — |
| H-15 | Persistencia de evaluaciones | Sí en `evaluacion` | EV-13..15,30 | Pendiente | Dictamen y folio de evaluación: impedimento institucional (tipo_dictamen vacío, formato sin definir) |
| H-16 | Auditoría de reglas de negocio | Matriz de trazabilidad por operación (`MATRIZ_TRAZABILIDAD_H16.md`: 29 operaciones) | Pruebas citadas por operación (todas de laboratorio) | **No** | Fundamento normativo no disponible en el repositorio ([C]); no se inventaron criterios |
| H-17 | Depuración controlada | Diagnóstico (`DIAGNOSTICO_H17.md`); sin eliminaciones | Escaneos estáticos | — | Hallazgo propio: el candidato 1.0.7 de Fase 14 incluyó 192 scripts heredados (36 destructivos); excluir en el próximo paquete |
| H-18 | Pruebas obligatorias | Parcial | Ver `docs/h20/evidencias/` | **No** | PHP 8.3.37/8.5.12 y PG 18.6 sin probar |
| H-19 | Paquete de entrega | **No generado** (instrucción) | Verificación de exclusiones en el candidato 1.0.7 de Fase 14: **incumplía** la exclusión de scripts destructivos (ver H-17) | — | Corregir exclusiones antes de cualquier TAR; el TAR institucional 1.0.7 no lleva `scripts/` |
| H-20 | Estados 7/8/9 + etapas JSON | Sí (bandera apagada por omisión) | Matriz de fallos 26, aceptación 37, operación 22, navegador con bandera 6 | **No** | `despliega-app` sin comprobar; DT-001 |
| DT-002 | Persistencia auxiliar heredada | Inventario (`docs/deuda_tecnica/DT-002-PERSISTENCIA-AUXILIAR.md`, 10 mecanismos); sin cambios | — | **No** | Acuses y `correccion_pendiente.json` usan ruta fija fuera de `ANFECA_ALMACEN_PRIVADO`; solo las etapas tienen diagnóstico |
| Auditoría de catálogos | | Sí (`anfeca:auditar-catalogos`) | Salida de laboratorio | **No** | Contenido original autorizado solo parcialmente confirmado |

## Actualización Fase 15.1 (candidato QA 1.0.8-rc1)
| Ítem | Impl. | Lab | Inst. | Notas |
|---|---|---|---|---|
| H-19 Paquete | **Candidato QA generado** (`certificacion_anfeca-1.0.8-rc1-qa.tar.gz`, lista permitida, 0 violaciones, reproducible); **no** es el TAR de producción | Verificador con control negativo; smoke de arranque (82 rutas) | Pend. | Corrige el hallazgo H-17: sin scripts heredados, SQL, `.env`, JSON operativos, acuses ni logs |
| H-18 Pruebas | — | Regresión PHP completa con bandera apagada y activa sobre el código final: 0 fallas | **No** | PHP 8.3.37/8.5.12, PG 18.6 y Node 24 bloqueados por falta de recursos |
| H-20 | Sin cambios funcionales | Operación simulada 22/22 (con acuses de ruta fija en inventario/respaldo) | **No** | Bloqueante: `despliega-app` sin comprobar; `ANFECA_ETAPAS_JSON=false` por omisión |
| PDF nativo | Regla permanente (ADR-002); archivos PDF intactos | SHA-256 = TAR 1.0.7 | Pend. | Dompdf no se retira |
| OBS-01..04 | No reconstruidos | No evaluable | **Pend. evidencia auténtica 8097** | `HUELLAS_CANDIDATO_PARA_COTEJO.txt` |
