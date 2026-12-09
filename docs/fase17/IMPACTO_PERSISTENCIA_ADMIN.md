# F17 · Impacto en la persistencia del perfil Admin técnico (auditoría de tablas relacionadas)

El Admin es una **cuenta administrativa**, no una persona que certifica: no es solicitante, no genera solicitudes, expedientes, estados ni certificaciones, y no participa en ninguna autorización de solicitudes, documentos, evaluaciones o dictámenes (el sistema es **autogestionable**).

| Tabla | ¿La toca el Admin? | Detalle | Verificación |
|---|---|---|---|
| `rol`, `privilegio`, `rol_privilegio` | **Solo lectura** (la aplicación no las escribe); la institución registra `admin` y 2 privilegios | Propuesta en `PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md` / `PROPUESTA_INICIALIZACION_ADMIN.md` | `anfeca:admin-alta` valida su existencia |
| `usuario`, `persona`, `comunicacion` | **Sí**: 1 fila por cuenta administrativa (alta por Artisan o desde el módulo; el Admin además gestiona cuentas de superusuario y coordinador regional) | Sin columnas nuevas | F17-ADMIN 56/56 |
| `solicitud`, `estado_solicitud`, `evaluacion`, `certificado`, `refrendo_certificado`, `historico_certificado`, `solicitud_documento`, `estado_solicitud_documento`, `pago`, `estudio_profesional`, `persona_estudio_profesional`, `domicilio`, `dictamen`, `acta`, catálogos (`c_estado_solicitud`, `documento`, `estado_documento`, `area_certificacion`, `tipo_personal_academico`, `convocatoria`, `institucion`) | **No** | Conteos idénticos antes y después de crear la cuenta Admin, recorrer su módulo e intentar el flujo de solicitantes | F17P-02/03 |
| Indicadores nacionales, seguimiento de registros, bandeja de solicitudes (Coordinación) | **Sin efecto** | Idénticos con y sin la cuenta Admin (todos filtran por el rol `solicitante` o por solicitudes) | F17P-04/05/06/08 |
| Autorización de datos (`usuario.usua_estatus`, `autorizacion_datos/p{N}.json`) | **No** | El Admin no pasa por «Mis datos»; sin evidencia ni estatus de autorización | F17P-07 |
| JSON/almacén privado | **Solo lectura** (diagnósticos) | Ninguna escritura | Diagnóstico/Auditoría sin POST (F17C-12) |
| Estructura (tablas, columnas, índices, llaves, secuencias) | **Sin cambios** | Huella estructural del esquema idéntica antes y después de toda la fase (`df7714ae…`) | comparación estructural |

## Autogestión
Sin ningún Admin operativo (cuenta inactiva y sin privilegios), el superusuario da de alta y administra coordinadores regionales y conserva todas sus pantallas con las mismas respuestas (F17P-10..12). El código de evaluaciones, recepción, revisión documental y dictámenes **no referencia** al Admin (F17P-13); el Admin es negado en esas pantallas (F17P-14). El Admin interviene solo ante problemas de acceso, inconsistencias, incidencias o supervisión técnica.
