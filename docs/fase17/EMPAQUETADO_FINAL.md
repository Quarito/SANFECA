# Instrucciones de empaquetado final (las ejecuta la institución; Claude NO genera TAR)

> **NOTA (Fase 17.2, cierre definitivo):** este documento es ANTERIOR a la autorización institucional del rol `admin` (ID 4) y a la integración de los privilegios 1–4. Donde diga que el Admin técnico es un «superusuario», que usa el rol `superusuario` o que no se consultan privilegios, **prevalece** `docs/fase17_2/21_ACTIVACION_ADMINISTRATIVA_Y_FIRMA_PRODUCCION.md`.


1. Construir el paquete con el procedimiento institucional habitual (lista permitida `scripts/operacion/paquete/LISTA_PERMITIDA.txt`, compilados Vite desde las fuentes; `composer.lock`/`package-lock.json` sin cambios; sin `vendor`, `.env`, `storage` ni SQL).
2. **Autorización inicial del Admin (obligatoria para que la activación exista):** en la máquina de la institución, con la identidad recibida por canal privado, ejecutar `emitir_autorizacion.php` (`docs/fase17/INICIALIZACION_ADMIN_C01.md` §3):
   * paquete de **pruebas 8097**: `--ambiente=pruebas-8097 --puertos=8097 --id=<id propio>` (y, si lo decide la institución, `--autoriza-catalogo`);
   * paquete de **producción**: autorización **distinta** (`--ambiente=produccion`, host/puerto de producción, otro `--id`).
3. Colocar `autorizacion_admin/llave_publica.pem` y `autorizacion_admin/autorizacion.json` **dentro del TAR** (raíz de la aplicación). El repositorio solo trae `autorizacion_admin/README.md` y un `.gitignore` que impide versionar los archivos reales. **Nunca** incluir la llave privada, el correo en claro ni el `.env`.
4. Verificar el paquete antes de entregarlo: `emitir_autorizacion.php verificar --dir=<paquete>/autorizacion_admin --app-url=<APP_URL del ambiente> --probar-correo` (firma, origen e identidad).
5. Nombre/versión: **1.0.9 es solo una propuesta** hasta autorizar la liberación. No modificar la entrega 1.0.8.
6. Permisos del paquete: archivos de la aplicación 644 y directorios 755; el almacén privado y `storage/` los provee el servidor (no viajan en el TAR).
