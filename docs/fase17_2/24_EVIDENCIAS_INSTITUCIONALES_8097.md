# Fase 17.2 · Evidencias INSTITUCIONALES de 8097 (informadas por la institución) frente a pruebas de LABORATORIO

**Separación explícita:** lo de la columna «Institucional» lo **ejecutó y reportó la institución** en 8097; este desarrollo no intervino en 8097 ni lo ha verificado directamente. Lo de «Laboratorio» son pruebas automatizadas propias (PHP 8.3.6, PostgreSQL 16.15, datos ficticios).

| Aspecto | Institucional (8097, informado) | Laboratorio (este desarrollo) |
|---|---|---|
| Conciliación de organismos | IDs 1–3 conservados; 4–6 retirados | Ninguna escritura a catálogos; control antes/después sin cambios |
| Conciliación de privilegios | IDs 1–4 conservados; 5 retirado | `pruebas_f172_privilegios` (21): sin dependencia de `admin_usuarios` |
| Conciliación de `rol_privilegio` | IDs 1–6 conservados; 7 retirado | Asignaciones confirmadas: superusuario→1,2,3; coordinador→1,2; admin→4 |
| Modelo físico | Cero diferencias (38/190/38/98/38) | `anfeca:verificar-esquema` sin diferencias contra `ec95c06f…1774` |
| Auditoría de catálogos | PENDIENTE_DE_APROBACION, código 4, sin hallazgos; 10 catálogos históricos homologados (ratificación pendiente) | `pruebas_f172_referencia_historica` (14) con referencias construidas del propio laboratorio |
| Acceso administrativo firmado v2 | Comprobado | `pruebas_f17_inicializacion`, `pruebas_f172_rol_admin` |
| Autorización JSON del nuevo solicitante; flujo completo y acuse | ACTIVO, evidencia confirmada, sin hallazgos; acuse generado | `pruebas_f17_autorizacion` (37), regresión de solicitantes |
| Evaluaciones | 4 registradas en PostgreSQL: primera vez 2001 (aprobado), refrendo ordinario 3010 (aprobado), primera vez 1850 (no aprobado), art. 14.1 NULL (pendiente de dictamen) | F14 (evaluaciones), AC08-04/05 |
| Visor de Dictámenes | Correctamente posicionado | F16-N09b |
| **Persistencia** | **Bind mount** `/var/lib/anfeca/8097/private` → `/var/www/ANFECA_8097/storage/app/private`; 93 archivos con SHA-256; SELinux Enforcing; admin, JSON, bloqueo y acuse comprobados tras el montaje | `pruebas_f172_ajuste_complementario` (bind mount **real** de laboratorio, sin SELinux) |
| **Indicadores de Evaluaciones (OBS-17.2-08)** | **Hallazgo confirmado** (tarjetas sin actualizar hasta F5) | Corregido; F14-N14b/16b/17b + AC08 — **debe revalidarse en 8097** |

Pendiente institucional (no demostrable aquí): ratificación de los 10 catálogos, aceptación del TAR actualizado y revalidación del indicador en 8097.
