# Fase 17.2 · Propuesta SEPARADA de conciliación de datos para 8097 (revisada en el cierre de validación)

> **No se ejecuta ni la ejecuta ningún comando de esta versión** (instalación, activación, Artisan, pruebas, navegadores). Es una propuesta para decisión institucional. Toda sentencia es **ilustrativa**: la institución la revisa, la respalda y la ejecuta con sus propios permisos. La aplicación 17.2 **no depende** de que se aplique: no consulta privilegios, no usa el rol 4 y no escribe en catálogos.
> **No se limita a lo incorporado en la fase 17:** incluye los privilegios **1, 2 y 3** además de los **4 y 5**, y distingue por origen.

## 1. Clasificación por origen (lo que se sabe y lo que NO se puede verificar desde aquí)
| Clase | Significado | Evidencia disponible |
|---|---|---|
| **H · Histórico institucional** | Presente en el respaldo institucional del 29/11 (`certificacion_anfeca_catalogos.sql`, SHA-256 `bbe0c378…0505`) | Solo los **conteos** informados: rol 3, privilegio **0**, rol_privilegio **0**, organismo 3, c_estado_solicitud 9, etc. **No se verificó el archivo completo.** |
| **D · Incorporado por desarrollo** | Creado por código o fixtures de fases anteriores (no por la institución) | Nombres usados por el código de las fases previas (véase la tabla). La procedencia exacta de cada fila **debe confirmarse** en 8097. |
| **P · Pendiente de autorización institucional** | Valores cuya permanencia, retiro o regularización requiere decisión de la institución | Todo lo no clasificado como H. |

Dado que el respaldo institucional informa **privilegio = 0** y **rol_privilegio = 0**, **ningún** privilegio de 8097 (1–5) es histórico institucional según esa evidencia: los cinco son D/P hasta que la institución demuestre lo contrario.

## 2. Inventario de lo informado para 8097
| Elemento | Respaldo 29/11 (H) | 8097 (informado) | Origen probable y estado |
|---|---|---|---|
| `rol` | 3 (solicitante, coordinador, superusuario) | 4 | rol 4 = `admin`: **D** (Fase 17) · P |
| `privilegio` 1, 2, 3 | 0 | existen | Nombres que usaba el código de las fases 15–17.1: `consultar_solicitudes`, `consultar_expedientes`, `alcance_nacional` → **D** (fases previas a la 17.2, necesarios para que Coordinación autorizara). **Procedencia por confirmar** · P |
| `privilegio` 4, 5 | 0 | existen | `admin_tecnico`, `admin_usuarios`: **D** (Fase 17; la activación del Admin los insertaba) · P |
| `rol_privilegio` | 0 | 7 (por comprobar) | asignaciones de los privilegios 1–5 a roles superusuario/coordinador/admin: **D** · P |
| `organismo_accede_certificacion` | 3 | 6 | filas 4–6: posibles duplicados (**no se eliminan**); origen por investigar · P |
| `c_estado_solicitud` | 9 (estados históricos 1–6) | por comprobar | H; sin cambios autorizados |
| Cuentas | — | `admin`, `coordinador_zona_N` | **D**; reasignación por decisión institucional |

## 3. Efecto sobre la aplicación 17.2 (por qué NO es urgente ni bloqueante)
- La autorización se decide por **rol institucional** (1–3) y, en el perfil técnico, por la **autorización firmada**; los privilegios 1–5 y sus asignaciones **no se consultan** (solo informativos en el diagnóstico).
- Un superusuario sin filas en `rol_privilegio` funciona igual; con filas, también.
- El control de liberación reportará, mientras existan, **hallazgos de DATOS** (L2) con clase `INCORPORADO_POR_DESARROLLO`; eso es lo esperado hasta la conciliación y **no impide** el funcionamiento.

## 4. Pasos propuestos (cada uno requiere decisión, respaldo y ejecución institucional)
1. **Diagnóstico de solo lectura** en 8097: `anfeca:auditar-catalogos --exportar=…`, `anfeca:verificar-liberacion --antes=…`, `anfeca:coordinadores-compatibilidad`, `anfeca:acceso <identificador>`; más las consultas de solo lectura de abajo.
2. **Cuentas con rol 4 / `coordinador_zona_N`:** por cuenta, (a) pasarla al rol institucional correspondiente y, si es perfil técnico, emitir su **autorización firmada de cuenta**; o (b) mantenerla inactiva. No se reasigna automáticamente.
3. **Privilegios 1–5 y 7 asignaciones:** confirmar que no tienen consumidores externos (otros sistemas, reportes) y, solo entonces, decidir su retiro (primero `rol_privilegio`, luego `privilegio`, luego el rol 4 si no tiene cuentas). Si la institución decide **conservarlos**, la aplicación no se ve afectada; el control de liberación se alimenta de la nueva referencia **aprobada por la institución** (la aplicación no la regenera).
4. **Organismos 4–6:** comparar contenido y referencias (`persona.pers_id_organismo_accede_certificacion`); repuntar referencias a la fila canónica antes de retirar duplicados.
5. **Estados históricos 1–6:** confirmar equivalencias con H-20; no crear estados.
6. Tras cada paso: `anfeca:verificar-liberacion` (esperado: 0) y `anfeca:verificar-esquema`.

## 5. Consultas de solo lectura sugeridas (no modifican nada)
```sql
SELECT p.priv_id_privilegio, p.priv_nombre, count(rp.*) AS asignaciones FROM privilegio p LEFT JOIN rol_privilegio rp ON rp.ropr_id_privilegio = p.priv_id_privilegio GROUP BY 1,2 ORDER BY 1;
SELECT r.rol_id_rol, r.rol_nombre, count(u.*) AS cuentas FROM rol r LEFT JOIN usuario u ON u.usua_id_rol = r.rol_id_rol GROUP BY 1,2 ORDER BY 1;
SELECT orac_id_organismo_accede_certificacion, orac_organismo, orac_siglas, orac_estado, (SELECT count(*) FROM persona p WHERE p.pers_id_organismo_accede_certificacion = o.orac_id_organismo_accede_certificacion) AS personas FROM organismo_accede_certificacion o ORDER BY 1;
```

## 6. Reversión
Cada paso se respalda con `pg_dump` de las tablas afectadas antes de ejecutarse; revertir es restaurar ese respaldo. La aplicación no depende de que la conciliación se haga ni se revierta.
