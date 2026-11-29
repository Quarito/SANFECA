# Actualización incremental del servidor institucional 8095 (3480c68 → 615af32)

Aplicación existente: `/var/www/ANFECA_PRUEBAS`. Origen: versión institucional V1, commit `3480c68f077adafc324065119ebde6c7b8351238`. Destino: commit `615af32` de la rama `claude/festive-mccarthy-8f9oa3`, con OBS-025 a OBS-033 y H-001 a H-019.

## Qué hace y qué no

- Sustituye 35 archivos de ejecución (PHP, Blade, CSS, `routes/web.php`, `config/anfeca_8088.php`). Agrega los compilados de Vite y al final sustituye `public/build/manifest.json`.
- Conserva sin tocarlos los cambios locales de correo: `app/Notifications/EnlaceRecuperacion.php`, `app/Providers/AppServiceProvider.php` y `config/mail.php`. Tampoco toca `.env`, `APP_KEY`, `vendor/`, `storage/`, usuarios, documentos, histórico, solicitudes ni la base de datos.
- No crea directorios, no modifica servicios compartidos y no ejecuta migraciones, seeders, Composer, npm ni GRANT.
- Usa el actualizador ya aprobado para ANFECA_PRUEBAS (`actualizar_anfeca_pruebas.py`). Antes de escribir, comprueba la huella de 3480c68 de cada archivo, `composer.lock` y las versiones de `vendor/`. Respalda y sella antes de la primera escritura. Cada sustitución es atómica, conserva dueño, grupo y contexto SELinux, y deja los archivos en 0644. Si algo falla, revierte lo hecho.
- `AppServiceProvider.php` se excluye a propósito. En 615af32 solo agrega `$this->app->scoped(\App\Services\Anfeca\Convocatorias::class);`. Sin esa línea la aplicación funciona igual, solo consulta las convocatorias una vez por uso en lugar de una vez por petición. Es opcional y, si se agrega, la incorpora a mano el responsable de 8095 en su versión local.

## Paso 0 · En la estación de trabajo (fuera del servidor)

```bash
sha256sum -c ANFECA_PARCHE_8095_3480c68_615af32.tar.gz.sha256
tar -xzf ANFECA_PARCHE_8095_3480c68_615af32.tar.gz
cd ANFECA_PARCHE_8095_3480c68_615af32 && sha256sum -c --quiet SHA256SUMS && echo "paquete íntegro"
```

## Paso 1 · En 8095: huella del manifest.json instalado (solo lectura)

```bash
sha256sum /var/www/ANFECA_PRUEBAS/public/build/manifest.json
```

Este paquete está preparado para la huella real informada en 8095: `b5f11fd3b2db3c75dd1deb684d6bb3400d996bd158ca7d7a995e946d0fec5f06` (`preimagen_manifest` en `estacion/manifiesto.txt`). Si el comando da otra huella, el actualizador se detiene sin escribir. Regenere entonces en la estación con la huella observada:

```bash
cd estacion && python3 -B preparar_anfeca_pruebas.py . institucional sha256:HUELLA_OBSERVADA ../transferencia_nueva
```

**Causa de la diferencia con la huella reproducida (`83336fd0…`).** El contenido de `manifest.json` depende del entorno de compilación y no solo del commit:
1. Vite escribe en las claves la ruta real de `node_modules`. Con un enlace simbólico aparecen rutas del equipo de compilación.
2. Sin `ANFECA_SIN_FUENTES_REMOTAS=1`, el complemento de fuentes agrega recursos de `fonts.bunny.net`. Ese compilado no se puede reproducir sin acceso a Internet.

Ningún compilado reproducible de los commits candidatos coincide con `b5f11fd3…`. Lo más probable es que 8095 se compilara con fuentes remotas. Se usa esa huella como preimagen exacta. La seguridad no se relaja: el actualizador exige esa huella para `manifest.json` y las huellas de 3480c68 para los 35 archivos de ejecución.

Los recursos compilados anteriores no se borran (sus nombres incluyen su huella), por lo que la reversión vuelve a dejar el `manifest.json` original con todos sus recursos. El nuevo compilado se hizo con `ANFECA_SIN_FUENTES_REMOTAS=1`: no carga fuentes de Internet y usa las fuentes del sistema.

## Paso 2 · Copiar al directorio de transferencia ya autorizado de 8095

Copie el contenido de `transferencia/` (archivos `<sha256>.bin`, `MANIFIESTO-PRUEBAS.json`, `actualizar_anfeca_pruebas.py` y `verificar_catalogo_y_rol.php`), junto con `verificar_compatibilidad_8095.php` y `verificar_recursos.py`, al directorio de transferencia **existente** y privado (0700) del operador. No suba ni extraiga el TAR en el servidor. El directorio de respaldos también debe existir, ser privado (0700) y estar fuera de la aplicación. En los comandos se usan `/transferencia/autorizada` y `/respaldo/autorizado`: sustitúyalos por las rutas reales.

