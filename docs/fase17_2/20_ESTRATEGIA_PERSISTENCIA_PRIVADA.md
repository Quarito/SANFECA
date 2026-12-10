# Fase 17.2 · OBS-17.2-04 · Estrategia de persistencia privada (documentada y verificable)

**No se ejecuta nada automáticamente ni se modifica el servidor institucional.** Este documento y los scripts de `scripts/operacion/persistencia/` son un procedimiento para que la institución lo ejecute, con el servicio detenido o en ventana de mantenimiento.

## 1. Problema
El almacén privado (`config('anfeca_8088.almacen_privado')`, por omisión `storage/app/private/anfeca`) reside **dentro del directorio de la versión instalada**. Una actualización que sustituya ese directorio podría eliminar información que no existe en PostgreSQL. Diagnóstico → Incidencias lo informa como **«Persistencia: el almacén privado reside dentro del directorio de la versión instalada»** (configuración; no se resuelve con `recuperar`).

## 2. Qué se debe conservar (todo vive bajo `storage/app/private/anfeca`)
| Información | Subdirectorio |
|---|---|
| Expedientes y documentos | `expedientes/` |
| Acuses originales y versiones | `acuses/` |
| Autorizaciones JSON de datos personales | `autorizacion_datos/` |
| Autorizaciones técnicas firmadas, vínculos, revocaciones y evidencias de recuperación | `admin_tecnico/` |
| Marcas de inicialización administrativa (ventana, enlace, cierre) | `admin_inicializacion/` |
| Auditoría operativa del módulo técnico | `auditoria_admin/` |
| Evidencias H-20 (etapas) y auxiliares (incidencias, procedencia, transferencias pendientes, correcciones) | `etapas/`, `incidencias/`, `procedencia/`, `transferencias-pendientes/`, … |

## 3. Estrategia: volumen persistente + enlace simbólico (recomendada)
1. Un directorio **fuera** del árbol de la versión, p. ej. `/var/lib/anfeca/privado` (la institución decide la ruta), del mismo propietario/grupo que el servicio web, modo `0750`.
2. `storage/app/private/anfeca` pasa a ser un **enlace simbólico** a ese directorio. Así **todas** las rutas (almacén, expedientes y acuses) siguen siendo las mismas para la aplicación y el diagnóstico reconoce el enlace (deja de avisar). *No basta* fijar `ANFECA_ALMACEN_PRIVADO`: los expedientes usan el disco `local` de Laravel y seguirían dentro de la versión.
3. Cada actualización de código: desplegar la versión nueva y **recrear el enlace** (`ln -s <volumen> storage/app/private/anfeca`); el volumen no se toca. Nunca se despliega sobre el volumen ni se borra el directorio de la versión anterior hasta verificar.
4. **Permisos, propietarios y SELinux:** se conservan con `cp -a --preserve=all` (modo, propietario, grupo, tiempos y xattr). Si el sistema usa SELinux, etiquetar el destino: `semanage fcontext -a -t httpd_sys_rw_content_t '<volumen>(/.*)?'` y `restorecon -Rv <volumen>`; verificar con `ls -Zd`. (Dependiente del ambiente: se confirma en 8097 antes de activar.)
5. Respaldo coordinado: el volumen se respalda **junto con PostgreSQL** (scripts existentes `respaldo_coordinado.sh` / `restaurar_coordinado.sh`); tras restaurar, `php artisan anfeca:etapas tras-restauracion` y `anfeca:autorizacion tras-restauracion`.

## 4. Procedimiento verificable (lo ejecuta la institución)
```bash
export APP_DIR=/ruta/de/la/version          # directorio de la versión INSTALADA
S=$APP_DIR/scripts/operacion/persistencia    # (los scripts no viajan en el TAR: usar la copia del repositorio/entrega)

# 0. Estado actual (solo lectura) + inventario SHA-256 de referencia (guárdelo FUERA del paquete)
bash $S/verificar_persistencia.sh /ruta/segura/inventario_antes.txt     # código 1 = el almacén está dentro de la versión
# 1. Simulación (no escribe nada)
bash $S/trasladar_almacen.sh simular --destino=/var/lib/anfeca/privado --usuario=<servicio> --grupo=<servicio>
# --- DETENER el servicio web / ventana de mantenimiento ---
# 2. Copia con comparación SHA-256 origen/destino (el origen NO se modifica)
bash $S/trasladar_almacen.sh copiar  --destino=/var/lib/anfeca/privado --usuario=<servicio> --grupo=<servicio> --aplicar
# 3. Activación: el directorio actual se RENOMBRA (<ruta>.previo-<fecha>, nunca se borra) y se crea el enlace; vuelve a comparar
bash $S/trasladar_almacen.sh activar --destino=/var/lib/anfeca/privado --aplicar
# 4. Comprobación de integridad y reanudación
bash $S/verificar_persistencia.sh /ruta/segura/inventario_despues.txt   # código 0 = persistente
diff <(sed 's|  \./|  |' /ruta/segura/inventario_antes.txt | sort -k2) <(sed 's|  \./|  |' /ruta/segura/inventario_despues.txt | sort -k2) && echo "INTEGRIDAD OK"
# --- Reanudar el servicio; probar /login, Diagnóstico → Incidencias (ya sin la advertencia) y descargar un acuse existente ---
```
**Reversión** (con el servicio detenido): `bash $S/trasladar_almacen.sh revertir --destino=/var/lib/anfeca/privado --aplicar` quita el enlace y restaura el directorio previo; el volumen destino se conserva. Una vez aceptado el traslado, el directorio `*.previo-*` se archiva (no se borra automáticamente).

