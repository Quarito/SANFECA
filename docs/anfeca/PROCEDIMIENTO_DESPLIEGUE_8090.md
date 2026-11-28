# Procedimiento de despliegue del ambiente 8090

**Estado: preparado y ensayado en laboratorio. NO se ha ejecutado en el servidor.** El ambiente no debe declararse
desplegado hasta correr estos bloques en AlmaLinux 9 y guardar sus salidas.

## Configuración acordada

| Elemento | Valor |
|---|---|
| Repositorio / rama | `Quarito/SANFECA` · `integracion/anfeca-definitivo-8090` |
| Directorio | `/var/www/ANFECA_8090` (nuevo; se detiene si existe) |
| Apache | VirtualHost propio en `:8090`. Los de 8086, 8088 y 8008 no se editan |
| PHP-FPM | Unidad propia `php-fpm-anfeca8090`, socket `/run/anfeca8090/php-fpm.sock` |
| PostgreSQL | Clúster existente `:5488`. Base **nueva** `certificacion_anfeca_8090` (restauración del volcado de 8088), rol **nuevo** `anfeca_8090` sin privilegios administrativos |
| Aislamiento | `.env` y `APP_KEY` propios; cookie, caché, sesiones y logs propios; expedientes copiados y verificados por huella |
| Prohibido | Migraciones, seeders, `anfeca:catalogos`, brokers, contenedores; el usuario `postgres` como usuario de Laravel; `GRANT ALL` |

Todos los bloques se ejecutan por VS Code SSH. Los bloques que escriben se detienen ante cualquier condición inesperada
y piden `CONFIRMAR=si` o `--ejecutar`.

## Bloque 0 · Scripts de un commit fijo (solo lectura)

```bash
R=/home/servidorweb/anfeca_8088_codigo; git -C $R fetch origin integracion/anfeca-definitivo-8090 && C=$(git -C $R rev-parse --short FETCH_HEAD) && mkdir -p ~/anfeca_scripts_$C && git -C $R archive FETCH_HEAD scripts docs/anfeca/evidencias_fase10/diferencias_documentadas_17.txt | tar -x -C ~/anfeca_scripts_$C && echo "Scripts del commit $C en ~/anfeca_scripts_$C"
```

## Bloque 1 · Diagnóstico de solo lectura (8086, 8088 y prerrequisitos de 8090)

Incluye la comparación del frontend real de 8086 (10.9) y el diagnóstico de catálogos y permisos de 8088.

```bash
cd ~/anfeca_scripts_*/scripts/anfeca_8090/servidor && sudo -E bash 10_1_diagnostico.sh && bash 10_9_comparar_frontend_8086.sh && PGOPTIONS='-c default_transaction_read_only=on' /usr/pgsql-18/bin/psql -X -h 127.0.0.1 -p 5488 -U anfeca_8088 -d certificacion_anfeca -v ON_ERROR_STOP=0 -f ../../anfeca_8088/servidor/diagnostico_catalogos_permisos.sql > ~/diagnostico_catalogos_$(date +%Y%m%d_%H%M).txt 2>&1; ls -1t ~/fase10_1_resultados.tgz ~/fase10_9_frontend_*.tgz ~/diagnostico_catalogos_*.txt | head -3
```

**Detenerse si:**
- el puerto 8090 está ocupado;
- ya existe `/var/www/ANFECA_8090`, la base o el rol;
- 10.9 muestra archivos `DISTINTO` o `SOLO_8086` ajenos a `COMPARACION_VISUAL_8086.md`.

## Bloque 2 · Respaldo verificable de 8088 y copia independiente

8088 solo se lee. Se crean un directorio de respaldo con `SHA256SUMS`, el rol `anfeca_8090` y la base
`certificacion_anfeca_8090`. Al final se compara la copia con el origen: columnas, restricciones, índices, secuencias,
conteo y huella por tabla.

```bash
cd ~/anfeca_scripts_*/scripts/anfeca_8090/servidor && CONFIRMAR=si sudo -E bash 10_2_respaldo_copia.sh
```

