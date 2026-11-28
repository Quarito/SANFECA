# Diagnóstico integral de domicilio y SEPOMEX (modelo existente, sin ampliaciones)

Fuente: `database/modelo_actual_8088/esquema.sql` (estructura real de 8088) y el modelo oficial de 36 tablas: las
tablas de este tema son **idénticas en ambos** (no forman parte de las 17 diferencias). `domicilio.domi_id_colonia`
**no está autorizada** y no se crea. No se usan sesiones, JSON, archivos ni columnas de otro propósito para simular la
persistencia.

## 1–4. Estructura, columnas, llaves y relaciones

| Tabla | Columnas | PK | FK (todas ON UPDATE/DELETE RESTRICT) |
|---|---|---|---|
| `domicilio` | `domi_id_domicilio` int (secuencia) · `domi_id_persona` int NN · `domi_id_entidad_federativa` int NN · `domi_calle` varchar(170) NN · `domi_numero_ext` varchar(6) NN · `domi_numero_int` varchar(4) | `pk_domicilio` | `fk_domicili_tiene_dom_persona` → `persona` · `fk_domicili_se_encuen_entidad_` → `entidad_federativa` |
| `persona` | `pers_id_persona`, `pers_id_institucion`, `pers_nombre`, apellidos, `pers_curp`, `pers_rfc`, `pers_genero`, `pers_num_afiliacion_institucion`, `pers_activo` | `pk_persona` | `fk_persona_pertenece_instituc` → `institucion`. **Sin atributos de domicilio** |
| `entidad_federativa` | `enfe_id_entidad_federativa`, `enfe_nombre` varchar(85) | `pk_entidad_federativa` | — |
| `alcaldia_municipio` | `almu_id_alcaldia`, `almu_id_entidad_federativa` NN, `almu_nombre` varchar(150) | `pk_alcaldia_municipio` | `fk_alcaldia_contiene_entidad_` → `entidad_federativa` |
| `colonia` | `colo_id_colonia`, `colo_id_alcaldia` NN, `colo_nombre` varchar(150), `colo_codigo_postal` varchar(5) | `pk_colonia` | `fk_colonia_se_compon_alcaldia` → `alcaldia_municipio` |
| Código postal | **No hay tabla**: es el atributo `colonia.colo_codigo_postal` (un CP agrupa varias colonias) | — | — |
| Localidad | **No existe** en ninguno de los dos modelos | — | — |

Relaciones:
- **Directas**: `domicilio → persona` y `domicilio → entidad_federativa`.
- **Catálogo SEPOMEX**: `colonia → alcaldia_municipio → entidad_federativa`.
- **Indirecta**: `domicilio` y `colonia` solo coinciden en la entidad federativa. **Ninguna tabla referencia
  `colonia` ni `alcaldia_municipio`**: son catálogos sin vínculo con la persona.
- **Tabla 37** (`certificacion`): **sin relación** con domicilio ni con SEPOMEX (solo la referencia `convocatoria`).
- `comunicacion` / `tipo_comunicacion`: medios de contacto. No se usan para datos geográficos, por instrucción.

## 5. Información cargada

| Tabla | 8088 (servidor) | Laboratorio |
|---|---|---|
| `entidad_federativa`, `alcaldia_municipio`, `colonia` | Sin evidencia de conteos: no vienen en `catalogos.sql`. La carga SEPOMEX en 8088 está **preparada y validada** (paquete SQL, alternativa B), pero **no ejecutada** | Catálogo SEPOMEX completo cargado con `anfeca:sepomex` en las bases de prueba |
| `domicilio` | Datos de solicitantes: no se exportan ni se consultan | Solo cuentas ficticias |

Conteos reales: `diagnostico_catalogos_permisos.sql` §2 (solo lectura).

## 6. Correspondencia con los campos del frontend (registro y Mis datos)

