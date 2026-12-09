# F17 · Matriz de hallazgos

> **Cierre de la Fase 17.1:** la matriz final por categorías (resueltos, bloqueantes, decisiones pendientes, verificaciones institucionales, observaciones) está en `MATRIZ_FINAL_FASE17_1.md`; esta tabla conserva el detalle histórico.

> **Referencia vigente:** modelo institucional de 38 tablas (precisión Fase 17.1). Las comparaciones contra 36/37 tablas son históricas.

Estados: **Resuelto** (corregido en código y probado en laboratorio), **Mitigado**, **Abierto — decisión** (requiere autorización institucional; no se cambió), **Abierto — verificación** (requiere comprobación en el ambiente institucional).

| Id | Origen | Gravedad | Hallazgo | Estado | Evidencia |
|---|---|---|---|---|---|
| F17-01-A | F17-01 | Crítica | Hash bcrypt `$2a$/$2b$` (alta SQL con pgcrypto) → HTTP 500 sin mensaje; texto plano/ilegible igual | **Resuelto** (verificación con `password_verify`, normalización a `$2y$`, nunca excepción) | `DIAGNOSTICO_AUTENTICACION.md`, `pruebas_f17_acceso.php` 19/19, reproducción HTTP |
| F17-01-B | F17-01 | Alta | Sesión de Coordinación inválida / límite de intentos sin mensaje visible; el formulario no mostraba errores de contraseña | **Resuelto** | idem |
| F17-01-C | F17-01 | Abierto — verificación | La causa en **producción** no se pudo confirmar (sin acceso): ejecutar `anfeca:acceso <correo>` allí | Abierto — verificación | procedimiento |
| H-F17-01 | F17-01/04 | Alta | `anfeca:coordinador-alta … coordinador_zona` crea roles `coordinador_zona_N` no reconocidos como regional | Resuelto en laboratorio (C02) — pendiente validación institucional | `PROPUESTA_ROLES_REGIONALES.md` |
| H-F17-02 | F17-04 | Alta | `certificado.cert_id_evaluacion` NOT NULL vs código que persiste antecedentes con NULL (bloqueado por compuerta estructural; el 8097 permitía NULL; pruebas relajan la columna solo en la copia de laboratorio) | Abierto — decisión | idem |
| H-F17-03 | F17-03 | Media | `usua_estatus` mezclaba cuenta y autorización de datos | **Resuelto con transición** (bandera apagada) | ADR-003, `pruebas_f17_autorizacion.php` 20/37 |
| H-F17-04 | F17-04/OBS-JSON | Media | Con `ANFECA_ETAPAS_JSON=false` las etapas se escriben en `estado_solicitud` con IDs 1–6 (no institucionales) | Abierto — verificación del estado efectivo | Admin → Estado del sistema |
| H-F17-05 | F17-04 | Media | La aplicación inserta en el catálogo `estudio_profesional`; clases `*Anuies*` | Abierto — decisión | inventario de escrituras |
| H-F17-06 | F17-04 | Media | (Reclasificado por la precisión de 38 tablas) La aplicación escribe A-04, A-08 y A-10, que pertenecen al modelo institucional vigente; ya no son «ampliaciones no autorizadas». Resta confirmar su semántica funcional | Reclasificado — auditoría semántica pendiente (C04) | `MATRIZ_ESTRUCTURAL_36_37_38_BASE.md` |
| H-F17-07..09, 11 | F17-04 | Baja | Reutilización de adscripción, `usua_nombre` sin unicidad, folio de evaluación no escrito, seeder de laboratorio excluido | Documentado | `AUDITORIA_MODELO.md` |
| H-F17-10 | F17-04/06 | Media | El rol regional `coordinador` no tiene privilegios en `rol_privilegio` (cuentas creadas por interfaz bloqueadas) | Pendiente de autorización (privilegios del rol `coordinador`) | `PROPUESTA_ROLES_REGIONALES.md` |
| H-F17-12 | F17-05 | Alta | `MAIL_MAILER=log` en `.env.example`: sin correo real y token en el registro | Mitigado (enmascarado en producción; el Admin distingue simulado/efectivo); **verificación institucional** del SMTP real | `RECUPERACION_CONTRASENAS.md` §5 |
| H-F17-13 | F17-05 | Media | Alta SQL sin COMUNICACION/CURP no puede recuperar contraseña | Abierto (procedimiento) | idem |
| H-F17-14..17 | F17-05 | Media/Baja | Liga de activación solo regional; enlaces simultáneos; saludo; política de contraseña desigual | Documentado / decisión | idem |
| F17-06-A | F17-06 | Media | Identificador numérico mayor que el entero (p. ej. `99999999999999999999`) en rutas con `whereNumber` → HTTP 500 por error de tipo | **Resuelto** (`ParametrosNumericosAcotados` → 404) | `pruebas_f17_seguridad.php` F17S-33 |
| F17-06-B | F17-06 | Media | `GET /admin/usuarios/datos` sin parámetros → 500 (clave indefinida) | **Resuelto** | F17S-01 |
| F17-06-C | F17-06 | Media | Lista y detalle del Admin exponían correo y nombre de solicitantes | **Resuelto** (correo enmascarado, sin nombre) | F17C-07 |
| F17-03-B | F17-03 | Media | Cuentas administrativas con el valor histórico (regional pasa de bloqueada a habilitada) | Abierto — decisión (no silencioso: simulación + registro) | `DECISION_CUENTAS_ADMINISTRATIVAS_HISTORICAS.md` |
| F17-02-A | F17-02 | Alta (institucional) | Registros `admin`/`admin_tecnico`/`admin_usuarios` en ROL/PRIVILEGIO/ROL_PRIVILEGIO no existen: el módulo es inaccesible hasta que se autoricen | **Bloqueante** — se solicita autorización (5 filas exactas en `INICIALIZACION_ADMIN_C01.md` §3) | propuesta SQL |
| F17-04-A | F17-04 | Media | `anfeca:verificar-esquema --referencia=fisica` apuntaba a un archivo inexistente; A-09/A-10 figuraban «NO DOCUMENTADA» | **Resuelto** | `MATRIZ_ESTRUCTURAL_36_37_38_BASE.md` |
| F17-04-B | F17-04 | Informativo | El prompt específico «F17-04» no estaba en la conversación | Abierto — aclaración | `AUDITORIA_MODELO.md` |
| OBS-JSON | OBS | Observación | Sin falla confirmada; estado efectivo en producción desconocido | En observación | `OBS_JSON_Y_PERSISTENCIA_PRIVADA.md` |
| F17-S-A | Simplificación | Informativo | El Admin se limita a cuatro secciones (Usuarios, Seguimiento, Diagnóstico, Auditoría); se retiraron Inicio, Estado del sistema e Incidencias (sus contenidos se integraron en Seguimiento, Diagnóstico y Auditoría) | **Resuelto** | `RESULTADOS_PRUEBAS_F17.md` |
| F17-S-B | Simplificación | Alta (decisión) | Inicialización administrativa desde el navegador | **Resuelto en laboratorio (C01)**: identidad autorizada en el despliegue + titularidad del buzón + cierre persistente; **pendiente** de autorización institucional del catálogo `admin` y de la identidad | `INICIALIZACION_ADMIN_C01.md` |
| F17-S-C | Simplificación | — | El Admin no es solicitante ni afecta indicadores, solicitudes, estados ni certificaciones; el sistema es autogestionable | **Verificado** (laboratorio) | `IMPACTO_PERSISTENCIA_ADMIN.md` |
