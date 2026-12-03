# Limitaciones y pendientes reales (R05 · rc3)
1. **OBS-004/005** no implementadas: impedimento del modelo y decisión institucional (`ANALISIS_VIABILIDAD_004_005.md`).
2. **OBS-003**: nivel y área son propiedades del estudio del catálogo; se recuperan al elegir otro estudio, no son campos editables.
3. **OBS-015**: homologada con diccionario de coordinación; sin prueba individual en datos personales, datos de solicitud y sustitución documental.
4. **OBS-009**: la conversión del 409 a mensaje en pantalla cambia el código HTTP de los *formularios del navegador* (302 hacia el expediente); JSON y AJAX conservan 409.
5. Las pruebas **no** sustituyen la validación en 8097; faltan PHP 8.3.37/8.5.12, PostgreSQL 18.6, PHPUnit, control de sesión, concurrencia de acuses y regresión visual de pantallas no tocadas.
6. Las verificaciones visuales se hicieron en 1366 px y 390 px, no en todas las resoluciones.
7. El número de versión **1.0.6-rc2** es el solicitado; la numeración de folios no se asumió.
8. Depuración de `scripts/`, `entregas/`, archivado de ramas y búsqueda de secretos en todo el historial: propuestas, no ejecutadas.
9. No se instaló ni ejecutó nada en 8097 ni en producción.
10. **Acuses**: concurrencia, recuperación tras fallo y efecto de la sustitución documental y de datos personales sobre el versionado no se probaron.
11. **Deuda técnica**: `EdicionFormacionController` (1 208 líneas), `editor-compacto` y `edicion-personal` (manipulan el DOM), `coordinadores.blade.php` (script/estilos incrustados) y la depuración de `scripts/` quedan para una intervención posterior.
12. `AdscripcionInstitucional.vue` es una variante del componente del solicitante (no se tocó `InstitucionProcedencia.vue`): duplicación aceptada por PROD-SOL-001.
