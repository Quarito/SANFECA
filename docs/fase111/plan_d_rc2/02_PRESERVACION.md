# H-D02 · Preservación integral — evidencias y método

## Qué NO hace el TAR
Sin migraciones ni cambios estructurales (el modelo sigue en **38 tablas**); sin `migrate:fresh/refresh/reset`, `db:wipe` ni seeders; no toca roles, privilegios ni catálogos (solo lectura); no incluye respaldos, SQL, `.env`, llaves privadas ni datos (el empaquetador rechaza entradas no permitidas). Las únicas escrituras de Plan D son: **filas nuevas** en `persona`, `usuario` y `comunicacion` por altas autorizadas; el hash de `usuario.usua_contrasenia` de la cuenta explícitamente recuperada; y archivos nuevos en el almacén privado (`admin_invitaciones/`, `admin_tecnico/cuenta_<id>.json`, auditoría por anexión).

## Método de comparación (`plan_d/snapshot.sh` + `plan_d/comparar.py`)
Antes y después de las operaciones (y otra vez tras el redespliegue) se registra: huella por fila de las tablas del núcleo (`persona`, `usuario`, `comunicacion`, `solicitud`, `rol`, `privilegio`, `rol_privilegio`), conteo de **todas** las tablas, estructura (`pg_dump -s`), permisos (`role_table_grants`), secuencias, SHA-256 de cada archivo del almacén privado y huellas de `.env`, `APP_KEY`, SMTP y base. El comparador **distingue** altas nuevas autorizadas (INFO) de alteraciones indebidas (falla): filas borradas, filas preexistentes alteradas sin autorización, crecimiento de tablas no permitidas, cambios de estructura/permisos/secuencias ajenas, archivos privados preexistentes alterados o borrados, y cambio de configuración.

## Resultados (laboratorio, base poblada: 49 personas, 32 solicitudes, 8 544+ filas según plantilla)
* Banco PHP T24a–e: ninguna fila borrada; solo cambiaron las autorizadas; roles/privilegios/asignaciones idénticos; solo avanzan las secuencias de persona/usuario/comunicación; 38 tablas.
* Navegador + comparador: `RESULTADO PRESERVACIÓN: PASS` — altas nuevas autorizadas `{persona:1, usuario:1, comunicacion:1}`, alteración autorizada únicamente `usuario:<cuenta recuperada>`; administrador histórico (plan C) con acceso y vínculo intactos (byte a byte en el banco PHP).
* Redespliegue del mismo TAR (release 2, misma base y almacén): `PASS`, cero cambios, cero duplicados.

## Para una COPIA protegida del 8097 (pendiente)
`PLANTILLA=<copia restaurada por la institución> DB_VALIDACION=certificacion_anfeca_qa_plan_d bash plan_d/validar060.sh …` (ver `05_VALIDACION_060.md`). La base operativa nunca se usa como plantilla ni destino (el script lo rechaza). Los resultados sobre la copia real son **NO EJECUTADO** en este candidato.
