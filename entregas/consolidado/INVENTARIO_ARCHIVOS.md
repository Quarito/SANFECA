# Inventario de archivos (respecto del baseline 77bd071)

Eliminados: **ninguno**. Archivos no modificados incluidos: **ninguno**. Dependencias de `vendor/`: **ninguna** (el código usa solo clases ya presentes en el baseline: `AcuseRecepcionController`, `ExpedienteSolicitante`, `Cuenta`, `ZonasAnfeca`).

| Archivo | Tipo | Requerimiento | Justificación |
|---|---|---|---|
| `app/Services/Coordinacion/ConsultaSolicitudes.php` | M | COORD-014/015 | Proyecta `soli_id_area_certificacion` y `soli_id_tipo_personal_academico` |
| `app/Http/Controllers/Coordinacion/SolicitudesController.php` | M | COORD-014/015/018 | Catálogos, validación `Rule::in`, filtros sobre la consulta con alcance zonal antes de paginar |
| `resources/js/components/BandejaSolicitudes.vue` | M | COORD-013/016/017/018 | Sin leyenda técnica, filtros, columnas, 13 px, columnas fijas |
| `app/Http/Controllers/Coordinacion/ExpedienteController.php` | M | EXP-02/03/05 | Acuse (reutiliza `AcuseRecepcionController`), contacto, etiqueta «Comprobante de pago (digital)» |
| `routes/web.php` | M | EXP-02 | Ruta `coordinacion/solicitudes/{solicitud}/acuse` dentro del grupo `coordinacion` |
| `resources/views/coordinacion/expediente.blade.php` | M | EXP-02/03/04/05 | Teléfonos, domicilio, «No aplica» en primera vez, enlace al acuse, sin leyendas |
| `resources/views/coordinacion/partials/menu.blade.php` | M | EXP-04 | Tooltip sin texto de desarrollo |
| `resources/js/components/CoordinacionInicio.vue` | M | EXP-04 | Se retiran leyendas y la sección «Evaluación» placeholder del dashboard |
| `public/build/**` (7 archivos) | recurso compilado | todos | Vite 8.3.5, `ANFECA_SIN_FUENTES_REMOTAS=1`, compilado desde exactamente estas fuentes |

El SHA-256 individual de cada archivo está en `SHA256_ARCHIVOS.txt` (raíz del paquete).

## Dependencias respecto de entregas anteriores
Ninguna. Reemplaza `ANFECA_COORDINACION_CO013_CO018.tar.gz` (5ca6fb3e…) y `ANFECA_COORDINACION_EXPEDIENTE_VISOR.tar.gz` (c988f133…); ambos permanecen sin modificar en sus ramas. Requiere el baseline 77bd071 (maestro de 8097) como base.

## Notas de compilación
- El CSS compilado cambia de nombre respecto del TAR anterior (`app-BPPTj5iV.css` → `app-erRPWS77.css`): la única diferencia es la utilidad `.sticky` que Tailwind detecta en `BandejaSolicitudes.vue`. El JS es idéntico (`app-CmRs6b3z.js`).
- `manifest.json` de este paquete sustituye al de CO013_CO018 (rutas no portables).
