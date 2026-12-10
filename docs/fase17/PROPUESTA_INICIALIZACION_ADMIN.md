# F17 · Propuesta de inicialización administrativa del Admin técnico (antecedente; IMPLEMENTADA como opción D en la Fase 17.1)

> **NOTA (Fase 17.2, cierre definitivo):** este documento es ANTERIOR a la autorización institucional del rol `admin` (ID 4) y a la integración de los privilegios 1–4. Donde diga que el Admin técnico es un «superusuario», que usa el rol `superusuario` o que no se consultan privilegios, **prevalece** `docs/fase17_2/21_ACTIVACION_ADMINISTRATIVA_Y_FIRMA_PRODUCCION.md`.


> **Fase 17.1 · C01:** la opción D se implementó y probó en laboratorio. Ver `INICIALIZACION_ADMIN_C01.md` (mecanismo vigente, filas de catálogo a autorizar y procedimiento). Esta propuesta se conserva por trazabilidad; el §5 sigue siendo la tabla de impacto en la base.

**Estado:** propuesta y análisis de impacto. **No se implementó ni se aplicó nada** de lo que modifica la base institucional; el código actual conserva `anfeca:admin-alta` (Artisan) y el alta de cuentas por el Admin ya existente. Se solicita autorización antes de continuar. No se modifica `despliega-app`.

## 1. Principios y restricciones
El Admin es un perfil de **intervención excepcional** (el sistema es autogestionable); es independiente del superusuario y de Coordinación (no duplica funciones académicas); no es solicitante ni genera solicitudes/expedientes/estados/certificaciones. La autorización **no** se deriva del rol solicitante ni de un correo escrito en el código; sin credenciales fijas, rutas ocultas, contraseñas universales ni *bypass*.

## 2. Hechos verificados en el código (base de la viabilidad)
| Hecho | Consecuencia |
|---|---|
| **No existe verificación de correo** en el registro de solicitantes (ni `MustVerifyEmail` ni enlace de confirmación); cualquiera puede registrar cualquier correo | El correo **identifica** una cuenta pero **no prueba** autoridad ni titularidad del buzón |
| La recuperación de contraseña **sí prueba control del buzón** (enlace firmado, 60 min, un uso) | Esa prueba puede reutilizarse como **segundo factor de posesión**, no como autorización |
| La autorización se concede por **rol** y **privilegios** (`ROL`, `PRIVILEGIO`, `ROL_PRIVILEGIO`); no hay autorización **por usuario** (la única relación persona-rol es `usuario.usua_id_rol`) | Un privilegio individual exige un **rol dedicado** o un `UPDATE` del rol del usuario |
| `rol`/`privilegio`/`rol_privilegio` los puebla la institución; el código **no** debe escribirlos sin autorización | Los 3 registros del Admin son **imprescindibles** y requieren decisión institucional en **cualquier** alternativa |
| Fuentes de autorización previa realmente existentes: (a) `.env` (controlado por quien despliega), (b) registros de base de datos (DBA institucional), (c) la sesión del superusuario (persona institucional autenticada) | Son las únicas candidatas a «fuente confiable» |
| `anfeca:admin-alta` ya valida rol/privilegios, no duplica personas y verifica el acceso efectivo | Cubre el alta con intervención de línea de comandos |

## 3. ¿Puede aprovecharse la cuenta existente del responsable (hoy solicitante)?
* **Como autoridad: no.** Autorizar desde una sesión de solicitante derivaría el permiso del rol solicitante (prohibido) y, además, cualquiera puede registrarse con ese correo (no hay verificación).
* **Como cuenta a convertir: posible con condiciones.** Si esa cuenta **no tiene solicitudes** ni expedientes, la conversión es un `UPDATE usuario SET usua_id_rol = <admin>` de **una fila** (la persona, el correo y el hash permanecen; el valor histórico `DATOS_AUTORIZADOS`, si lo tiene, se conserva y no interviene en el acceso). Si **tiene solicitudes**, no debe convertirse (un administrativo no puede tener solicitudes; `anfeca:admin-alta` y la auditoría ya lo rechazan/reportan): habría que dar de alta una cuenta distinta con otro correo institucional.

## 4. Alternativas
| Opción | Quién autoriza | Intervención de despliegue | Cambios en BD institucional | Riesgos | Valoración |
|---|---|---|---|---|---|
| **A. SQL del DBA** | DBA | 3 `INSERT` de catálogo + `INSERT/UPDATE` de la cuenta | los de §5 | errores manuales; sin verificación de acceso | funciona hoy; es lo que se quiere evitar |
| **B. Artisan** `anfeca:admin-alta` (**vigente**) | quien ejecuta el comando | 1 comando por alta (tras los 3 `INSERT`) | rol/priv + cuenta | requiere terminal | funciona hoy |
| **C. Activación desde el navegador con autorización institucional en `.env` + prueba de buzón** | Institución (valor en `.env`) + titular del buzón | los 3 `INSERT` (una vez) + **una línea** en `.env` (sin comandos) | rol/priv + cuenta | `.env` mal gestionado; buzón comprometido | **Recomendada** si se acepta |
| **D. Como C, pero la propia activación registra rol/privilegios** | Institución (`.env`) | solo la línea en `.env` | modifica **catálogos desde la aplicación** (requiere autorización expresa) | escribe catálogos sin DBA | mínima intervención, **mayor exposición institucional**; solo con autorización escrita |
| **E. Alta por el superusuario** (pantalla de coordinadores ampliada) | Víctor Godínez (sesión autenticada) | los 3 `INSERT` | rol/priv + cuenta | concentra poder en el superusuario, contradice la independencia del Admin | no recomendada |
| **F. Desde la sesión del solicitante responsable** | rol solicitante | — | — | deriva autorización del rol solicitante; correo sin verificar | **descartada** |

