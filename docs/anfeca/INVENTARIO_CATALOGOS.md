# Inventario de catálogos y catálogos pendientes

Confirmado por `catalogos.sql` (datos reales): **area_certificacion** (5) y **c_estado_solicitud** (9). El resto **no
se exportó**: no se asume que esté vacío en el servidor. Diagnóstico de solo lectura:
`scripts/anfeca_8088/servidor/diagnostico_catalogos_permisos.sql`; exportación selectiva (solo tablas de catálogo,
sin datos personales): `scripts/anfeca_8088/servidor/exportar_catalogos.sh`.

## Catálogos con datos reales

| Tabla | IDs y descripciones reales | Uso en el código |
|---|---|---|
| area_certificacion | 1 Contaduría Pública · 2 Administración · 3 Informática Administrativa · 4 Negocios Internacionales · 5 Otras Disciplinas Vinculadas al Ámbito Económico Administrativo | Se resuelven por descripción real (exacta o equivalente), sin duplicar (`Catalogo::area`). Prueba 24/24 |
| c_estado_solicitud | 1 Datos de refrendo registrados · 2 Formación académica autorizada · 3 Enviada · 4 Documentos probatorios registrados · 5 Borrador · 6 Compromiso de entrega aceptado · 7 En borrador · 8 Enviado · 9 Completado | La aplicación usa 5 (BO), 1 (RF), 2 (FA), 4 (DP), 6 (CA) y 3 (EN), por descripción exacta. **7, 8 y 9 no se usan**: posibles duplicados semánticos de 5 y 3, y un estado final sin regla definida. No se fusionan ni se modifican (decisión pendiente) |

## Catálogos pendientes de exportación

| Tabla | Propósito | Pantallas / servicios | Riesgo si falta o difiere |
|---|---|---|---|
| certificacion | Certificaciones (ampliación A-01) | Aún no: la selección usa `tipo_convocatoria.tico_siglas` | El rol `anfeca_8088` no tenía SELECT (evidencia previa) |
| tipo_convocatoria, convocatoria | Certificación (ANFECA/CACSLA/CACECA), año, fechas y montos | Selección de certificación, refrendo, acuse | Sin convocatoria vigente no se puede iniciar el trámite |
| tipo_personal_academico | Tipo de personal | Selección de certificación | Por descripción exacta |
| articulo_subindice | Artículos 13/14 e incisos | Certificación, documentos, acuse | Documentos adicionales |
| documento, estado_documento | Tipos y estados documentales | Formación, documentos probatorios, visor | El guardado valida que existan (422 si faltan) |
| tipo_comunicacion | Correo y teléfonos | Registro, Mis datos | «Teléfono de casa» confirmado en 8088 |
| tipo_dictamen | Dictaminación | Fuera de alcance | — |
| nivel_profesional, estudio_profesional | Niveles y programas | Formación académica | Ver `VALIDACION_ESTUDIO_PROFESIONAL.md` |
| institucion, sede | Instituciones de procedencia, zonas | Formación, coordinación regional | Zonas y alcance regional |
| entidad_federativa, alcaldia_municipio, colonia | SEPOMEX | Domicilio | Carga pendiente (paquete SQL validado) |
| rol, privilegio, rol_privilegio | Perfiles | Autenticación y coordinación | Nombres de rol de coordinación |

En laboratorio estos catálogos se crean con datos **ficticios** (`anfeca:catalogos`, `anfeca:laboratorio`,
`estudios_sinteticos.sql`), solo en bases de prueba.
