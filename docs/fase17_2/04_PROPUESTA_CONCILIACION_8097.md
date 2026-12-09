# Fase 17.2 · Propuesta INDEPENDIENTE de conciliación para 8097 (cierre diferencial)

> **No se ejecuta ni la ejecuta ningún comando de esta versión** (instalación, activación, Artisan, pruebas, navegadores). Es una propuesta para decisión institucional; toda sentencia es **ilustrativa**: la institución la revisa, respalda y ejecuta con sus propios permisos. La aplicación **no depende** de que se aplique. **Limitada a decisiones autorizadas**: no incluye estados históricos (`c_estado_solicitud`, H-20) ni evidencias JSON, y no sustituye ninguna definición institucional por una inferida.

## 1. Lo que ya está definido (no requiere conciliación)
| Elemento | Definición confirmada |
|---|---|
| `rol` | 1 solicitante, 2 coordinador, 3 superusuario, 4 admin (Administración técnica) |
| `privilegio` | 1 `consultar_solicitudes`, 2 `consultar_expedientes`, 3 `alcance_nacional`, 4 `admin_tecnico` |
| `rol_privilegio` | superusuario→1,2,3 · coordinador→1,2 · admin→4 (se conservan) |
| `organismo_accede_certificacion` | 1 ANFECA, 2 CACECA, 3 CACSLA |
| `usuario.usua_estatus` | ACTIVO / INACTIVO |

## 2. Decisiones pendientes (propuesta)
| # | Elemento | Observado en 8097 | Propuesta (requiere decisión) | Efecto en la aplicación |
|---|---|---|---|---|
| C-1 | Organismos **4, 5 y 6** | Duplicados de 1–3 **sin personas asociadas** (comprobado por el equipo) | Confirmar que no tienen referencias (consulta 5.3) y, con respaldo, retirarlos; **no se renumera ni se modifican 1–3** | Ninguno: la aplicación solo lee 1–3 |
| C-2 | Privilegio **5 `admin_usuarios`** | Existe; no autorizado | Decidir si se conserva (sin consumidores) o se retira, primero sus asignaciones | **Ninguno**: no hay dependencia funcional (F172P-11…13) |
| C-3 | Asignación del **participante (solicitante)** a privilegios | Pendiente de definición (p. ej. `solicitar_certificacion`) | La institución define si existe asignación; **no se inventa un quinto rol ni un nuevo privilegio** | Ninguno: el solicitante no depende de privilegios |
| C-4 | Privilegios y asignaciones incorporados por el desarrollo (`solicitar_certificacion`, `revisar_documentos`, `alcance_zona_N` y sus asignaciones) | Presentes en bases de pruebas/8097 si se instalaron fases previas | Confirmar si deben retirarse | Ninguno (no se consultan) |
| C-5 | Cuentas con roles no autorizados (`coordinador_zona_N`) | Posibles | Reasignar al rol 2 o mantener inactivas | Sin acceso mientras no se reasignen |
| C-6 | Cuentas con rol `admin` | Posibles | Emitir (o no) la **autorización firmada** a quienes administren | Sin autorización: sin acceso |

Fuera de esta propuesta (decisión institucional expresa, separada): los 5 solicitantes con `DATOS_AUTORIZADOS`, certificados históricos sin evaluación, catálogos documentales (docs 6/7).

## 3. Verificación previa (solo lectura)
`anfeca:auditar-catalogos --exportar=…`, `anfeca:verificar-liberacion`, `anfeca:coordinadores-compatibilidad`, `anfeca:acceso <identificador>` y las consultas de la sección 5. El control clasifica: `AUTORIZADO`, `PENDIENTE_DE_DEFINICION` (informativo), `INCORPORADO_POR_DESARROLLO`, `DUPLICADO`.

## 4. Reversión
Cada paso se respalda con `pg_dump` de las tablas afectadas antes de ejecutarse; revertir es restaurar ese respaldo.

## 5. Consultas de solo lectura sugeridas
```sql
-- 5.1 privilegios y asignaciones
SELECT p.priv_id_privilegio, p.priv_nombre, count(rp.*) AS asignaciones FROM privilegio p LEFT JOIN rol_privilegio rp ON rp.ropr_id_privilegio = p.priv_id_privilegio GROUP BY 1,2 ORDER BY 1;
-- 5.2 cuentas por rol
SELECT r.rol_id_rol, r.rol_nombre, count(u.*) AS cuentas FROM rol r LEFT JOIN usuario u ON u.usua_id_rol = r.rol_id_rol GROUP BY 1,2 ORDER BY 1;
-- 5.3 organismos y personas asociadas
SELECT o.orac_id_organismo_accede_certificacion, o.orac_siglas, (SELECT count(*) FROM persona p WHERE p.pers_id_organismo_accede_certificacion = o.orac_id_organismo_accede_certificacion) AS personas FROM organismo_accede_certificacion o ORDER BY 1;
```
