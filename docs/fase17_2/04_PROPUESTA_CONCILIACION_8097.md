# Fase 17.2 · Propuesta SEPARADA de conciliación de datos para 8097 (revisada en el cierre de validación)

> **No se ejecuta ni la ejecuta ningún comando de esta versión** (instalación, activación, Artisan, pruebas, navegadores). Es una propuesta para decisión institucional. Toda sentencia es **ilustrativa**: la institución la revisa, la respalda y la ejecuta con sus propios permisos. La aplicación 17.2 **no depende** de que se aplique: no consulta privilegios, no usa el rol 4 y no escribe en catálogos.
> **No se limita a lo incorporado en la fase 17:** incluye los privilegios **1, 2 y 3** además de los **4 y 5**, y distingue por origen.

## 1. Estado tras la autorización institucional del rol `admin`
- **El rol 4 `admin` DEJA de ser un hallazgo de catálogo**: el responsable técnico institucional lo autorizó expresamente para Administración técnica. La referencia institucional de `rol` reconoce ahora los IDs 1–4. No se conciliará ni se retirará.
- La autorización **se limita a ese rol**: no incluye ningún otro catálogo ni valor.
- Siguen **sujetos a conciliación institucional** (no se consideran autorizados): los **cinco privilegios (ids 1–5)**, las **siete asignaciones** `rol_privilegio` y los **tres organismos duplicados** (ids 4–6) de `organismo_accede_certificacion`; además, cualquier rol que no sea 1–4 (p. ej. `coordinador_zona_N`) y las cuentas ligadas a roles no autorizados.

## 1.1 Clasificación por origen (lo que se sabe y lo que NO se puede verificar desde aquí)
| Clase | Significado | Evidencia disponible |
|---|---|---|
| **H · Histórico institucional** | Presente en el respaldo institucional del 29/11 (`certificacion_anfeca_catalogos.sql`, SHA-256 `bbe0c378…0505`) | Solo los **conteos** informados (rol 3, privilegio **0**, rol_privilegio **0**, organismo 3…). **No se verificó el archivo completo.** |
| **A · Autorizado** | Autorizado expresamente por el responsable técnico | Rol 4 `admin` (Administración técnica). |
| **D · Incorporado por desarrollo** | Creado por código o fixtures de fases anteriores | Nombres usados por el código de las fases previas (tabla). Procedencia por confirmar en 8097. |
| **P · Pendiente de autorización institucional** | Requiere decisión de la institución | Todo lo no clasificado como H o A. |

## 2. Inventario de lo informado para 8097
| Elemento | Respaldo 29/11 (H) | 8097 (informado) | Estado |
|---|---|---|---|
| `rol` | 3 | 4 | rol 4 `admin`: **A (autorizado)** — conforme |
| `privilegio` 1, 2, 3 | 0 | existen | probables `consultar_solicitudes`, `consultar_expedientes`, `alcance_nacional` (**D**, fases 15–17.1; procedencia por confirmar) · **P** |
| `privilegio` 4, 5 | 0 | existen | probables `admin_tecnico`, `admin_usuarios` (**D**, Fase 17) · **P** |
| `rol_privilegio` | 0 | 7 (por comprobar) | asignaciones de los privilegios 1–5 · **D/P** (no autorizadas aunque el rol admin lo esté) |
| `organismo_accede_certificacion` | 3 | 6 | filas 4–6 posibles duplicados (**no se eliminan**) · **P** |
| `c_estado_solicitud` | 9 (estados históricos 1–6) | por comprobar | H; sin cambios autorizados |
| Cuentas | — | `admin` (dev), `coordinador_zona_N` | las cuentas **admin** quedan sujetas a la autorización técnica firmada (sin ella: sin acceso); las de `coordinador_zona_N` · **P** |

## 3. Efecto sobre la aplicación 17.2 (por qué NO es urgente ni bloqueante)
- La autorización se decide por **rol institucional** (1–4) y, en el perfil técnico (rol admin), por la **autorización firmada**; los privilegios 1–5 y sus asignaciones **no se consultan** (solo informativos en el diagnóstico).
- Un superusuario sin filas en `rol_privilegio` funciona igual; con filas, también. **Cuentas con rol admin existentes en 8097:** sin autorización técnica firmada no tienen acceso (ni facultades académicas); la institución decide cuáles autorizar.
- El control de liberación reportará, mientras existan, **hallazgos de DATOS** (L2) con clase `INCORPORADO_POR_DESARROLLO`; eso es lo esperado hasta la conciliación y **no impide** el funcionamiento.

## 4. Pasos propuestos (cada uno requiere decisión, respaldo y ejecución institucional)
1. **Diagnóstico de solo lectura** en 8097: `anfeca:auditar-catalogos --exportar=…`, `anfeca:verificar-liberacion --antes=…`, `anfeca:coordinadores-compatibilidad`, `anfeca:acceso <identificador>`; más las consultas de solo lectura de abajo.
2. **Cuentas con rol 4 (`admin`):** conservar el rol y emitir la **autorización firmada de cuenta** a quienes administren técnicamente (o mantenerlas sin autorización = sin acceso). **Cuentas `coordinador_zona_N`:** pasarlas al rol institucional correspondiente o mantenerlas inactivas. No se reasigna automáticamente.
3. **Privilegios 1–5 y 7 asignaciones:** confirmar que no tienen consumidores externos (otros sistemas, reportes) y, solo entonces, decidir su retiro (primero `rol_privilegio`, luego `privilegio`; el rol 4 **se conserva**). Si la institución decide **conservarlos**, la aplicación no se ve afectada; el control de liberación se alimenta de la nueva referencia **aprobada por la institución** (la aplicación no la regenera).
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
