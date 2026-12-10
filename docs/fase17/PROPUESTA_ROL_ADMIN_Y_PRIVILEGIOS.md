# F17-02 · Propuesta de registros para el perfil técnico `admin` (NO aplicada)

> **NOTA (Fase 17.2, cierre definitivo):** este documento es ANTERIOR a la autorización institucional del rol `admin` (ID 4) y a la integración de los privilegios 1–4. Donde diga que el Admin técnico es un «superusuario», que usa el rol `superusuario` o que no se consultan privilegios, **prevalece** `docs/fase17_2/21_ACTIVACION_ADMINISTRATIVA_Y_FIRMA_PRODUCCION.md`.


La aplicación **no crea ni modifica** `rol`, `privilegio` ni `rol_privilegio`. Para que el módulo técnico opere, la institución debe **autorizar y registrar** lo siguiente con su procedimiento (la estructura de las tablas no cambia). Mientras no existan, `anfeca:admin-alta` se niega a crear la cuenta y el módulo es inaccesible.

```sql
-- PROPUESTA (requiere autorización institucional; ejecutar en el servidor por el responsable, con respaldo previo)
INSERT INTO rol (rol_nombre) VALUES ('admin');
INSERT INTO privilegio (priv_nombre, priv_descripcion) VALUES
  ('admin_tecnico',  'Acceso al módulo técnico (consultas de solo lectura)'),
  ('admin_usuarios', 'Gestión de cuentas administrativas (superusuario y coordinador regional)');
INSERT INTO rol_privilegio (ropr_id_rol, ropr_id_privilegio)
  SELECT r.rol_id_rol, p.priv_id_privilegio FROM rol r, privilegio p
  WHERE r.rol_nombre = 'admin' AND p.priv_nombre IN ('admin_tecnico', 'admin_usuarios');
```
Notas: (1) las columnas de llave primaria usan secuencias; si estuvieran desalineadas con los ID sembrados, la institución debe verificarlo antes (en el laboratorio se detectó `rol_privilegio` desalineada). (2) El perfil `admin` **no recibe** `consultar_solicitudes`, `consultar_expedientes`, `alcance_*`, `revisar_documentos` ni `solicitar_certificacion`: no adquiere facultades académicas. (3) Hallazgo H-F17-10: el rol vigente `coordinador` (regional) **no tiene privilegios** en el laboratorio; su asignación es una decisión institucional independiente.

## Matriz de roles y privilegios
| Perfil (rol) | `admin_tecnico` | `admin_usuarios` | `consultar_solicitudes` | `consultar_expedientes` | `alcance_nacional` | `alcance_zona_N` | `revisar_documentos` | `solicitar_certificacion` |
|---|---|---|---|---|---|---|---|---|
| `admin` (propuesto) | ✔ | ✔ | — | — | — | — | — | — |
| `superusuario` | — | — | ✔ | ✔ | ✔ | — | — | — |
| `coordinador` (regional) | — | — | *a asignar* | *a asignar* | — | *a asignar* | *a asignar* | — |
| `solicitante` | — | — | — | — | — | — | — | ✔ |
Una cuenta puede asumir la operación de un perfil solo si su **rol** y sus **privilegios** (ROL_PRIVILEGIO) coinciden; nunca por correos en el código.
