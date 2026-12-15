# Validación del candidato en el servidor 060 (sin afectar ambientes existentes)

Archivos a colocar en `/root/CERTIFICACION_ANFECA/RECEPCION/FINAL_111`: `certificacion_anfeca-1.1.1-plan-d-rc2-qa.tar.gz`, su `.sha256` y `ANFECA_Plan_D_validacion.zip` (herramientas; sin llaves ni datos).

**Requisitos previos (no los ejecuta el script):** (1) PostgreSQL 18.6 con autenticación libpq ya configurada para el usuario de QA (sin contraseñas en comandos) y permiso `CREATEDB`; (2) una **COPIA protegida y poblada** del ambiente institucional, restaurada por la institución en una base NUEVA (p. ej. `certificacion_anfeca_copia_plan_d`) — la base operativa del 8097 **no** se usa; (3) `vendor` de referencia legible y sin enlaces; (4) Node con Playwright y Chromium (`NODE_PATH_PW`), `openssl`, `psql`, `pg_dump`.

```bash
set -euo pipefail
umask 077
B=/root/CERTIFICACION_ANFECA
cd "$B/RECEPCION/FINAL_111"
Q=$(mktemp -d "$B/DESARROLLO/PLAN_D_XXXXXX")
unzip -q ANFECA_Plan_D_validacion.zip -d "$Q"
F=certificacion_anfeca-1.1.1-plan-d-rc2-qa.tar.gz
sha256sum -c "$F.sha256"
export PGHOST=<host_pg_qa> PGPORT=<puerto_pg_qa> PGUSER=<usuario_qa>      # autenticación libpq ya existente; sin contraseñas aquí
export PLANTILLA=certificacion_anfeca_copia_plan_d                         # COPIA protegida y poblada (restaurada por la institución)
export DB_VALIDACION=certificacion_anfeca_qa_plan_d                       # base NUEVA; se crea desde la copia y se elimina al terminar
export NODE_PATH_PW=/ruta/a/node_modules                                  # módulos de Playwright
bash "$Q/scripts/anfeca_verificacion/laboratorio/plan_d/validar060.sh" "$PWD/$F" /var/www/ANFECA_8097/vendor "$B/EVIDENCIAS/PLAN_D_$(date +%Y%m%d_%H%M%S)"
```
El script: verifica SHA-256 y versión de PHP (repetir con 8.3.37 y 8.5.12 en `PATH`); crea la base de validación desde la copia; arma el candidato con el empaquetador institucional (llave de prueba y emisor de prueba, **no** producción); instala **dos releases** del mismo TAR con vendor/.env/almacén persistentes y APP_KEY desechable propia; siembra cuentas de prueba (administrador histórico, cuenta creada a mano, superusuarios); ejecuta el recorrido completo en Chromium; compara antes/después (filas, estructura, permisos, secuencias, archivos privados, configuración); redespliega y vuelve a comparar. Termina con `PASS Banco de validación Plan D …` solo si todo pasó; cualquier otra salida es **FALLA**. No modifica 8097, producción ni `alta_qa`, no detiene servicios y usa el puerto local 8099 (verifique que esté libre).

**No cubre y queda NO EJECUTADO hasta hacerlo allí:** SMTP institucional real, `despliega-app`, Apache/PHP-FPM/SELinux/TLS, permisos reales del usuario del servicio, y la compatibilidad con PHP 8.3.37 si solo se ejecuta con 8.5.12 (y viceversa). Para incluir también el banco PHP de concurrencia defina `BANCO_PLANTILLA` (plantilla con las cuentas del banco).
