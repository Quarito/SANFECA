# Procedimiento institucional de emisión de autorizaciones de recuperación (Escenario C)

**Quién:** la persona/área institucional que custodia la llave privada RAÍZ original. **Dónde:** equipo institucional fuera de línea. La persona que instala el TAR con `despliega-app` **no** participa ni ejecuta nada de esto. La llave privada **nunca** se entrega a Claude, al repositorio, al TAR ni al servidor.

1. **Identificar la cuenta real** (no usar respaldos): `usuario_id`, `persona_id` y `identificador` (`USUARIO.USUA_NOMBRE` exacto) de la cuenta administrativa en la base de **producción vigente**, y el buzón institucional registrado en `COMUNICACION` de esa persona. Se obtienen con una consulta de **solo lectura** de quien firma (o de la pantalla Usuarios, que muestra id e id de persona). La aplicación vuelve a comprobar todo al ejecutar y rechaza si algo difiere.
2. Preparar `entrada.json`:
```json
{"usuario_id": 0, "persona_id": 0, "identificador": "<usua_nombre exacto>", "correo": "<buzón registrado>",
 "facultades": ["tecnico","usuarios"], "horas": 72, "curp": "<opcional>", "rfc": "<opcional>"}
```
   `curp`/`rfc` agregan segundo factor (la persona los confirma al fijar su contraseña).
3. Emitir y firmar (frase de la llave por el descriptor 3 si está cifrada):
```bash
php scripts/operacion/seguridad/emitir_recuperacion_cuenta.php recuperacion entrada.json /ruta/privada_raiz.pem recuperacion_<usuario>.json 3<frase.txt
```
   El modo `recuperacion` exige la raíz original (huella DER `8df24ad9…819ba`) y el origen de producción; valida estructura y verifica su propia firma antes de escribir. El documento no contiene correo ni CURP/RFC en claro (solo KDF).
4. Entregar `recuperacion_<usuario>.json` al empaquetador (ver `04_PROCEDIMIENTO_EMPAQUETADO_DEFINITIVO.md`). Vigencia máxima de la autorización: 7 días; la liga individual por correo dura 30 min.
5. **Revocación:** agregar el id en `admin_tecnico/revocaciones.json` (`autorizaciones[id]`) o la cuenta en `cuentas[uid]` mediante el mecanismo institucional existente; se respeta de inmediato.