| Campo visible | Componente | Validación (servidor) | Persistencia |
|---|---|---|---|
| Calle | `datos-personales.blade.php`, `ActualizarDatos.vue` | requerido, ≤170 | `domicilio.domi_calle` |
| Número exterior | ídem | requerido, ≤6 | `domicilio.domi_numero_ext` |
| Número interior | ídem | opcional, ≤4 | `domicilio.domi_numero_int` |
| Código postal | ídem + `composables/codigoPostal.js` → `GET /catalogos/codigo-postal/{cp}` (`ConsultaCodigoPostal`) | 5 dígitos, debe existir en `colonia.colo_codigo_postal` | **No se persiste** (no hay columna) |
| Colonia | ídem (lista restringida al CP) | debe pertenecer al CP | **No se persiste** |
| Alcaldía o municipio | ídem (lo llena el CP) | debe corresponder al CP | **No se persiste** |
| Entidad federativa | ídem (la llena el CP) | debe corresponder al CP | `domicilio.domi_id_entidad_federativa` (FK) |

## 7. Alternativas de persistencia con el modelo existente (todas revisadas)

| Alternativa | Resultado |
|---|---|
| Guardar el id o el nombre de la colonia en `domi_calle` o `domi_numero_*` | **Descartada**: columnas de otro propósito (prohibido). Además `domi_numero_int` es de 4 caracteres |
| Usar `comunicacion` con un tipo «Código postal» o «Colonia» | **Descartada**: prohibido expresamente |
| Usar `sede`, `institucion` u otra tabla de catálogo | **Descartada**: describen la institución, no a la persona |
| Inferir la colonia desde la entidad (`colonia ⋈ alcaldia_municipio` por `domi_id_entidad_federativa`) | **No determinista**: una entidad tiene miles de colonias |
| Guardar el CP en la sesión, en JSON o en archivos | **Descartada**: prohibido; no es persistencia institucional |
| Volver a capturar CP, colonia y municipio en cada modificación | **Vigente** (Fase 9): Mis datos pide revalidar el código postal antes de guardar |

**Conclusión: con el modelo existente no hay forma válida de persistir CP, colonia ni municipio.** La única solución
estructural mínima detectada es una referencia de `domicilio` a `colonia` (la colonia determina CP, municipio y entidad).
Sigue **sin autorizar** y no se crea.

## 8. Campos que sí pueden recuperarse mediante consultas

- Calle, número exterior, número interior y entidad federativa (directos).
- Nombre de la entidad (`entidad_federativa.enfe_nombre`) por la FK.
- Durante la **captura**: municipio, entidad y colonias de un CP, por consulta al catálogo. No se recuperan después de
  guardar.

## 9. Campos que realmente no pueden persistirse

Código postal, colonia y alcaldía o municipio.

## 10. Limitaciones funcionales

- **Mis datos** muestra solo calle, números y entidad (el acuse y la coordinación no presentan domicilio). No hay CP, colonia ni municipio que mostrar,
  porque no existen en la base.
- Una modificación obliga a capturar y validar de nuevo el CP.
- No se puede reportar por municipio o CP ni verificar, después del registro, que el domicilio fue validado contra
  SEPOMEX.
- Bajo la regla «no aceptar domicilios incompletos como solución provisional», **el flujo de domicilio completo queda
  PENDIENTE**. Lo demás (formación, documentos, compromiso, envío, coordinación) no depende de él y continúa.

## Interfaz SEPOMEX de la Fase 9 (conservada)

La consulta por CP, el llenado de entidad y municipio, la lista de colonias restringida al CP, el rechazo de colonias
fuera del catálogo, el mensaje de CP inexistente y la revalidación en Mis datos están en esta rama. Prueba de navegador:
12/12 (`prueba_codigo_postal_navegador.cjs`). En 8090 la consulta requiere el catálogo SEPOMEX cargado en la copia
(bloque opcional del procedimiento de despliegue).
