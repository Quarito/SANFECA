# Fase 17.2 · Mejoras visuales de 8097 y adecuación semántica de `AdminUsuarios.vue`

## 1. Incorporación original (sin cambios)
- Partida `integracion/anfeca-fase17`, commit `fe0d31495c311f6456e8eb5549bcd75499688577`; incorporada `integracion/anfeca-fase17-mejoras-ui-8097`, commit `501fe0d02d876cd76e4a1c278097f311a6da869d`.
- Archivo: `resources/js/components/admin/AdminUsuarios.vue`. Huella Git en la incorporación (merge `34dc958`): **`91f07eeb569c15e24f5f43b6dac9385ea4131a02`** (verificada idéntica a `501fe0d`).

## 2. Cierre de validación: adecuación semántica autorizada
Se autorizó modificar el componente **exclusivamente** para la adecuación semántica y los ajustes funcionales necesarios.

**Nueva huella Git: `94b2f87644f6816638aae8ea0636cd52b4eefc0f`** (`git hash-object resources/js/components/admin/AdminUsuarios.vue`). Respecto de `91f07eeb…`: **+45 / −11 líneas**, todas en el modal de detalle:

| Cambio | Justificación |
|---|---|
| Encabezado «Privilegios efectivos» → **«Permisos y facultades efectivas»** | Los permisos son funcionales de la aplicación; no son registros del catálogo `PRIVILEGIO` (que ya no se consulta para autorizar). |
| Botón y título del modal «Privilegios y diagnóstico» → **«Permisos y diagnóstico»** | Coherencia con el encabezado. |
| Nueva sección que distingue: **rol institucional, estado de cuenta, estado de persona, alcance (nacional/regional·zona/sin alcance académico), autorización técnica (vigente/no vigente/sin autorización, con facultades), facultades funcionales (concedida/no concedida y su origen) y causas de bloqueo**; texto aclaratorio «No son registros del catálogo PRIVILEGIO» | Evita presentar permisos funcionales como filas de `privilegio` y hace visible la separación superusuario nacional ↔ administrador técnico. |
| La condición de carga exige también `datos.permisos` | Ajuste funcional: el backend (`CuentasAdmin::detalle`) entrega ahora la clave estructurada `permisos`. |
| Una regla CSS (`h5` dentro de `.adm-seccion`) | Subtítulos de la nueva sección; sin alterar el resto del estilo. |

**Se conservan intactos** todos los elementos visuales validados en 8097: formularios de alta/edición/restablecimiento, modales (`ModalDialogo`), indicadores de carga y de error, botones, tabla, filtros, paginación, reautenticación y avisos. No se tocó ningún otro archivo `.vue`.

El backend conserva `privilegios` y `privilegios_nota` en la respuesta solo como dato informativo (no se muestran como permisos).

## 3. Evidencia
Navegador Admin: 44/44 (`evidencia_final/navegador/admin.txt`, capturas en `evidencia_final/navegador/capturas_admin/`), incluidos F17N-06…F17N-10 sobre la nueva sección.
