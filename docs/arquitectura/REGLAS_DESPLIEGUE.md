# Reglas permanentes de despliegue (lecciones aprendidas — Fase 16)

Obligatorias para cualquier instalación, actualización o reversión de ANFECA. Origen: incidencias reales al instalar overlays en el ambiente activo 8097.

1. **No copiar atributos de directorios del laboratorio al servidor activo.** El laboratorio y el servidor tienen propietarios, grupos, modos y contextos SELinux distintos.
2. **No usar `cp -a` (ni `rsync -a`, `tar -p`) para superponer un overlay sobre la aplicación.** Copiar contenido con los atributos del destino (`cp` sin `-a`, `install -m`, o `tar --no-same-owner --no-same-permissions`) y fijar después propietario y modo explícitos.
3. **No trasladar permisos 700 ni 600 a recursos que Apache necesita consultar** (`public/`, `public/build/`, `public/css/`, `public/images/`, `public/build/assets/*`). Directorios públicos 755 y archivos públicos 644; el almacén privado y `.env` conservan sus modos restrictivos.
4. **Verificar propietarios, permisos y SELinux** (`ls -lZ`, `restorecon -Rv` sobre `public/`) antes y después de instalar.
5. **Validar TODOS los recursos públicos por HTTP antes de publicar el manifiesto** (`scripts/operacion/verificar_recursos_vite.sh <url>`): cada archivo referido por `public/build/manifest.json` debe responder 200. Si falta uno, no se publica el manifiesto nuevo.
6. **Ejecutar Artisan con ruta absoluta y con el usuario autorizado** (el de la aplicación), nunca como root si eso cambia la propiedad de `storage/` o `bootstrap/cache/`.
7. **Respaldar archivos y metadatos** (propietario, grupo, modo, contexto SELinux: `getfacl -R`, `stat`, `ls -lZ`) además del contenido, y respaldar PostgreSQL y el almacén privado del mismo instante.
8. **Registrar línea, instrucción y código de salida de cualquier error** durante la instalación; no continuar tras un error sin diagnosticarlo.
9. **La reversión contempla archivos residuales**: los archivos que el overlay añadió y que no existían antes (controladores, vistas, componentes, rutas, recursos compilados) deben listarse al instalar y retirarse al revertir; después `config:clear`, `route:clear`, `view:clear`.
10. **Verificar HTTP 200 después de instalar o revertir** (login, una pantalla de Coordinación y los recursos de `public/build`).
11. **No usar el 8097 como laboratorio de ensayo y error.** Los ensayos se hacen en el laboratorio o en una réplica; el 8097 solo recibe candidatos ya probados, con respaldo previo y autorización.

Referencias: `docs/h20/INSTALACION_REVERSION_RESPALDO.md`, `docs/fase15_1/PROCEDIMIENTOS_INSTALACION_RESPALDO_REVERSION.md`, `scripts/operacion/`.
