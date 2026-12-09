# Fase 17.2 · F · Coordinadores, versión verificable y auditoría operativa

## Coordinadores inactivos
Un coordinador `INACTIVO` es una **decisión administrativa deliberada**, no un error técnico: `DiagnosticoAcceso` lo marca `info`; el panel Diagnóstico lo lista como informativo y no como error. `anfeca:coordinadores-compatibilidad` informa los casos heredados (`coordinador_zona_N`, rol `admin`) sin habilitarlos.

## Versión verificable
`php artisan anfeca:version` (y `--generar` en el empaquetado institucional) produce `VERSION_CANDIDATO.json` con versión, commit y **huella SHA-256** de los archivos de código del paquete (`app`, `config` —incluida la llave pública—, `routes`, `resources`, `lang`, `database/referencia_institucional`, `database/sql`, `bootstrap/app.php`, `composer.*`, `package*.json`). El diagnóstico recalcula la huella instalada: coincide = es el del paquete; difiere = modificado; ausente = **NO IDENTIFICABLE** (nunca se muestra como favorable).

## Diagnóstico de varias cuentas
El panel Diagnóstico recorre todas las cuentas administrativas con su rol, estatus, persona, destino y causas (con gravedad alta/media/info).

## Auditoría operativa (sin tablas nuevas)
`AuditoriaAdmin` escribe en el almacén privado (`auditoria_admin/AAAA-MM.jsonl`) un registro JSON por línea con: actor, cuenta afectada, operación, fecha, resultado (correcta / rechazada / denegada / error), cambios (estatus anterior/nuevo, perfil, zona), motivo, **rechazos, reautenticaciones y revocaciones**. **Sin secretos** (nunca contraseñas, hashes ni tokens). Cadena de huellas: cada registro incluye la huella del anterior; `verificar()` detecta alteración, borrado o reordenamiento.
**Comportamiento seguro:** si el almacén no es escribible, una operación sensible se **deniega (503)** antes de ejecutarse. Sin evidencia no hay operación.

## Operaciones conservadas
Alta, edición, desactivación, reactivación, restablecimiento y consultas de cuentas administrativas (`pruebas_f17_admin`, `pruebas_f17_regionales`).

## Pruebas
`pruebas_f17_admin` (56), `pruebas_f17_admin_persistencia` (15), `pruebas_f17_seguridad` (21), `pruebas_f17_regionales` (33). Pruebas específicas de cadena de huellas y fallo de almacén: `pruebas_f172_auditoria.php`.