## 5. Propuesta recomendada (opción C) y su impacto en la base de datos
**Flujo:** (1) la institución registra una sola vez los 3 registros de catálogo y fija `ANFECA_ADMIN_INICIAL_CORREO=<correo institucional>` en el `.env` (valor de **despliegue**, nunca en el código; puede retirarse después). (2) La responsable técnica abre una pantalla pública de activación, escribe ese correo (respuesta idéntica exista o no). (3) Si el correo coincide con el autorizado, **no existe ningún Admin activo** y el rol y sus privilegios existen en ROL_PRIVILEGIO, se envía un **enlace firmado de un uso (60 min)**, que prueba control del buzón. (4) Con el enlace se completa el alta: contraseña nueva y, si la cuenta no existe, nombre/apellidos/CURP/RFC; si el correo ya pertenece a una cuenta de solicitante **sin solicitudes**, se convierte (un `UPDATE`); con solicitudes, se rechaza con mensaje visible. (5) Todo se valida en el backend, bajo bloqueo (dos activaciones simultáneas: gana una), con auditoría y reautenticación para operaciones posteriores. (6) **Se cierra solo**: mientras haya un Admin activo la activación no responde (y el valor del `.env` queda inerte). Recuperación posterior: `anfeca:admin-alta --restablecer` o repetir la activación solo si no queda ningún Admin activo.

**La autorización NO proviene** del rol solicitante, ni del correo por sí solo (identificador), ni de código: proviene de (i) el valor institucional de `.env`, (ii) la existencia de rol y privilegios en las tablas, (iii) el control demostrado del buzón y (iv) la verificación en backend.

### Impacto en la base de datos (sin DDL; sin tablas, columnas, índices, llaves ni secuencias nuevas; solo uso de las secuencias existentes)
| Tabla | Operación | Filas | Quién/cuándo | Reversión |
|---|---|---|---|---|
| `rol` | INSERT `admin` | 1 | institución (catálogo; **opción D**: la activación) | `DELETE` de esa fila (si nadie la usa) |
| `privilegio` | INSERT `admin_tecnico`, `admin_usuarios` | 2 | ídem | `DELETE` de esas filas |
| `rol_privilegio` | INSERT (admin → 2 privilegios) | 2 | ídem | `DELETE` de esas filas |
| `persona` | INSERT (si la cuenta no existe) | 1 | activación | `DELETE` (sin solicitudes) |
| `usuario` | INSERT (cuenta nueva) **o** `UPDATE usua_id_rol` (conversión) | 1 | activación | `DELETE`, o `UPDATE` al rol anterior |
| `comunicacion` | INSERT correo (si la cuenta no existe) | 1 | activación | `DELETE` |
| `solicitud`, `estado_solicitud`, `evaluacion`, `certificado`, `refrendo_certificado`, `historico_certificado`, `solicitud_documento`, `pago`, `dictamen`, catálogos de estado/documentos/áreas… | **ninguna** | 0 | — | — |
Los archivos de acuses y los JSON privados no se tocan. Total: **6–8 filas** y ninguna estructura. Procedimiento de reversión completo: borrar/restaurar esas filas desde el respaldo previo y retirar la línea del `.env`.

## 6. Si no existe fuente confiable de autorización previa
Si la institución **no acepta** (a) un valor de `.env` como autorización ni (b) intervención del DBA, **no hay fuente confiable** y la inicialización no puede automatizarse con seguridad: queda la alternativa de **menor intervención institucional compatible con la seguridad**: **A+B** (3 `INSERT` + `anfeca:admin-alta`), ya implementada y probada, ejecutada una sola vez por quien despliega, con verificación de acceso efectivo.

## 7. Qué se implementaría tras la autorización (no hecho)
Controlador/servicio de activación (reutiliza `RecuperacionCuentas` para el enlace y `Hash`/validaciones del alta), una pantalla Vue pública, middleware de cierre automático, pruebas de seguridad (enumeración, enlace único, concurrencia, conversión con y sin solicitudes, cierre) y pruebas de navegador. Sin banderas nuevas: el estado «abierta/cerrada» se deriva de si existe un Admin activo y del valor del `.env`.

## 8. Decisiones solicitadas
1. ¿Se acepta la opción **C** (registros de catálogo por la institución + línea en `.env`), la **D** (la activación también registra el catálogo) o se mantiene **A+B**?
2. ¿Qué correo institucional se autorizará (se informa fuera del repositorio)?
3. ¿Se autoriza convertir la cuenta existente de solicitante del responsable (solo si no tiene solicitudes) o se usará un correo distinto?
