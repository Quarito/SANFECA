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
