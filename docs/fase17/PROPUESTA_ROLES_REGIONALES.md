# Fase 17.1 · C02 — Roles regionales (H-F17-01, H-F17-10)

## 1. Hallazgo
- `anfeca:coordinador-alta … coordinador_zona` creaba cuentas con rol `coordinador_zona_N`, que el código **no reconoce** como coordinación regional (el código reconoce `coordinador`).
- El rol vigente `coordinador` no tiene filas en `rol_privilegio` en el laboratorio (H-F17-10): las cuentas regionales creadas por interfaz quedan sin privilegios.

## 2. Decisión (el código se adapta al modelo institucional)
Perfil regional único: **rol `coordinador`** + **zona derivada de `persona.pers_id_institucion → institucion.inst_zona`**. No se crean roles nuevos; no se modifican cuentas históricas.

## 3. Homologación implementada
| Punto | Comportamiento |
|---|---|
| Alta Artisan | `--zona` 1–7 **y** `--institucion=<id>`; la zona de la institución debe coincidir; rol `coordinador`. Rechaza cuentas con rol heredado. |
| Alta por interfaz | Sin cambios (ya usa `coordinador` + institución). |
| Autenticación / middleware / alcance / seguimiento | Una sola ruta de reconocimiento (`coordinador`), alcance por `AlcanceZona`. |
| Cuentas heredadas `coordinador_zona_N` | **No se habilitan** automáticamente. `anfeca:coordinadores-compatibilidad [--json]` (solo lectura) las lista con la acción propuesta. |

## 4. Propuesta institucional (NO aplicada; requiere autorización)
Privilegios mínimos del rol `coordinador` (`consultar_solicitudes`, `consultar_expedientes` y los que la institución confirme), registrados con el procedimiento institucional. La conversión de una cuenta heredada es por cuenta y a decisión de la institución (cambiar `rol` a `coordinador` y asignar `pers_id_institucion`). Verificar secuencias antes de insertar en `rol_privilegio`.

## 5. Pruebas (laboratorio, datos ficticios)
`pruebas_f17_regionales.php`: **33/33** — siete zonas (Artisan 1–2, `RegistroCoordinador` 3–4, Admin 5–7): inicio de sesión, `/coordinacion`, alcance solo de su zona, matriz 7×7 de expedientes (propio 200, ajenos 403/404), seguimiento por zona, superusuario nacional, rutas exclusivas denegadas, cuenta heredada no habilitada, sin privilegios no opera. Los privilegios del rol `coordinador` son un fixture **solo del laboratorio**.

## 6. Registros de privilegios estrictamente necesarios para el rol `coordinador` (**NO aplicados; requieren autorización institucional**)
Comprobado en el código y en la prueba de siete zonas: el regional opera solo con **dos** privilegios; la zona **no** se concede por privilegio (se deriva de la institución). `solicitar_certificacion`, `alcance_nacional` y `alcance_zona_N` **no** se necesitan.
| Privilegio | Para qué | ¿Estrictamente necesario? |
|---|---|---|
| `consultar_solicitudes` | entrar a Coordinación y calcular el alcance (`AppServiceProvider`, `AlcanceZona`) | **Sí** |
| `consultar_expedientes` | ver el expediente de su zona (`ExpedienteController`, `SolicitudCertificacionPolicy`) | **Sí** |
| `revisar_documentos` | registrar la revisión documental (`RecepcionDocumental`) | Solo si la institución autoriza que el regional revise documentos |
```sql
-- Verificar antes (cada nombre debe devolver 1 fila y el rol 'coordinador' 1 fila):
SELECT priv_nombre, count(*) FROM privilegio WHERE priv_nombre IN ('consultar_solicitudes','consultar_expedientes') GROUP BY 1;
-- PROPUESTA (2 filas en rol_privilegio; sin DDL; verificar secuencias antes):
INSERT INTO rol_privilegio (ropr_id_rol, ropr_id_privilegio)
SELECT r.rol_id_rol, p.priv_id_privilegio FROM rol r JOIN privilegio p ON p.priv_nombre IN ('consultar_solicitudes','consultar_expedientes')
WHERE r.rol_nombre = 'coordinador'
  AND NOT EXISTS (SELECT 1 FROM rol_privilegio x WHERE x.ropr_id_rol = r.rol_id_rol AND x.ropr_id_privilegio = p.priv_id_privilegio);
```
Si la institución **ya** tiene esas asignaciones (el laboratorio no las tiene), no hay nada que registrar: `anfeca:coordinadores-compatibilidad` lo informa. **Sin esos registros, un regional no puede operar** (H-F17-10; el diagnóstico lo señala con `SIN_PRIVILEGIO_CONSULTAR_SOLICITUDES`).
## 7. Superusuario (Coordinación Nacional)
Se conserva **íntegramente**: rol `superusuario`, `alcance_nacional`, pantallas exclusivas (coordinadores, certificados, antecedentes) y seguimiento nacional; verificado en la prueba de siete zonas (F17G-40/41) y en `pruebas_f17_autorizacion_navegador.js` (seguimiento).