## 5. Garantías probadas (laboratorio · `pruebas_f172_persistencia.sh`, P-01…P-15)
Detección del almacén dentro de la versión · cuenta de archivos por componente sin mostrar contenido · simulación sin escritura · copia solo con `--aplicar` · inventario SHA-256 idéntico · modo/propietario conservados · rechazo de activar sobre una copia alterada · enlace + directorio previo conservado · una actualización que recrea el enlace no elimina autorizaciones, marcas ni evidencias · reversión íntegra · destino dentro de la versión rechazado.

## 6. Límites declarados
No se probó en 8097 ni con SELinux real (el laboratorio no lo tiene: la etiqueta `httpd_sys_rw_content_t` es la usual para contenido escribible por el servicio web; **debe confirmarse**). Los scripts requieren permisos del propietario del servicio o root.

## 7. Variante implementada institucionalmente en 8097: BIND MOUNT (ajuste complementario 1.0.9)
La institución resolvió la persistencia **sin enlace simbólico y sin volver a trasladar archivos**: `/var/lib/anfeca/8097/private` (origen persistente) está montado con **bind mount** sobre `/var/www/ANFECA_8097/storage/app/private` (93 archivos verificados por SHA-256; SELinux Enforcing; administrador, autorización JSON, bloqueo de datos y acuse comprobados tras el montaje). **No se traslada nada otra vez.**
- **Diagnóstico:** `PersistenciaAlmacen` (Admin → Diagnóstico → «Persistencia del almacén privado») lee `/proc/self/mountinfo` —la vista del propio proceso PHP-FPM— y reconoce `montaje_externo`, `enlace`, `fuera_de_version`, `dentro_de_version` o `no_verificable`. La **ruta lógica** `storage/app/private/anfeca` sigue estando dentro del árbol de la versión, pero con un montaje dedicado **ya no se informa como incidencia** (ni como «Evidencia de etapas pendiente»). Sin poder leer la tabla de montajes se informa «no verificable», sin afirmar persistencia ni pérdida. `verificar_persistencia.sh` aplica el mismo criterio.
- **Dependencia del servicio PHP-FPM respecto al montaje:** el montaje debe estar **activo antes** de que PHP-FPM (y cualquier proceso que escriba en el almacén: colas, cron, `artisan`) arranque. Si PHP-FPM inicia antes, escribiría en el directorio subyacente (oculto por el montaje) y después los datos «desaparecerían». Recomendado: entrada en `/etc/fstab` con `bind` (o unidad `.mount` de systemd) y, en la unidad de PHP-FPM, un drop-in con `RequiresMountsFor=/var/www/ANFECA_8097/storage/app/private`; tras remontar o cambiar el montaje, **reiniciar PHP-FPM**. Si el servicio usa `ProtectSystem`/`PrivateMounts`/`PrivateTmp`, verificar que el proceso web ve el montaje (el diagnóstico lo muestra desde esa misma vista).
- **Exclusiones obligatorias en cualquier actualización de código** (ver `22_PROCEDIMIENTO_ACTUALIZACION_8097.md` §3): no borrar, renombrar ni sobrescribir `storage/app/private` (punto de montaje) ni su contenido; no usar `rm -rf`/`rsync --delete` sobre `storage/`; no mover el directorio de la versión sin antes desmontar y volver a montar; conservar `.env`, `config/institucional/llave_publica_admin.pem`, `autorizacion_admin/autorizacion.json`, `database/sql/oficial/*.sql` y la referencia consolidada de catálogos (`database/referencia_institucional/catalogos_referencia.json`).
- **Con versiones en paralelo** (directorio nuevo + conmutación): crear el punto de montaje `storage/app/private` en el directorio nuevo y montar allí el mismo origen **después** de detener el servicio en la versión anterior (un bind mount puede montarse en varios destinos; no escribir desde dos versiones a la vez).
