# Fase 17.2 · Propuesta SEPARADA de conciliación de datos para 8097

> **No se ejecuta.** Es una propuesta para decisión institucional. Ningún comando de esta versión (instalación, activación, comandos Artisan, pruebas) aplica estos cambios. Toda sentencia SQL aquí listada es **ilustrativa y debe ser revisada, ejecutada y respaldada por la institución**; la aplicación no la ejecuta ni la necesita.

## 1. Contexto verificado (según el requerimiento; no verificable en este entorno)
| Elemento | Modelo / respaldo 29-11 | 8097 (informado) | Observación |
|---|---|---|---|
| `rol` | 3 (solicitante, coordinador, superusuario) | 4 (incluye `admin`) | La aplicación 17.2 no usa el rol 4. |
| `privilegio` | 0 | 5 | La aplicación 17.2 no consulta privilegios. |
| `rol_privilegio` | 0 | 7 (por comprobar) | Sin dependencia en el código. |
| `organismo_accede_certificacion` | 3 | 6 (duplicados 4–6) | Investigar; **no eliminar** sin decisión. |
| `c_estado_solicitud` | 9 (estados históricos 1–6) | por comprobar | Lectura compatible; no se crean estados. |
| Cuentas | — | `admin`, `coordinador_zona_N` | Reasignación de rol por decisión institucional. |

## 2. Pasos propuestos (cada uno requiere aprobación y respaldo)
1. **Diagnóstico de solo lectura** (en 8097): `anfeca:auditar-catalogos`, `anfeca:verificar-liberacion`, `anfeca:coordinadores-compatibilidad`, `anfeca:acceso <cuenta>`.
2. **Cuentas con rol 4 / `coordinador_zona_N`:** decidir por cuenta (a) pasarla al rol institucional correspondiente (`superusuario` o `coordinador`) y, si es perfil técnico, emitir su **autorización firmada de cuenta**; o (b) mantenerla inactiva. No se reasigna automáticamente.
3. **Privilegios 4/5 y asignaciones (7):** confirmar con la institución que no tienen consumidores externos; si no los hay, la institución decide su retiro. La aplicación funciona igual con o sin ellos.
4. **Organismos duplicados 4–6:** comparar contenido, referencias en `solicitud`/`persona` y decidir cuál es el canónico; los duplicados se retiran solo después de repuntar referencias (si las hubiera). No se elimina nada sin esa verificación.
5. **Estados históricos 1–6:** confirmar equivalencias con H-20 (consolidación en JSON); no crear estados.
6. **Tras cada cambio:** `anfeca:verificar-liberacion` (el código 0 confirma catálogos conformes a la referencia institucional) y `anfeca:verificar-esquema`.

## 3. Reversión de la conciliación
Cada paso se respalda con `pg_dump` de las tablas afectadas antes de ejecutarse; la reversión es restaurar ese respaldo. La aplicación no depende de que la conciliación se haga o se revierta.
