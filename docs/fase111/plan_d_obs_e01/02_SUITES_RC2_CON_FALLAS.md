# Resultado expreso de las tres suites que fallaban en el RC2

Las tres fallas eran **defectos de las propias pruebas** (fixtures o expectativas desactualizados respecto a cambios previos de 1.1.0/1.1.1); no hubo cambios de código de aplicación para resolverlas. Corrección en el commit `e19f987`.

| Suite | Resultado RC2 | Causa raíz | Corrección | Resultado actual |
|---|---|---|---|---|
| `pruebas_r04_coordinacion.php` | **FAIL** (terminaba sin resumen) | Leía `resources/views/coordinacion/partials/editor-compacto.blade.php`, eliminado del repositorio con la migración a Vue; en laboratorios anteriores pasaba por una copia obsoleta del archivo | La verificación 003a comprueba ahora el componente vigente `ExpedienteFichaSolicitud.vue` (tipo de trámite editable en sitio, sin candado «solo consulta») | **PASS 70/70** |
| `pruebas_f172_seguridad_final.php` | **FAIL** (excepción) | `AutorizacionTecnica::vincular()` exige el testigo `xid` (4 argumentos desde 1.1.0) y la prueba pasaba 3; además, tras corregirlo, F172S-23 buscaba la cuenta por correo completo cuando desde 1.1.1 se guarda el alias | Se pasa un testigo ficticio y la verificación acepta alias o correo | **PASS 24/24** |
| `pruebas_f18_reportes.php` (R23, R25, R35) | **FAIL** | El fixture de evidencia Excel no incluía `version` ni `puntuacion` (obligatorios desde 1.1.0) y no fijaba la frontera histórica (`evaluaciones/corte.json`) antes de las evaluaciones «anteriores» | Se completan los campos del fixture y se fija la frontera tras insertar las evaluaciones del banco | **PASS 40/40** |
