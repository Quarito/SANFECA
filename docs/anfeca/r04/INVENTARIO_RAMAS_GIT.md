# Inventario de ramas Git y propuesta de archivado (R04)

Repositorio `Quarito/SANFECA` · rama de integración **`integracion/anfeca-106-r04`** (parte de `mejora/solicitante-cedula-profesional`, que contiene `77bd071`, la base del 1.0.4 de 8097). **No se eliminó, movió ni reescribió ninguna rama, etiqueta ni commit; no se tocó `main`; sin force push.**

Criterio: una rama es **integrada** cuando su commit más reciente es ancestro de la rama R04 (todo su contenido ya forma parte del historial); **con cambios exclusivos** cuando no lo es (se muestra el número de commits que R04 no contiene). El resultado es evidencia mecánica (`git merge-base --is-ancestor`), no un juicio funcional.

Total de ramas remotas: 64 · integradas: 38 · con commits exclusivos: 26.

## Ramas con commits exclusivos (NO archivar sin revisión)

| Rama | Último commit | Fecha | Commits que R04 no contiene |
|---|---|---|---|
| `ANFECA_BD_final` | `0126d22` | 2026-11-19 | 2 |
| `auditoria/anfeca-modelo-datos` | `44a1efb` | 2026-11-29 | 2 |
| `auditoria/anfeca-seguridad` | `682ebf5` | 2026-11-29 | 2 |
| `claude/festive-mccarthy-8f9oa3` | `521eb6f` | 2026-11-30 | 6 |
| `claude/magical-ritchie-171a6f` | `be4fd60` | 2026-11-30 | 2 |
| `correccion/cifca-php83-101` | `4d2fca4` | 2026-11-30 | 7 |
| `correccion/equivalencia-f45` | `b4355d4` | 2026-11-27 | 2 |
| `desarrollo/anfeca-pruebas` | `0b9c298` | 2026-11-20 | 1 |
| `desarrollo/coord-013-018-v1.0.5` | `cebe71e` | 2026-12-01 | 3 |
| `desarrollo/coord-consolidado-v1.0.5` | `3a8b8f4` | 2026-12-01 | 8 |
| `desarrollo/coord-expediente-visor-v1.0.5` | `131c63b` | 2026-12-01 | 4 |
| `docs/manual-usuario-8090` | `3e92c48` | 2026-11-28 | 1 |
| `documentacion/anfeca-manual-solicitante` | `9b73e59` | 2026-11-29 | 2 |
| `feature/acuse_solicitud` | `6a04dc7` | 2026-11-13 | 5 |
| `feature/refrendos` | `ba03faa` | 2026-11-05 | 3 |
| `fix/8088-formacion-catalogos` | `3f2326e` | 2026-11-27 | 1 |
| `fix/8090-catalogos-certificacion` | `5420ad3` | 2026-11-29 | 2 |
| `fix/migraciones-postgresql` | `8de6af5` | 2026-11-03 | 2 |
| `fix/validacion_formato_nombres` | `de6efff` | 2026-11-12 | 2 |
| `infra/anfeca-8088-nativo` | `be18c1e` | 2026-11-27 | 3 |
| `integracion/alta-domicilio-pdm` | `11ca9e1` | 2026-11-27 | 3 |
| `integracion/anfeca-obs-025-031` | `552b5f9` | 2026-11-29 | 1 |
| `integracion/proteccion-alta-pdm` | `8cc0798` | 2026-11-27 | 1 |
| `main` | `8549d09` | 2026-11-03 | 1 |
| `mejora/8088-institucion-afiliacion` | `ef01edd` | 2026-11-27 | 1 |
| `revision/cal-01-formacion` | `c2302e5` | 2026-11-26 | 4 |

Notas: `claude/festive-mccarthy-8f9oa3` y `correccion/cifca-php83-101` contienen la entrega de producción 1.0.0 y el empaquetado 1.0.1 (commits `521eb6f`, `4d2fca4`) que no están en la línea de R04; las ramas `desarrollo/coord-*` son entregas preliminares de la coordinación 1.0.5 (el consolidado R02 `3a8b8f4` no forma parte de la base R04); `main` (último commit del 2026-11-03) pertenece a una línea anterior distinta.

