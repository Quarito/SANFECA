# Fase 17.2 · Activación administrativa inicial (producción) e instrucciones de firma

Sustituye a lo obsoleto de `docs/fase17/INICIALIZACION_ADMIN_C01.md`, `PROPUESTA_INICIALIZACION_ADMIN.md`, `PROCEDIMIENTO_ADMIN_ALTA_Y_RECUPERACION.md` y `PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md`. Aplica **solo** cuando NO existe ninguna cuenta administrativa (en 8097 ya existe y su acceso está comprobado: **no se precarga ninguna cuenta ni correo**).

## 1. Modelo vigente
- La cuenta se crea con el **rol institucional `admin` (ID 4) que ya existe** (la aplicación nunca lo inserta; si falta: `rol_admin_no_existe`). Sus privilegios son los institucionales: `admin_tecnico` (4) en `rol_privilegio`, más la **autorización firmada** con facultades `tecnico` y/o `usuarios`. Nunca facultades académicas.
- **Autorización inicial firmada v2** (RSA-SHA256), con la **llave pública institucional** en `config/institucional/llave_publica_admin.pem` (la coloca la institución; no entra en la huella del código). La privada **jamás** sale de la institución, del repositorio ni del TAR.
- Identidad: el correo autorizado viaja como **KDF PBKDF2-SHA256** (sal + 600 000 iteraciones): **no hay correo en texto claro** en el paquete ni en el registro.
- Ambiente: `ambiente` + `origen` (hosts/puertos de `APP_URL`). Una autorización de 8097/pruebas **no abre** otro origen (`origen_no_autorizado`).
- **Ventana inicial de 24 h**: empieza en la **primera solicitud web** posterior al despliegue y no se reinicia con reinicios ni redespliegues del mismo paquete; `no_despues` puede acortarla.
- Enlace de activación: 30 min, **un solo uso**, el token viaja en el fragmento (no en el servidor), 1/min y 5/h, un enlace nuevo invalida el anterior; solo la identidad firmada recibe correo.
- La activación es **transaccional** (persona + usuario + comunicación + vínculo técnico); un fallo no consume la autorización. Tras activar, la inicialización **se cierra** de forma persistente (marca privada); no se reabre aunque el admin quede inactivo.
- Sin Password Broker. Recuperación de contraseña por el flujo institucional existente (CURP + correo; `pruebas_f17_recuperacion`, F172R).

## 2. Firmar la autorización inicial de PRODUCCIÓN (máquina de la institución, fuera de línea)
```bash
T=scripts/operacion/autorizacion_admin/emitir_autorizacion.php        # no viaja en el TAR; usar la copia del repositorio
# a) (una sola vez) par de llaves; la PRIVADA se guarda fuera del repositorio y del paquete (modo 0600)
php $T claves --privada=/ruta/segura/privada.pem --publica=/ruta/salida/llave_publica_admin.pem
#    la pública se coloca en el servidor: config/institucional/llave_publica_admin.pem (644)
# b) emitir la autorización inicial (el correo se pide por entrada estándar sin eco, o una variable de entorno indicada con --correo-env=NOMBRE; NUNCA por argumento)
php $T firmar --privada=/ruta/segura/privada.pem --salida=/ruta/entrega/autorizacion_admin \
   --id=ANFECA-PROD-AAAA-NNN --ambiente=produccion --hosts=<host de APP_URL> [--puertos=<puerto si no es 443>] \
   --horas=24 --facultades=tecnico,usuarios [--no-despues=AAAA-MM-DDThh:mm:ss-06:00]
# c) verificar antes de entregar (firma, estructura, origen e identidad)
php $T verificar --publica=/ruta/salida/llave_publica_admin.pem --dir=/ruta/entrega/autorizacion_admin --app-url=https://<host> --probar-correo
```
`--id` debe ser **único** por emisión (una autorización distinta abre una ventana nueva; la misma no). Entregar solo `autorizacion_admin/autorizacion.json` junto al paquete; **no** incluir la llave privada ni autorizaciones de 8097.

## 3. Activación (en el servidor, sin comandos ni edición de `.env`)
1. Desplegar el paquete + `autorizacion_admin/autorizacion.json` + llave pública. `MAIL_MAILER` debe ser un transporte **real**.
2. La persona autorizada abre `https://<host>/activacion-admin`, solicita el enlace con su correo institucional (la respuesta es la misma para cualquier correo), abre el enlace recibido (30 min), captura datos y contraseña y activa.
3. Inicia sesión por el login habitual → Administración técnica. Verificar Diagnóstico → «Activación inicial» = cerrada.

## 4. Qué está comprobado y qué NO
| Aspecto | Evidencia |
|---|---|
| Firma v2, llave pública, KDF sin correo en claro, restricción de ambiente/origen, ventana 24 h, enlace (caducidad, un uso, frecuencia, invalidación), validaciones, transacción y reversión, rol admin existente, sin escrituras en catálogos, cierre persistente, concurrencia, rechazo de identidades no autorizadas | `pruebas_f17_inicializacion` (F17I-00…35) y navegador `activacion` (F17A-01…16), sobre la plantilla con privilegios 1–4 (laboratorio) |
| Privilegios y facultades firmadas tras activar; login posterior | F17I-18/20, F17A-11/12; `pruebas_f172_rol_admin`, `pruebas_f172_privilegios` |
| Recuperación de contraseña del administrador | `pruebas_f17_recuperacion`, `pruebas_f172_autenticacion`, `pruebas_f172_rol_admin` |
| **Entrega REAL de correo a un buzón institucional** | **NO comprobada.** Todas las pruebas usan correo **simulado** (`MAIL_MAILER=log`); F17I-33 prueba que ni la llave de laboratorio ni el correo simulado funcionan en producción. La entrega real debe validarse en el ambiente (envío de prueba con `verificar --probar-correo` no envía correo; requiere una prueba institucional) |
| Activación sobre una base de producción sin administrador | No se ha ejecutado en 8097 ni en producción (donde ya existe cuenta administrativa) |
