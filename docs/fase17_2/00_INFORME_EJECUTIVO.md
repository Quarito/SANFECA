# ANFECA · Fase 17.2 · Informe ejecutivo — adecuación por autorización institucional del rol `admin`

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
