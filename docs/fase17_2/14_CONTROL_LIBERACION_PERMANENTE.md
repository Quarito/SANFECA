# Fase 17.2 · H · Control de liberación permanente

**Regla principal:** el desarrollo se adapta al modelo de datos y a los catálogos institucionales, nunca al contrario.

## Qué verifica `php artisan anfeca:verificar-liberacion [--antes=<exportación>] [--json]` (solo lectura)
| Id | Control |
|---|---|
| L1 | Estructura PostgreSQL frente al modelo vigente de 38 tablas (tablas, atributos, tipos, nulabilidad, llaves, índices, secuencias, objetos extra). |
| L2 | **Contenido completo** de los 15 catálogos protegidos frente a la referencia institucional (`database/referencia_institucional/catalogos_referencia.json`, con procedencia) y, con `--antes`, frente al estado anterior (altas, bajas y cambios: ninguno permitido). Roles, privilegios y asignaciones no institucionales y organismos duplicados caen aquí. |
| L3 | Sin `--antes` el cambio no es comprobable → NO VERIFICABLE. |
| L4 | Integridad referencial (ninguna FK con huérfanos). |
| L5 | La aplicación no escribe en catálogos protegidos: análisis estático de `app/`, `database/seeders` y `database/migrations` (Query Builder, SQL crudo, Eloquent, tablas dinámicas). |
| L6 | Tablas dinámicas con escritura: revisión manual documentada (solo `certificado`/`refrendo_certificado` y `persona_estudio_profesional`, operativas). |
| L7 | Permisos efectivos del rol de BD sobre catálogos (informativo: se recomienda solo SELECT). |

**Códigos de salida:** 0 verificado · 1 hallazgos · 2 sin conexión · 3 referencia ilegible · 4 NO VERIFICABLE (referencia institucional pendiente). Nunca regenera la referencia ni corrige datos: **reporta**. Las huellas son deterministas.

## Clases de la auditoría de contenido (cierre diferencial)
`AUTORIZADO` · `PENDIENTE_DE_DEFINICION` (informativa: observado, ni autorizado ni retirado; p. ej. privilegio `admin_usuarios`, asignaciones del solicitante) · `INCORPORADO_POR_DESARROLLO` · `DUPLICADO` · `HISTORICO` (informativa) · `NO_CLASIFICABLE` · `FALTANTE` (asignación/valor autorizado ausente: la aplicación no lo crea, deniega por defecto). Las asignaciones de `rol_privilegio` se comparan por **nombre** de rol y privilegio.

## Estado `REFERENCIA_HISTORICA` (hallazgo 01 del cierre diferencial)
La auditoría independiente en 8097 confirmó coincidencia completa con el respaldo del 29/11/2026 en 10 catálogos (37 registros: documento 7, estado_documento 3, nivel_profesional 4, area_certificacion 5, articulo_subindice 5, tipo_convocatoria 4, tipo_comunicacion 3, tipo_dictamen 0, tipo_personal_academico 3, convocatoria 3). La institución entregará `CATALOGOS_CONSOLIDADOS_06c8b43.json` (integridad SHA-256 verificada); **no se reconstruyó ni se inventaron sus valores**.
`anfeca:auditar-catalogos` reconoce el estado `REFERENCIA_HISTORICA` en `catalogos.<tabla>` (`campos`: todos los atributos; `filas`: lista de listas alineadas con `campos` o de objetos; `filas: []` = catálogo legítimamente vacío):
- compara **todos** los atributos declarados (booleanos, números, dinero y fechas normalizados); atributo inexistente → `ATRIBUTO_INEXISTENTE`;
- coincidencia → `COINCIDENCIA_HISTORICA` (informativa); resultado de la tabla `REFERENCIA_HISTORICA_COINCIDE`, `aprobacion_institucional = false`; **no es aprobación institucional definitiva**: sin otros hallazgos el resumen es `PENDIENTE_DE_APROBACION` y el código de salida **4**, nunca 0;
- diferencias (`DIFERENCIA_DE_CONTENIDO`), `FALTANTE` y filas fuera de la referencia (`NO_CLASIFICABLE`/`INCORPORADO_POR_DESARROLLO`) siguen siendo hallazgos (código 1); los pendientes de conciliación y de definición permanecen visibles;
- `convocatoria` pasa al universo de auditoría (15 catálogos + ROL_PRIVILEGIO); `tipo_dictamen` se audita con `tidi_id_tipo_dictamen`, `tidi_descripcion` y `tidi_tipo_dictamen_estado`.
Integración del archivo consolidado (por la institución): sustituir/fusionar los 10 bloques en `database/referencia_institucional/catalogos_referencia.json` con la estructura anterior, o pasarlo con `--referencia=<ruta>`; si su estructura difiere, se adapta el cargador sin tocar la base. Solo lectura sobre PostgreSQL.

## Comandos relacionados (todos de solo lectura)
- `anfeca:auditar-catalogos [--exportar=… | --comparar=…]` — cobertura total de los catálogos; marca NO VERIFICABLE si falta referencia.
- `anfeca:catalogos` — antes cargaba valores; ahora **solo verifica** (AUD005-04).
- `anfeca:verificar-esquema`, `anfeca:auditar-modelo`.

## Pruebas preventivas (`scripts/anfeca_verificacion/laboratorio/pruebas_f172_proteccion_catalogos.sh`)
Solo laboratorio; cada caso en una base desechable. Con un rol PostgreSQL equivalente al de la aplicación (SELECT sobre catálogos; escritura solo en tablas operativas) todo intento de escribir en los 15 catálogos devuelve `42501`, y la autenticación funciona igual. El control **falla (código 1)** ante: nuevo rol, nuevo privilegio, nueva asignación, organismo duplicado, modificación de catálogo, estado no autorizado, atributo inexistente en el modelo, tabla inexistente, índice retirado, migración operativa que escribe en un catálogo y código que escribe en un catálogo. Sin cambios no hay falsos positivos (código 4 por referencia pendiente, sin FALLA) y la referencia no se regenera.

## Información histórica (no se afirma verificación del archivo completo)
Respaldo del 29/11 `certificacion_anfeca_catalogos.sql`, SHA-256 `bbe0c378145e2843140a71de9dc4afc3a272127f154564f1d08141abbc100505`. Conteos informados: rol 3, privilegio 0, rol_privilegio 0, organismo 3, documento 7, estado_documento 3, nivel_profesional 4, area_certificacion 5, articulo_subindice 5, tipo_convocatoria 4, tipo_comunicacion 3, tipo_dictamen 0, tipo_personal_academico 3, c_estado_solicitud 9. Frente a 8097 (informado): rol 4, privilegio 5, rol_privilegio 7 (por comprobar), organismo 6, etc. La diferencia se documenta en `04_PROPUESTA_CONCILIACION_8097.md`.
