# Procedimiento de aceptación funcional en 8097 (para la institución)

> Estas pruebas se ejecutan **en el ambiente institucional** y NO han sido ejecutadas por el equipo de desarrollo. Hasta hacerlo, el resultado en infraestructura institucional es **NO EJECUTADO**.

## A. Instalación (despliega-app)
1. Instalar `certificacion_anfeca-1.1.1-plan-d-rc4-qa.tar.gz` (verificar antes su SHA-256 contra el `.sha256`). Conservar `.env`, APP_KEY, SMTP, llave pública institucional (`config/anfeca_institucional.php` con la llave de la institución; si el TAR trae el archivo del repositorio, el empaquetado institucional debe incorporarla con `incorporar_en_paquete.sh --llave=<pública> --solo-llave`), catálogos y almacenamiento privado.
2. Tras reiniciar PHP-FPM, verificar disponibilidad efectiva (no solo «active»): `bash scripts/operacion/paquete/verificar_despliegue_http.sh <socket_php_fpm> http://132.247.218.60:8097/login` (espera el socket y reintenta HTTP 200 de forma acotada; solo lectura).
3. Verificar el manifiesto del paquete extraído: `php scripts/operacion/paquete/verificar_manifiesto.php <directorio_del_release>` → `MANIFIESTO VERIFICADO`.

## B. Aceptación funcional (solo navegador; sin comandos ni archivos)
1. Iniciar sesión con el **superusuario nacional** habitual. 2. Verificar que Coordinación → **Altas administrativas** aparece **sin** haber preparado nada. 3. Generar una invitación (correo institucional, alias, vigencia, facultades) confirmando con la contraseña del superusuario. 4. Abrir el enlace recibido (SMTP institucional) con una persona **nueva**, completar datos y contraseña. 5. Iniciar sesión como el nuevo administrador y entrar a Administración técnica. 6. Cerrar sesión; iniciar sesión otra vez como superusuario y generar una **segunda** invitación sin intervención del primer administrador. 7. Confirmar que el superusuario sigue sin acceso a `/admin`.
Resultado esperado: idéntico al de `evidencias/aceptacion_produccion.txt` (laboratorio). Registrar fecha, versión (`VERSION_CANDIDATO.json`) y resultado de cada paso.

## C. Pruebas pendientes que solo pueden hacerse allí
SMTP institucional real · PHP 8.5.12 y 8.3.37 · PostgreSQL 18.6 · Apache/PHP-FPM/SELinux/TLS · permisos reales del servicio · preservación sobre la copia real del 8097 (`plan_d/validar060.sh` con `PLANTILLA`).