Debe terminar con «copia … idéntica». Anote el directorio `/var/backups/anfeca8090/10_2_<fecha>`.

## Bloque 3 · Ambiente 8090: primero simulación, después ejecución

```bash
cd ~/anfeca_scripts_*/scripts/anfeca_8090/servidor && sudo -E bash 10_3_crear_ambiente.sh
```

Revise la lista de comandos y ejecute (sustituya la fecha y la red):

```bash
cd ~/anfeca_scripts_*/scripts/anfeca_8090/servidor && MANIFIESTO=/var/backups/anfeca8090/10_2_<fecha>/origen_archivos_privados.sha256 RED_PERMITIDA=<red> sudo -E bash 10_3_crear_ambiente.sh --ejecutar
```

El paso 8 del bloque comprueba:
- `/login` → 200 y `/.env` → 403 o 404;
- verificador **oficial** con código 2 y las 17 diferencias documentadas;
- verificador **físico** con código 0;
- variables propias en el `.env`.

## Bloque 4 (opcional) · Catálogo SEPOMEX en la copia 8090

Sin este bloque, la consulta por código postal de 8090 no encuentra datos y el registro no puede completarse. La copia
hereda las 17 diferencias, así que el bloque exige que la persona responsable **apruebe por escrito** la lista exacta.
La lista para revisar es `docs/anfeca/evidencias_fase10/diferencias_documentadas_17.txt`. Aprobarla permite cargar el
catálogo en la copia; **no** autoriza las ampliaciones como modelo.

```bash
cd ~/anfeca_scripts_*/scripts/anfeca_8090/servidor && CONFIRMAR=si RESPALDO=/var/backups/anfeca8090/10_2_<fecha> DIFERENCIAS_AUTORIZADAS=<archivo aprobado> PAQUETE_SQL=/var/lib/anfeca8088/sepomex/SEPOMEX_ANFECA PGPORT=5488 bash 10_4_sepomex_8090.sh
```

## Bloque 5 · Cuentas ficticias de coordinación

```bash
cd ~/anfeca_scripts_*/scripts/anfeca_8090/servidor && CONFIRMAR=si ZONAS="6 7" sudo -E bash 10_6_cuentas_ficticias_8090.sh
```

Las contraseñas quedan en `/root/anfeca8090_cuentas_ficticias.txt` (0600). Si falta un rol de coordinación en la
copia, el bloque se detiene: agregar filas al catálogo `rol` requiere autorización.

## Bloque 6 · Validación desde navegador

Siga `GUIA_PRUEBAS_NAVEGADOR_8090.md`, con solicitantes ficticios creados desde cero.

**Opcional, batería automática:** usa una base de **prueba** nueva en el mismo clúster y una copia servida solo en
`127.0.0.1:8189`. Nunca usa `certificacion_anfeca_8090`.

```bash
cd ~/anfeca_scripts_*/scripts/anfeca_8088/servidor/fase9 && PARTE=B PREPARACION=/var/www/ANFECA_8090 PRUEBAS=/home/servidorweb/anfeca_8090_pruebas BD_PRUEBAS=certificacion_anfeca_pruebas_8090 ROL_APP=anfeca_8090 sudo -E bash 07_pruebas.sh
```

## Bloque 7 · Actualizaciones posteriores del código

Por omisión, el bloque simula. Con `--ejecutar` actualiza el código. Si una comprobación falla, vuelve solo al commit
anterior. `--volver` deshace la última actualización.

```bash
cd /var/www/ANFECA_8090/scripts/anfeca_8090/servidor && sudo -E bash 10_5_actualizar_8090.sh
```

## Evidencia a devolver

Envíe:
- `~/fase10_1_resultados.tgz` y `~/fase10_9_frontend_<fecha>.tgz`;
- `~/diagnostico_catalogos_<fecha>.txt`;
- el registro del bloque 2 (`registro.log`);
- la salida del bloque 3 con `--ejecutar`;
- las capturas de la guía de navegador.

No envíe `.env`, contraseñas, respaldos ni datos personales.

Reversión: `PROCEDIMIENTO_REVERSION_8090.md`.
