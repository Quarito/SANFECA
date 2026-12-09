# Fase 17.2 · Confirmación de incorporación de las mejoras visuales (8097)

- Rama de partida: `integracion/anfeca-fase17`, commit `fe0d31495c311f6456e8eb5549bcd75499688577`.
- Rama incorporada: `integracion/anfeca-fase17-mejoras-ui-8097`, commit `501fe0d02d876cd76e4a1c278097f311a6da869d`.
- Archivo: `resources/js/components/admin/AdminUsuarios.vue`.
- Huella Git esperada: `91f07eeb569c15e24f5f43b6dac9385ea4131a02`.
- Incorporación: merge `--no-ff` (`34dc958`) en la rama independiente `integracion/anfeca-fase17-2-integral`.

**Verificación (ejecutada):** `git rev-parse HEAD:resources/js/components/admin/AdminUsuarios.vue` → `91f07eeb569c15e24f5f43b6dac9385ea4131a02`; idéntica a `501fe0d:…`; `git diff 501fe0d HEAD -- resources/js/components/admin/AdminUsuarios.vue` sin diferencias.

Se conservan los formularios, el modal de privilegios y diagnóstico, los indicadores de carga, los errores y los botones. El backend (`CuentasAdmin::detalle`) sigue entregando las claves que el componente consume (`privilegios`, `diagnostico.causas`, etc.).

**Observación de producto (no se modificó el archivo para respetar la huella):** el modal conserva el encabezado «Privilegios efectivos». En el modelo institucional los privilegios son solo informativos (la autorización se decide por rol y, en el perfil técnico, por firma), por lo que la lista llega vacía y se muestra «Sin privilegios adicionales». El backend añade `privilegios_nota` explicando la semántica; renombrar el encabezado queda como decisión de producto de la institución.
