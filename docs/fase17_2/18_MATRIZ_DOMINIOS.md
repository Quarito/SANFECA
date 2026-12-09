# Fase 17.2 · Matriz de dominios (revisión DIFERENCIAL del código)

Regla: **un valor observado en una base de pruebas (8097/8090/laboratorio) no está autorizado por existir.** Esta matriz no modifica datos, no crea ni propone valores de catálogo y no convierte hallazgos en reglas de negocio. Fuente de lo autorizado: `database/referencia_institucional/catalogos_referencia.json` (solo definiciones confirmadas por el responsable técnico). No se repitió la extracción institucional (38 tablas, 190 atributos, 22 tablas de referencia).

Clases: **A** autorizado · **H** histórico (solo lectura) · **O** observado (existe en una base; no autorizado) · **D** incorporado por el desarrollo · **P** pendiente de definición institucional.

| Dominio / atributo | Autorizado (A) | Uso en el código (lectura / escritura) | Observado / hallazgo | Clase | Acción |
|---|---|---|---|---|---|
| `rol.rol_nombre` | 1 solicitante, 2 coordinador, 3 superusuario, 4 admin | Lee por nombre (`Cuenta::ROL_*`); no escribe | `coordinador_zona_1…7` (histórico de fases previas) | A / D | Diagnóstico `ROL_HEREDADO_COORDINADOR_ZONA_N`; no se reasignan |
| `privilegio.priv_nombre` | 1 `consultar_solicitudes`, 2 `consultar_expedientes`, 3 `alcance_nacional`, 4 `admin_tecnico` | **Se lee** (`Cuenta::tienePrivilegio`); no escribe | `admin_usuarios` (5): no autorizado, **sin dependencia**; `solicitar_certificacion`, `revisar_documentos`, `alcance_zona_N` incorporados por desarrollo | A / P / D | `PENDIENTE_DE_DEFINICION` / `INCORPORADO_POR_DESARROLLO` (informativo) |
| `rol_privilegio` | superusuario→1,2,3 · coordinador→1,2 · admin→4 | Se lee; no escribe | Asignación del participante (solicitante): **pendiente**; asignaciones de privilegios/roles incorporados por el desarrollo | A / P / D | Sin inserciones; el solicitante no se bloquea por su ausencia |
| `usuario.usua_estatus` | `ACTIVO`, `INACTIVO` | Escribe solo esos dos valores | `DATOS_AUTORIZADOS` (5 solicitantes en 8097) | A / H | Lectura y bloqueo; no se escribe ni convierte; desactivar se rechaza |
| `organismo_accede_certificacion` | 1 ANFECA, 2 CACECA, 3 CACSLA | Lee; no escribe | 4, 5, 6 duplicados sin personas (verificado por el equipo) | A / O | Solo propuesta de conciliación independiente (`04`) |
| `c_estado_solicitud` | 7 En borrador, 8 Enviado, 9 Completado (+ históricos 1–6 en lectura) | `EstadoSolicitud` (H-20, **protegido**) | Etiquetas de etapa RF/FA/DP/CA en config (modo compatibilidad) | A / H | Sin cambios (H-20 intacto) |
| `documento.docu_descripcion` | NO_DISPONIBLE | `config['documentos']` resuelve por descripción exacta; `RecepcionDocumental` exige «Fotografías físicas» y «Comprobante de pago original» en ids 6/7 | Fixture de laboratorio (6/7, estado 9); catálogo real de 8097 por confirmar | O / P | Hallazgo documentado; no se siembra |
| `estado_documento` | NO_DISPONIBLE | `config['estados_documento']`: Entregado, Sustituido…, Validado, Con observaciones…, Rechazado (se leen por descripción) | Textos definidos por el desarrollo a partir de 8097/8090 | D / P | No se escriben en el catálogo; lectura por descripción |
| `nivel_profesional` | NO_DISPONIBLE | `config['niveles_profesionales']` (Licenciatura, Especialidad, Maestría, Doctorado): lectura | Observado | O / P | Sin cambios |
| `area_certificacion` | NO_DISPONIBLE | Resolución por descripción exacta/equivalente (`areas_certificacion_equivalentes`); «nunca se crea un área» | Equivalencias del histórico (`Otras Profesiones`, etc.) | O / P | Sin cambios |
| `articulo_subindice` | NO_DISPONIBLE | `config['articulos_subindice']` 13.1, 14, 14.1–14.3: lectura | Observado | O / P | Sin cambios |
| `tipo_convocatoria` / `convocatoria` | NO_DISPONIBLE | `config['convocatorias_reglas']` (reglas de aplicación por ID de convocatoria; vigencia y habilitación se leen de PostgreSQL) | Reglas del desarrollo para las 3 convocatorias ANFECA | D / P | «Una convocatoria nueva requiere regla autorizada» (sin cambio) |
| `tipo_comunicacion` | NO_DISPONIBLE | `config['tipos_comunicacion']`: Correo electrónico, Teléfono de casa/celular (+ equivalente «Teléfono particular»); lectura | Observado | O / P | Sin cambios |
| `tipo_personal_academico` | NO_DISPONIBLE | `Catalogo::TIPOS_PERSONAL_ADMITIDOS` (1–3) por descripción | Observado | O / P | Sin cambios |
| `tipo_dictamen` / dictámenes F16 | NO_DISPONIBLE | `GeneradorDictamen`, `PlantillasDictamen` (favorable / no favorable) | Plantillas del desarrollo; **no** hay escritura en el catálogo | D / P | Sin cambios |
| `estudio_profesional.espr_estado` (VARCHAR 3) | NO_DISPONIBLE | `FormacionPdm`/`RegistrarTituloProfesional`: combinación [origen G/C/M/O][categoría A/C/I/N/O][rol L/U] y `ACT` | **Clasificación interna del desarrollo** en un atributo del modelo; el registro de títulos es operación autorizada | D / P | Documentado; no se sustituye ni se amplía |
| `certificacion` (ANFECA/CACSLA/CACECA) | NO_DISPONIBLE | `config['certificaciones']` y `certificaciones_soportadas` = ANFECA | Reglas funcionales solo para ANFECA | D / P | Sin cambios |
| Zonas (`institucion.inst_zona`) | No es catálogo de BD | `config/anfeca_zonas.php` (directorio público consultado el 25/11) solo **interpreta**; `AlcanceZona` | `inst_zona` nulable en 8097 (T-01, diferencia documentada del modelo) | O / P | Sin escrituras; zona no resuelta → sin alcance |
| Evaluaciones F14 / certificados / refrendos | Estructura del modelo (no catálogo) | `EvaluacionNumerica`, `CorreccionCertificados`; `periodicidad_refrendo`=3, `refrendos_maximos`=7 (config) | `certificado.cert_id_evaluacion` NOT NULL: 4 certificados históricos sin evaluación; **no se crean evaluaciones ficticias** | O / P | Impedimento estructural conservado (25 pruebas NA) |
| `institucion` (afiliación) | NO_DISPONIBLE | `ClaveInstitucion`, `asignarInstitucion`: lectura | Observado | O / P | Sin cambios |

## Hallazgos de la revisión diferencial
1. **No se encontraron escrituras** del código sobre los catálogos protegidos (control `anfeca:verificar-liberacion` y `pruebas_f172_proteccion_catalogos` P2-codigo/P2-migracion). Las operaciones autorizadas (títulos profesionales, SEPOMEX) se conservan.
2. El código conserva **listas internas** (`config/anfeca_8088.php`) de descripciones de catálogos NO_DISPONIBLES; se usan **para localizar** filas existentes (lectura), nunca para crearlas. Mientras la institución no confirme esos catálogos son **D/P**: se documentan, no se asumen autorizadas.
3. `espr_estado` es el único caso donde el desarrollo **codifica** una clasificación propia dentro de un atributo del modelo (tres posiciones); queda pendiente de definición institucional.
4. Sin cambios de código en este frente: no se sustituyen valores institucionales por clasificaciones internas ni se introducen valores.
