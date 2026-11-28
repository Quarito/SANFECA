# `estudio_profesional`: fuente única de programas académicos

## Implementación (directa, sin JSON ni catálogos externos)

- `App\Services\Catalogos\ProgramasAnuiesPostgres::titulos()` consulta
  `estudio_profesional ⋈ nivel_profesional ⟕ area_certificacion (espr_id_area_certificacion)` con
  `espr_estado = config('anfeca_catalogos.estado_activo')` (por omisión `ACT`, valor a confirmar en 8088).
- `CatalogoLicenciaturas` (Licenciatura) y `CatalogoPosgrados` (Especialidad, Maestría, Doctorado) conservan su interfaz
  pública y ya no leen archivos: su `datos()` viene de esa consulta. Clave del programa: `EP-<espr_id_estudio_profesional>`.
- **Área**: la categoría del formulario se obtiene de la descripción real del área (`Catalogo::areaInterna` +
  `anfeca_catalogos.categoria_por_area`). La búsqueda por área incluye los programas **sin área** (no se les infiere
  una). Al seleccionarse un programa sin área, la categoría del formulario es la única que admite el área de
  certificación de la solicitud; si admite varias, se pide capturarlo manualmente.
- **Persistencia**: el programa elegido se vincula por su **ID real** (`persona_estudio_profesional.pees_id_estuido_profesional`);
  el servidor valida que exista, esté activo, sea del nivel y del área compatibles y que el nombre coincida. Nunca se
  crea ni se modifica un programa del catálogo al seleccionarlo. La captura manual («No encuentro mi título») conserva
  el mecanismo existente (fila propia con estado de tres letras).
- **Elegibilidad**: el área del programa es un criterio de búsqueda; las reglas (posgrado obligatorio en «Otras
  Disciplinas…», equivalencias) usan el área **de la solicitud**.

## Pruebas (laboratorio, datos sintéticos)

`estudios_sinteticos.sql` (solo bases de prueba; se niega a correr en `certificacion_anfeca`, `bd_*` o `*_8090`):
12 programas «Ficticia/Ficticio» de los 4 niveles, en las 5 áreas y 2 sin área. `e2e_catalogos_8088.py` comprueba:
búsqueda por área (incluye sin área, excluye otras áreas), posgrados por nivel y área, rechazo de clave inexistente o de
otro nivel, guardado por ID y recuperación con su clave, catálogo **intacto** (conteo y huella), autorización, documentos,
compromiso, envío y acuse. Resultados en `RESULTADOS_PRUEBAS.md`.

## Pendiente con datos reales

`estudio_profesional` no viene en `catalogos.sql`: sus conteos reales (total, por nivel, por área, matriz nivel–área,
activos/inactivos, sin área, duplicados) se obtienen con `scripts/anfeca_8088/servidor/diagnostico_catalogos_permisos.sql`
§4 (solo lectura). No se importa ANUIES ni se generan INSERT institucionales.
