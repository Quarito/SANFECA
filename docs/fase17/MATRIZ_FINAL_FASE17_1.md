# Fase 17.1 · Matriz final de hallazgos (cierre técnico para validación institucional independiente)

Referencia estructural: **modelo institucional vigente de 38 tablas** (36 y 37 solo históricos). **Todo lo «Resuelto» lo está en laboratorio** (datos ficticios; PHP 8.3.6 y PostgreSQL 16.15; **no** se probó PHP 8.3.37/8.5.12 ni PostgreSQL 18.6) y **no es una comprobación de producción ni de 8097**. Ni la Fase 17, ni la 15, ni H-20 se declaran cerradas sin validación institucional. No se generó TAR.

## 1. Resueltos (laboratorio)
| Id | Hallazgo | Resolución | Evidencia |
|---|---|---|---|
| C01 / F17-S-B | Inicialización del Admin sin comandos para la responsable técnica | Activación desde el navegador: identidad autorizada en el despliegue + titularidad del buzón + enlace de un solo uso + cierre persistente (no se reabre sin Admin activo; no autoriza por correo) | `INICIALIZACION_ADMIN_C01.md`; 27/27 + navegador 16/16 |
| H-F17-01 | `coordinador_zona` creaba roles `coordinador_zona_N` no reconocidos | Rol único `coordinador` + zona por institución; Artisan/interfaz/Admin homologados | `PROPUESTA_ROLES_REGIONALES.md`; siete zonas 33/33 |
| C03 | Diagnóstico de acceso sin factores distintos de la contraseña | Privilegios, estatus, persona, rol, destino y coherencia cookie/URL, sin información sensible | `DIAGNOSTICO_AUTENTICACION.md` §6; 14/14 |
| C07 / H-F17-12 (parte) | Enlaces/tokens en registros; correo simulado confundido con efectivo | Enmascarado en producción; el Admin distingue simulado/efectivo; la activación se niega en producción con correo simulado | `RECUPERACION_CONTRASENAS.md` §5 |
| C05 | DATOS_AUTORIZADOS sin validación de navegador | Flujo completo (Mis datos → autorización → bloqueo → continuación → cierre de sesión → nuevo ingreso → conservación → seguimiento) con JSON apagado y encendido; T3 no ejecutado | 16/16 y 16/16 |
| C06 | Cuatro combinaciones JSON | 4 combinaciones; configurada = efectiva con testigo; sin testigo la efectiva es inactiva (fail-closed); consultar no altera el almacenamiento | `evidencias/final/combinaciones_json.txt` |
| PM-38 | Referencia de 36/37 tablas | `anfeca:verificar-esquema` por omisión = 38; matrices y reglas actualizadas | `MODELO_INSTITUCIONAL_38_TABLAS.md` |
| H-F17-06 | «Ampliaciones» A-04/A-08/A-10 | Son elementos del modelo vigente (FK verificadas); uso conforme | `auditoria/CONCILIACION_C04.md` |
| H-F17-03 | `usua_estatus` mezclaba cuenta y autorización | Separación con transición (bandera apagada por omisión); históricos conservados | ADR-003 |
| F17-01-A/B, F17-06-A/B/C, F17-04-A, F17-S-A/C | Hash `$2a$/$2b$`; mensajes; ID numérico enorme; `/admin/usuarios/datos`; correos enmascarados; verificador; Admin 4 secciones y autogestión | Corregidos y probados | `RESULTADOS_PRUEBAS_F17.md` |

## 2. Bloqueantes para liberación (el módulo/función afectada no opera hasta resolverlos)
| Id | Bloqueo | Quién | Efecto si no se resuelve |
|---|---|---|---|
| F17-02-A / C01 | Registro (o autorización de registro) del catálogo `admin`: 1 rol, 2 privilegios, 2 asignaciones | Institución (vía A) o autorización de `ANFECA_ADMIN_INICIAL_CATALOGO` (vía B) | El módulo Admin y su activación no están disponibles; el resto del sistema opera |
| H-F17-10 | Privilegios `consultar_solicitudes` y `consultar_expedientes` del rol `coordinador` (`PROPUESTA_ROLES_REGIONALES.md` §6) | Institución | Los coordinadores regionales **no pueden operar** |
| F17-01-C | **Incidente de autenticación del superusuario en producción SIN evidencia**: no se declara resuelto | Institución (ejecutar `anfeca:acceso` y revisar Diagnóstico/cookie/privilegios en el servidor) | La causa real sigue desconocida |
| H-F17-12 | `MAIL_MAILER` efectivo (no `log`/`array`) y SMTP institucional | Institución | Recuperación y activación no entregan correo |

## 3. Decisiones pendientes (institucionales; el código no cambió)
| Id | Decisión |
|---|---|
| H-F17-02 | Cómo registrar antecedentes históricos con `certificado.cert_id_evaluacion` **NOT NULL**: hoy se **detiene** la transferencia (`impedimento_estructural`); no se altera la nulabilidad ni se inventan evaluaciones |
| H-F17-05 | Autorizar (o no) que el solicitante dé de alta títulos en el catálogo `estudio_profesional`; nomenclatura `*Anuies*` |
| F17-03-B | Cuentas administrativas con el valor histórico `DATOS_AUTORIZADOS` (**T3 NO AUTORIZADO**; no se habilitó ninguna regional bloqueada) — `DECISION_CUENTAS_ADMINISTRATIVAS_HISTORICAS.md` |
| C01 | Correo institucional autorizado; vía A o B del catálogo |
| C02 | Conversión, cuenta por cuenta, de cuentas heredadas `coordinador_zona_N` (`anfeca:coordinadores-compatibilidad`) |
| H-F17-14/15/16/17 | Liga de activación solo regional; enlaces simultáneos; saludo; política de contraseña desigual |

## 4. Verificaciones institucionales (no ejecutables desde el laboratorio)
1. Correspondencia del SQL de 38 tablas (`pg_dump` de 8095) con el export **PowerDesigner** de 38 tablas (no está en el repositorio).
2. `anfeca:verificar-esquema` y `anfeca:auditar-modelo` sobre la base real (estructura de producción).
3. Estado efectivo de `ANFECA_ETAPAS_JSON` y `ANFECA_AUTORIZACION_JSON` (Admin → Auditoría: configurada → efectiva) — **OBS-JSON**.
4. Entrega real de correo, antispam y limpieza de `laravel.log` histórico.
5. Criterio de los documentos de formación (`sodo_url` frente a `persona_estudio_profesional`).
6. Compatibilidad con **PHP 8.3.37 / 8.5.12 y PostgreSQL 18.6** (no probados).
7. Activación del Admin en el ambiente institucional; secuencias de `rol`/`privilegio`/`rol_privilegio` alineadas.

## 5. Observaciones (no son fallas confirmadas)
OBS-JSON (1.0.8 desplegada sin errores reportados; se mantiene como observación). H-F17-04 (con H-20 apagada las etapas se escriben con IDs 1–6). H-F17-07/08/09/11, H-F17-13. Scripts históricos de 8088/8090 que invocan el verificador con referencias de 36/37. **Relajaciones de laboratorio identificadas expresamente:** los bloques «Cédula profesional · transferencia transparente por el flujo real» y los de C5 que ejercen la transferencia ejecutan `ALTER … DROP NOT NULL` sobre `certificado.cert_id_evaluacion` **solo en su base de prueba**; el resto de la regresión corre con la estructura estricta del modelo vigente.
