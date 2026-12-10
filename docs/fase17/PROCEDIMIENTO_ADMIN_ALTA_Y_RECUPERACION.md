# F17-02 · Alta inicial y recuperación de la cuenta Admin técnica

> **NOTA (Fase 17.2, cierre definitivo):** este documento es ANTERIOR a la autorización institucional del rol `admin` (ID 4) y a la integración de los privilegios 1–4. Donde diga que el Admin técnico es un «superusuario», que usa el rol `superusuario` o que no se consultan privilegios, **prevalece** `docs/fase17_2/21_ACTIVACION_ADMINISTRATIVA_Y_FIRMA_PRODUCCION.md`.


Solo la **responsable técnica** ejecuta estos pasos, en el servidor, con el usuario autorizado de la aplicación y **ruta absoluta** de Artisan (REGLAS_DESPLIEGUE). Ningún correo se escribe en el código.

## Precondiciones
1. Registros `admin`/`admin_tecnico`/`admin_usuarios` autorizados y creados por la institución (`PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md`).
2. Directorio **fuera del proyecto** (no en `public/`), p. ej. `/root/CERTIFICACION_ANFECA/…` o `/var/lib/anfeca/credenciales/`, con permisos 0700.

## Alta inicial
```bash
sudo -u <usuario_web> php /ruta/absoluta/artisan anfeca:admin-alta correo@dominio \
  --nombre="Nombre" --apellido="Apellido" --curp=CURP18 --rfc=RFC12o13 --credenciales=/ruta/segura/credenciales.txt
```
El comando valida rol y privilegio, crea persona + usuario + comunicación, genera una contraseña aleatoria, **verifica que la cuenta pueda ingresar efectivamente** y la anexa (0600) al archivo (no la imprime). Después: iniciar sesión en `/login` (redirige a `/admin`), **cambiar la contraseña** desde Usuarios no es posible para la propia cuenta: usar la recuperación.

## Recuperación (olvido, bloqueo o cuenta inactiva)
```bash
sudo -u <usuario_web> php /ruta/absoluta/artisan anfeca:admin-alta correo@dominio --credenciales=/ruta/segura/credenciales.txt --restablecer [--reactivar]
```
Genera contraseña nueva (la anterior deja de servir y las sesiones abiertas se cierran), reactiva la cuenta con `--reactivar` y verifica el acceso. No convierte cuentas de otros perfiles ni personas con solicitudes.

## Diagnóstico previo (solo lectura)
`php /ruta/absoluta/artisan anfeca:acceso correo@dominio` informa la **clase** del hash, el estatus exacto, la persona, el rol y los privilegios. Registrar cualquier error con línea, instrucción y código de salida.

## Si no existe ninguna cuenta administrativa operativa
Superusuario: `anfeca:coordinador-alta correo superusuario --restablecer --credenciales=…`. Admin: este comando. Verificar HTTP 200 de `/login` y `/admin` tras cada paso y conservar el respaldo previo.
