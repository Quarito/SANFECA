# Informe único de decisiones institucionales pendientes (sin modificar PostgreSQL)

Todo lo siguiente está **bloqueado a propósito**. No se creó rol, privilegio, estado ni estructura alguna, y no hay escrituras administrativas.

## 1. EXP-01 · Coordinación regional
**Hechos verificados (código + modelo + laboratorio):**
- Rol `coordinador` (8097, id 2) no tiene filas en `rol_privilegio` y el código no lo reconoce como coordinación: **403 en todo** (probado).
- El código reconoce solo `superusuario` (nacional) y roles con prefijo `coordinador_zona_N` con privilegio `alcance_zona_N`. Con esos roles el aislamiento es correcto (probado en laboratorio, que los creó solo allí). `anfeca:catalogos` los carga, pero la base de 8097 no los tiene.
- Relaciones existentes: `usuario.usua_id_persona → persona.pers_id_institucion → institucion.inst_zona` (varchar 80). `institucion.inst_coord_regional_cert_academica` (varchar 200) es **texto libre sin FK** a `usuario` o `persona`. No existe tabla ni columna que asigne una zona a un usuario.

**Conclusión:** el modelo no permite determinar de forma inequívoca la zona de un coordinador regional. Se mantiene el acceso restringido (falla segura). Opciones:
| Opción | Compatibilidad con el modelo | Riesgo |
|---|---|---|
| A. Cargar en catálogos los roles `coordinador_zona_N` y privilegios `alcance_zona_N` (solo datos, sin estructura) | Es lo que el código ya espera; sin cambios de código | Prohibido hoy: es crear roles y privilegios |
| B. Zona = zona de la institución de la persona del coordinador | Usa solo relaciones existentes | Exige regla institucional: afiliación ≠ autorización; una sola zona por persona; hay que impedir que el usuario cambie su institución |
| C. Cruzar `inst_coord_regional_cert_academica` con el nombre | Ninguna | Descartada: texto libre, no verificable |
Se necesita elegir A o B (o un mecanismo distinto) antes de habilitar cuentas regionales.

## 2. EXP-05 · Catálogo `documento` frente a la configuración
`config/anfeca_8088.php` define 10 documentos (incluye «Título de licenciatura (origen)», «Cédula de licenciatura (origen)», «Título del último grado», «Cédula del último grado» y «Enlace de evidencias») y 5 estados (incluye «Sustituido por una versión posterior» y «Con observaciones de la coordinación»). La evidencia de 8097 trae **7 documentos** y **3 estados** de `estado_documento`, sin esos. `Catalogo::documento()` busca por descripción exacta y fallaría para los ausentes. Hay que **verificar con una consulta de solo lectura** cómo se registran hoy los títulos y cédulas en 8097 (no se pudo comprobar con lo recibido). No se creó ningún registro.

## 3. COORD-019 a COORD-026 · Entrega física
| Requisito | Estado | Dependencia |
|---|---|---|
| Mostrar compromiso aceptado (`estado_solicitud` siglas `CA`) | Ya existe en el expediente | — |
| Fecha límite | Sin campo propio. `conv_fecha_fin_registro` NO se usa. Se mantiene el 26/02/2027 como texto institucional comunicado al solicitante | Decisión: ¿existe una columna institucional de fecha límite física? |
| Recepción de fotografías (docu 6) y pago original (docu 7) | Representable con `solicitud_documento` + `estado_solicitud_documento` sin exigir PDF (`sodo_url` admite NULL) | «Entregado» ya significa «cargado por la persona solicitante»: no reutilizable sin confirmación |
| Usuario que verifica | No existe columna de usuario en ninguna de las dos tablas; no se usará texto libre | Decisión institucional |
| Incumplimiento / no procedente | `c_estado_solicitud` no tiene estado compatible | Decisión: ¿nuevo estado (dato de catálogo) o solo consulta? |
| Permisos de escritura | No hay privilegio para registrar entregas; coordinador sin privilegios | Decisión |
| Indicadores (pendiente/parcial/completa) | Derivables de las filas de documentos 6 y 7 una vez que existan | Depende de la recepción |
Nada de esto se implementó: tampoco indicadores en bandeja ni dashboard, porque sin registros de recepción mostrarían siempre «pendiente» (dato inexistente presentado como real).

## 4. Otros
- EXP-08 (CSP `sandbox` en PDF): no se aplicó; el visor funciona hoy y no se comprobó compatibilidad. Probar primero en 8097.
- El `manifest.json` del TAR CO013_CO018 trae claves con rutas relativas al equipo de compilación (`../../…/node_modules/…`): funcional, pero no portable. Este paquete lo reemplaza por uno portable.
- El menú lateral conserva la etiqueta «Pendiente» en opciones sin ruta y su tooltip ya no menciona fases.