## Paso 3 · Compatibilidad (solo lectura)

```bash
sudo -u apache /usr/bin/php /transferencia/autorizada/verificar_compatibilidad_8095.php /var/www/ANFECA_PRUEBAS
sudo -u apache /usr/bin/php /transferencia/autorizada/verificar_catalogo_y_rol.php /var/www/ANFECA_PRUEBAS
```

El primero debe terminar con «RESULTADO: compatible». Comprueba PHP 8.4.1 o superior y sus extensiones, que la configuración y las rutas no estén en caché, los directorios de destino, la estructura de 37 tablas, las columnas requeridas, los privilegios de escritura del trámite y las convocatorias. El segundo informa el catálogo de personal (H-015) y los privilegios del alta de títulos (H-019). Un error en él **no impide** aplicar los archivos, pero debe resolverse según el apartado «Permisos y catálogo».

## Paso 4 · Simulación (sin escrituras)

```bash
sudo python3 -B /transferencia/autorizada/actualizar_anfeca_pruebas.py simular \
  --origen /transferencia/autorizada --respaldos /respaldo/autorizado --sha256 HUELLA_DEL_MANIFIESTO
```

Debe imprimir «Simulación correcta: N archivos por sustituir. Sin escrituras.». Cualquier «Diferencia local inesperada» indica una modificación local distinta de 3480c68 en un archivo del parche: detenga el procedimiento y envíe la salida.

## Paso 5 · Aplicación (en un intervalo autorizado)

```bash
sudo python3 -B /transferencia/autorizada/actualizar_anfeca_pruebas.py aplicar \
  --origen /transferencia/autorizada --respaldos /respaldo/autorizado --sha256 HUELLA_DEL_MANIFIESTO
```

Anote el nombre del respaldo y su SHA-256. Si PHP-FPM tiene `opcache.validate_timestamps=0`, el administrador debe recargar el servicio de PHP-FPM de esta aplicación con su procedimiento institucional. El parche no recarga servicios compartidos.

## Paso 6 · Verificación posterior

```bash
sudo -u apache /usr/bin/php /transferencia/autorizada/verificar_catalogo_y_rol.php /var/www/ANFECA_PRUEBAS
python3 -B /transferencia/autorizada/verificar_recursos.py /var/www/ANFECA_PRUEBAS/public http://127.0.0.1:8095
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8095/login
```

`verificar_recursos.py` comprueba cada recurso Vite por HTTP: código 200, Content-Type `text/css` o JavaScript, y SHA-256 igual al archivo publicado, incluido PDF.js con su trabajador. `/login` debe responder 200. Haga una comprobación funcional con una cuenta ficticia.

## Reversión

```bash
sudo python3 -B /transferencia/autorizada/actualizar_anfeca_pruebas.py revertir \
  --respaldos /respaldo/autorizado --archivo ANFECA_PRUEBAS-AAAAMMDDTHHMMSSffffffZ.tar.gz --sha256 HUELLA_DEL_RESPALDO
```

Restaura cada archivo con su contenido, dueño, grupo y permisos anteriores, después de comprobar que nadie lo modificó desde la aplicación. Los compilados nuevos de `public/build/assets` se retiran y `manifest.json` vuelve a su versión anterior.

## Permisos y catálogo: diferencias a revisar (no se ejecuta ningún GRANT)

| Requisito | Por qué | Cómo comprobarlo | Si falta (lo decide y ejecuta el administrador) |
|---|---|---|---|
| `INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion) ON public.estudio_profesional` al rol operativo | Alta controlada de títulos «No encuentro mi título» (H-019). Sin él, la pantalla muestra «El ambiente aún no tiene habilitado el alta de títulos» y no guarda nada | `verificar_catalogo_y_rol.php` | `GRANT INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion) ON public.estudio_profesional TO <rol_operativo>;` |
| `USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq` | Identificador del título nuevo | Ídem | `GRANT USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq TO <rol_operativo>;` |
| Sin escritura general (INSERT de tabla, UPDATE, DELETE o TRUNCATE) sobre `estudio_profesional` | Mínimo privilegio | Ídem | Revisar con la institución. No conceder ALL |
| Catálogo de personal 1, 2 y 3 con las descripciones autorizadas | H-015 | Ídem | Procedimiento H-015 del parche de 8090 (`sql/h015_*.sql`): diagnóstico de solo lectura y corrección en transacción que se revierte salvo confirmación expresa |
| Convocatorias vigentes en las fechas oficiales (30/11/2026 a 26/02/2027) | Iniciar trámites (OBS-027) | `verificar_compatibilidad_8095.php` | Datos institucionales. El parche no los modifica |

`<rol_operativo>` es el que imprime el verificador («rol operativo …»). No es necesariamente `anfeca_8090`.
