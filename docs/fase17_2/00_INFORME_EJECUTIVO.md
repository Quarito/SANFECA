# ANFECA · Fase 17.2 · Informe ejecutivo — continuación controlada y cierre diferencial (incluye la adecuación del rol `admin`)

Rama `integracion/anfeca-fase17-2-integral` · referencia previa `f88fa54c5da17062101e9adfe17194bb8ee597b8`. **Sin TAR, sin PR, sin merge; sin tocar 8097 ni producción; sin correcciones sobre PostgreSQL institucional.**

## Regla institucional definitiva
Se autoriza el rol `admin` (ID 4) **exclusivamente** para Administración técnica. Catálogo ROL: **1 solicitante, 2 coordinador, 3 superusuario, 4 admin**; ningún rol adicional. La aplicación **nunca inserta** el rol admin (si falta, la activación se niega). Todos los demás catálogos (incluidos `privilegio` y `rol_privilegio`) conservan exactamente los valores del responsable técnico; los privilegios y asignaciones existentes **no** se consideran autorizados. El desarrollo se adapta a PostgreSQL, nunca al contrario.

## Qué cambió
- **Separación explícita de facultades:** superusuario = Coordinación nacional · coordinador = regional · **admin = Administración técnica** · solicitante = trámites.
- El admin **nunca adquiere facultades académicas** (autorización ausente, revocada, archivo eliminado/alterado/corrupto, firma inválida, sin llave pública, almacén no disponible) y **no se convierte en superusuario**; el superusuario **no adquiere facultades técnicas**.
- Se **conservan** los mecanismos: autorizaciones firmadas, llave pública institucional, identidad, revocación, facultades explícitas, reautenticación, auditoría operativa, denegación por defecto, coexistencia, identificadores administrativos sin dominio (ahora también para el rol admin). **Sin** `consultar_solicitudes`, `consultar_expedientes`, `alcance_nacional`, `admin_tecnico`, `admin_usuarios`.
- Referencia institucional del catálogo `rol` actualizada (IDs 1–4); control de liberación solo de lectura: acepta el ID 4 y falla ante cualquier otro rol no autorizado.
- Corrección de seguridad: un admin sin autorización ya no puede alcanzar el flujo de solicitantes.
- Documentación actualizada: AGENTS.md, CLAUDE.md, referencia de roles (10), matriz de hallazgos (01), auditoría de las 38 tablas, conciliación de 8097 (04), matriz de autenticación (02), **matriz de autorización (17)**, resultados (15) y procedimientos (03, 16).

## Resultados (laboratorio; detalle en `15_RESULTADOS_PRUEBAS.md`)
`php -l` 355/0 · Vite correcto · regresión PHP A rc=0 y B sin fallas reales · esquema 38/38 sin diferencias · **rol admin 22/22 en A y B** · seguridad final 24/24 · navegador completo verde (Admin 44) · control de liberación: contenido de catálogos **sin cambios** antes/después (A y B) y huella idéntica por suite de navegador.

## Conciliación de 8097 (propuesta, sin ejecutar)
**El rol 4 deja de ser hallazgo.** Siguen sujetos a conciliación institucional: **5 privilegios, 7 asignaciones y 3 organismos duplicados**.

## Pendientes reales
Validación institucional en PHP 8.5.12 → 8.3.37 y PostgreSQL 18.6 · autorizar (o no) las cuentas admin existentes en 8097 con autorización firmada · conciliación de privilegios/asignaciones/organismos · catálogo documental real (docs 6/7) · decisión sobre certificados históricos sin evaluación · la **causa real del incidente del superusuario no está confirmada**.

## Cierre diferencial (esta continuación; sobre `2e7c318`, sin repetir lo ya entregado)
- **Privilegios institucionales 1–4 integrados** al mecanismo efectivo (`Cuenta::tienePrivilegio`), con denegación por defecto; **un solo privilegio técnico** (`admin_tecnico`); **sin dependencia de `admin_usuarios`**; el solicitante no depende de privilegios. Matriz: `17_MATRIZ_AUTORIZACION.md`.
- **Estado de cuenta ACTIVO/INACTIVO:** `DATOS_AUTORIZADOS` ya no se escribe en ninguna operación (se retiró el modo legado y `exportar-a-legado`); sigue leyéndose para los 5 casos históricos (acceso + bloqueo); desactivar esas cuentas se rechaza. `pers_activo` NULL/false es fail-closed.
- **Autorización de datos:** solo el JSON de `AutorizacionDatos`; sin almacenamiento disponible se **rechaza** (nunca PostgreSQL). Requiere `ANFECA_AUTORIZACION_JSON=true` fijado por el responsable institucional.
- **H-20 intacto** (idéntico a `f88fa54`; `scripts/operacion/auditoria/no_regresion_h20.sh`).
- **Catálogos:** referencia institucional con privilegios 1–4 y asignaciones confirmadas; clases `PENDIENTE_DE_DEFINICION` (`admin_usuarios`, asignación del solicitante) y `FALTANTE`. Matriz de dominios: `18_MATRIZ_DOMINIOS.md`; auditoría de escrituras: `19_AUDITORIA_DE_ESCRITURAS.md`; propuesta de conciliación independiente (organismos 4–6, `admin_usuarios`, asignación del solicitante): `04`.
- Resultados con categorías separadas: `15_RESULTADOS_PRUEBAS.md` (las 25 NA no se cuentan como aprobadas).

## Cierre definitivo de la Fase 17.2 (OBS-17.2-01…07)
Identificación del candidato (manifiesto v2 con huella por archivo; nunca afirma correspondencia exacta con un commit si hay ajustes) · modelo SQL corregido (`certificado.cert_id_evaluacion integer` NULL, SHA-256 `ec95c06f…1774`; desaparecen las 25 pruebas NA) · diagnóstico que distingue cuenta inactiva de inconsistencia territorial real · estrategia verificable de persistencia privada (no ejecutada en 8097) · clasificación de incidencias por naturaleza · Usuarios con estado efectivo ACTIVO/INACTIVO y autorización de datos por separado (PostgreSQL intacto) · documentación de activación administrativa y firma de producción. Resultados y límites: `15_RESULTADOS_PRUEBAS.md` §8; pendientes institucionales: `23_PENDIENTES_INSTITUCIONALES.md`. **No se declara liberación definitiva** sin las pruebas de aceptación institucional.

## Ajuste complementario 1.0.9
Indicadores reactivos de Evaluaciones (OBS-17.2-08) · reconocimiento de la persistencia por **bind mount** (sin volver a trasladar archivos) y documentación de la dependencia de PHP-FPM y de las exclusiones de actualización · la referencia de catálogos queda fuera de la huella del código para que la actualización no sustituya la consolidada de la institución · evidencias institucionales de 8097 separadas de las de laboratorio (`24_EVIDENCIAS_INSTITUCIONALES_8097.md`). Resultados: `15_RESULTADOS_PRUEBAS.md` §9.
