# Fase 15 · Preparación de cierre técnico — informe de cambios

Rama `integracion/anfeca-h20-1.0.8`, continuada desde `86fa28b`. **No se autoriza el cierre institucional de H-20 ni su despliegue.** No se modificó el modelo PostgreSQL, no se insertaron registros de catálogo, no se introdujeron JSON nuevos, `ANFECA_ETAPAS_JSON=false` por omisión, PDM apagado, sin Password Broker ni ANUIES, `despliega-app` intacto, sin TAR definitivo ni despliegues. Solicitantes no se modificó.

## Cambios
| Actividad | Commit(s) | Tipo | Evidencia |
|---|---|---|---|
| H-06 homologación de encabezado y barra de usuario | «H-06 · Homologación…» | **Implementación** (solo `public/css/coordinacion.css` v16 y su versión en el layout de Coordinación) | `docs/h06/antes|despues` (medición de estilos computados y capturas): 60 → 12 diferencias; navegador coordinación 48/48, solicitantes 15/15; F14 31/31; dashboard C5 13/13 |
| H-16 matriz de trazabilidad | «H-16 · matriz…» | Documentación | `MATRIZ_TRAZABILIDAD_H16.md` (29 operaciones) |
| DT-002 persistencia auxiliar | «DT-002 · inventario…» | Documentación | `docs/deuda_tecnica/DT-002-PERSISTENCIA-AUXILIAR.md` (10 mecanismos) |
| H-17 diagnóstico | «H-17 · diagnóstico…» | Documentación | `DIAGNOSTICO_H17.md` |
| Matriz H-01..H-20 | «Matriz H-01..H-20 actualizada» | Documentación | `MATRIZ_H01_H20.md` |

## H-06 — detalle y límites
- Coordinación ya compartía el **marcado** institucional (`encabezado-institucional`, `pie-institucional`, clases de la barra de usuario). Las diferencias eran de **estilo**: encabezado 52 px vs 46 px, título 17 px vs 16 px, logo 46 px vs 42 px y color del texto del encabezado/barra (`.coord-body` lo sobrescribía). Se alinearon en un bloque pequeño de `coordinacion.css` (sin duplicar hojas ni tocar las compartidas con Solicitantes).
- **No resuelto:** el pie de las pantallas del proceso de Solicitantes usa una frase legal más corta que el componente compartido (que usan login y panel y, por tanto, Coordinación). Decisión institucional; no se alteró ningún texto.
- No se reconstruyeron ni sustituyeron OBS-01 a OBS-04 (sin evidencia auténtica del 8097).
- Validación: **laboratorio** (Chromium, 1366×900). **Institucional:** pendiente.

## Hallazgo propio a corregir antes de cualquier paquete
El candidato 1.0.7 de Fase 14 incluyó 192 archivos de `scripts/anfeca*` (36 con sentencias destructivas); el TAR institucional 1.0.7 no lleva `scripts/`. Debe excluirse en el siguiente paquete (H-17/H-19).

## Distinción implementación / laboratorio / institucional
- **Implementación:** H-06 (CSS). El resto de esta entrega es documentación y diagnóstico.
- **Laboratorio:** mediciones y pruebas citadas.
- **Institucional:** ninguna realizada.

## Bloqueadores institucionales restantes
1. Comprobar que `/usr/local/bin/despliega-app certificacion` conserva el almacenamiento privado (actualización y rollback) — condición para activar `ANFECA_ETAPAS_JSON`.
2. Validar en PHP 8.3.37 y 8.5.12 y en PostgreSQL 18.6 (comandos en `INFORME_H20.md`).
3. Cotejar con el 8097: Vue final OBS-01/OBS-04, manifiesto final y `app.js` final.
4. Decidir el texto legal del pie y confirmar el diseño de H-06 en el ambiente institucional.
5. Fundamento normativo (reglamento, convocatoria, instrumentos) para las reglas marcadas [C] en H-16; contenido original autorizado de los catálogos.
6. Estructura/modelo para los requerimientos nuevos (Evaluadores, instrumento Excel, seis dictámenes, actas, emisión, trazabilidad de resoluciones): **no se anticipó ninguna solución**; sujetos a revisión del modelo con la autoridad institucional.
7. Autorizar (o no) las acciones de DT-002 y H-17 (retiro de código obsoleto, Dompdf, unificación de rutas de almacenamiento, consolidación de CSS) con pruebas de regresión de Solicitantes.