## Ramas integradas (candidatas a archivado posterior, previa autorización expresa)

| Rama | Último commit | Fecha |
|---|---|---|
| `desarrollo/anfeca-8088` | `f84a0fb` | 2026-11-28 |
| `desarrollo/catalogo-sepomex` | `5e7c7d3` | 2026-11-28 |
| `desarrollo/modulo-coordinacion` | `ddd4c8d` | 2026-11-26 |
| `ensayo/principal` | `ff8f826` | 2026-11-20 |
| `feature/control-sesion-8088` | `e23f18a` | 2026-11-27 |
| `fix/pdm-ensayo-seguridad-restauracion` | `792f4c7` | 2026-11-27 |
| `fix/pdm-f2-historicos-revision` | `ae6d710` | 2026-11-19 |
| `fix/pdm-fidelidad-powerdesigner` | `4b48832` | 2026-11-26 |
| `fix/seguridad-anfeca` | `2f4c2e9` | 2026-11-19 |
| `integracion/anfeca-36-tablas-definitivo` | `6c73286` | 2026-11-27 |
| `integracion/anfeca-8088-arquitectura-directa` | `35c2a70` | 2026-11-28 |
| `integracion/anfeca-8090-cierre` | `d45c046` | 2026-11-28 |
| `integracion/anfeca-8090-obs-017-023` | `3480c68` | 2026-11-29 |
| `integracion/anfeca-8090-solicitante-obs` | `397772e` | 2026-11-28 |
| `integracion/anfeca-bd-final` | `3a53030` | 2026-11-19 |
| `integracion/anfeca-definitivo-8090` | `a05c205` | 2026-11-28 |
| `integracion/anfeca-estabilizacion-final` | `9fd0b36` | 2026-11-29 |
| `integracion/anfeca-obs-025-028` | `87e20c8` | 2026-11-29 |
| `integracion/anfeca-obs-029-032` | `cc0d933` | 2026-11-29 |
| `integracion/consulta-expediente-pdm` | `1702b4d` | 2026-11-27 |
| `integracion/fase9-8088` | `401e5a6` | 2026-11-28 |
| `integracion/flujo-http-pdm-oficial` | `0edc0df` | 2026-11-27 |
| `integracion/mapeo-pdm-oficial` | `af4757c` | 2026-11-27 |
| `integracion/pdm-despliegue` | `090ec59` | 2026-11-20 |
| `integracion/pdm-f1` | `688c81d` | 2026-11-20 |
| `integracion/pdm-f2` | `2962738` | 2026-11-20 |
| `integracion/pdm-f3` | `7e80c20` | 2026-11-20 |
| `integracion/pdm-f4-f5` | `b118166` | 2026-11-20 |
| `integracion/pdm-funcional` | `1c0b846` | 2026-11-19 |
| `integracion/work-anfeca-8090` | `5a283a9` | 2026-11-28 |
| `mejora/solicitante-cedula-profesional` | `abf332c` | 2026-12-03 |
| `validacion/8086-candidato-36-tablas` | `ba64530` | 2026-11-27 |
| `validacion/auditoria-36-tablas` | `85bf92e` | 2026-11-27 |
| `validacion/certificacion-anfeca` | `53b21d3` | 2026-11-27 |
| `validacion/pdm-postgresql18` | `74fb30b` | 2026-11-27 |
| `validacion/php-8.5.12` | `c057724` | 2026-11-27 |
| `validacion/preflight-institucional-8086-8008` | `fe53042` | 2026-11-27 |
| `validacion/respaldo-institucional-8086` | `d542489` | 2026-11-27 |

## Propuesta (sin ejecutar)
1. Crear etiquetas anotadas `archivo/<rama>` sobre el commit de cada rama integrada y solo después, con autorización expresa, retirar la rama remota. 2. Mantener hasta la revisión funcional las ramas con commits exclusivos. 3. Decidir el destino de `main`: hoy no representa ninguna línea vigente. 4. Tabla completa en `ramas.csv`.
