# Despliegue del ambiente 8090 (rama `integracion/anfeca-8090-cierre`)

**Estado: preparado y ensayado en laboratorio (paquete verificado). No se ha ejecutado en el servidor** (esta sesión no
tiene SSH). No se debe declarar instalado hasta
que el bloque 4 termine con «8090 local: login disponible, cookie independiente y .env protegido».

Los scripts de servidor son los de ChatGPT Work: 10_1, 10_2, 10_3, 10_4 (perfiles) y 10_5 (verificación). Claude agrega:
- 10_0: diagnóstico consolidado, que ejecuta 10_1 y suma lo que faltaba;
- 10_9: frontend de 8086;
- 10_10: reversión;
- 10_11: actualizaciones posteriores.

| Elemento | Valor |
|---|---|
| Directorio | `/var/www/ANFECA_8090` |
| Apache | VirtualHost propio, **solo `127.0.0.1:8090`**, `Require local`, sin reglas de firewall |
| PHP-FPM | `php-fpm-anfeca8090` (8.5.12), socket propio |
| PostgreSQL | `:5488`, base `certificacion_anfeca_8090` |
| Roles | Operativo `anfeca_8090` (mínimo privilegio: solo lectura de catálogos, sin DDL); propietario `anfeca_8090_propietario` (sin login) |
| Copia de datos | Estructura y catálogos (modo `catalogos`): **sin personas, solicitudes ni expedientes** |
| Configuración | `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` propia, cookie `anfeca_8090_session`, sesiones en archivos (120 min, aviso de 15 s, margen de 5 s), caché con prefijo `anfeca_8090` |
| Correo | `MAIL_MAILER=log` en `storage/logs/correo_pruebas.log` (0600): no se envía correo real |

Todos los comandos se ejecutan en VS Code SSH. Los que escriben se detienen ante cualquier condición inesperada.

## 0 · Transferencia del paquete (sin conexión a GitHub)

El servidor y el equipo Windows no alcanzan GitHub. El candidato viaja como **un archivo** `ANFECA_8090_<id>.tar` con su
`.sha256`, generado con `scripts/anfeca_8090/paquete/crear_paquete_8090.sh`. Contiene:
- `repositorio.bundle`: Git con la historia y el commit exacto;
- `dependencias.tar.gz`: `vendor/` de Composer `--no-dev` con PHP 8.5.12, y `public/build/` compilado con Vite;
- `manifiesto.txt`: commit, rama, versiones y huellas;
- `SHA256SUMS`.

No incluye `.env`, credenciales, respaldos ni datos. En el servidor no se ejecutan Composer, npm ni Vite, y no se
modifican DNS, firewall ni red.

Desde PowerShell en Windows (sustituya `<id>`):

```bash
scp ANFECA_8090_<id>.tar ANFECA_8090_<id>.tar.sha256 servidorweb@192.168.7.130:~/anfeca_paquetes/
```

## 1 · Verificación del paquete, copia de trabajo y diagnóstico consolidado (solo lectura)

```bash
P=ANFECA_8090_<id>; mkdir -p ~/anfeca_paquetes && cd ~/anfeca_paquetes && sha256sum -c $P.tar.sha256 && tar -xf $P.tar && cd $P && sha256sum --strict -c SHA256SUMS && export PAQUETE_8090=$PWD COMMIT_8090=$(sed -n 's/^commit=//p' manifiesto.txt) && R=$HOME/anfeca_trabajo/cierre-8090-${COMMIT_8090:0:12} && git clone -q --branch integracion/anfeca-8090-cierre repositorio.bundle "$R" && git -C "$R" checkout -q --detach "$COMMIT_8090" && git -C "$R" remote set-url origin https://github.com/Quarito/SANFECA.git && cd "$R" && git log -1 --oneline && sudo bash scripts/anfeca_8090/servidor/10_0_diagnostico_consolidado.sh
```

Revisa:
- el puerto 8090 y el directorio destino;
- que la base y los roles destino no existan;
- PHP CLI y PHP-FPM 8.5.12 y las extensiones;
- Apache, PostgreSQL y SELinux;
- espacio y permisos;
- conteos de catálogos (incluido `colonia`);
- cambios locales del frontend de 8086.

Envíe el archivo `~/diagnostico_8090_<fecha>.txt`.

**No continúe si:**
- la ruta, el puerto, la base o los roles ya existen;
- PHP no es 8.5.12;
- falta `pdo_pgsql`.

Las variables `PAQUETE_8090` y `COMMIT_8090` quedan definidas en esta terminal; los pasos siguientes las usan.

## 2 · Respaldo verificable y copia de estructura y catálogos

8088 solo se lee. Pide la contraseña nueva del rol `anfeca_8090` (no se muestra ni se guarda en Git).

```bash
cd "$R" && sudo env CONFIRMAR=si bash scripts/anfeca_8090/servidor/10_2_respaldo_copia.sh && export RESPALDO_8090=$(sudo ls -1dt /var/backups/anfeca8090/10_2_* | head -1) && echo "RESPALDO_8090=$RESPALDO_8090"
```

El bloque toma volcado y huellas de la misma instantánea, restaura con el propietario sin login y compara DDL, filas y
secuencias. Comprueba la estructura: 37 tablas, 185 atributos, 37 PK, 37 FK, 97 índices y 37 secuencias. No copia
personas, solicitudes ni expedientes. Ante cualquier diferencia se detiene y el rol queda sin login.

## 3 · Simulación de la instalación (no ejecuta nada)

```bash
cd "$R" && sudo env REPO="$PWD" COMMIT_8090="$COMMIT_8090" PAQUETE_8090="$PAQUETE_8090" RESPALDO_8090="$RESPALDO_8090" bash scripts/anfeca_8090/servidor/10_3_crear_ambiente.sh
```

## 4 · Instalación, verificación y perfiles ficticios

Ejecútelo después de revisar la simulación. Pide la contraseña del rol definida en el paso 2.

```bash
cd "$R" && sudo env REPO="$PWD" COMMIT_8090="$COMMIT_8090" PAQUETE_8090="$PAQUETE_8090" RESPALDO_8090="$RESPALDO_8090" bash scripts/anfeca_8090/servidor/10_3_crear_ambiente.sh --ejecutar && sudo bash scripts/anfeca_8090/servidor/10_5_verificar_ambiente.sh && sudo env CONFIRMAR_PERFILES_8090=si RESPALDO_8090="$RESPALDO_8090" bash scripts/anfeca_8090/servidor/10_4_perfiles_ficticios.sh
```

- **10.3 con `PAQUETE_8090`:**
  - verifica las huellas del paquete, que el commit coincida con el manifiesto y el bundle;
  - clona desde el bundle y deja `origin` apuntando a GitHub solo como trazabilidad;
  - extrae `vendor/` y `public/build/` y comprueba las huellas del manifiesto de Vite y de `composer.lock`;
  - configura permisos y SELinux, y comprueba la estructura física exacta antes de iniciar el servicio.
- **10.5** comprueba:
  - la configuración efectiva (`production`, 120 min, cookie, caché, `pgsql` en 5488);
  - los permisos del rol;
  - que solo escucha en `127.0.0.1:8090`;
  - la cookie propia y que `.env` esté protegido.
- **10.4** crea los perfiles ficticios:
  - coordinación nacional, zona 6 y zona 7;
  - antecedentes de refrendo: un certificado, dos certificados ANFECA de áreas distintas y artículo 14 (`hice_tipo` «Certificación», OBS-017).

  Primera vez y posgrado se registran desde cero. Las contraseñas quedan en `$RESPALDO_8090/coordinacion-ficticia.tsv`
  (privado, fuera de Git).

## 5 · Acceso desde el navegador (túnel SSH autorizado)

En el equipo de quien prueba:

```bash
ssh -N -L 8090:127.0.0.1:8090 servidorweb@192.168.7.130
```

**URL del ambiente: http://127.0.0.1:8090/login** (solo a través del túnel). Casos y resultados esperados en
`MATRIZ_MANUAL_8090.md`.

## 6 · Actualizar el código del 8090 instalado con un paquete nuevo

Transfiera y verifique el paquete nuevo como en los pasos 0 y 1, hasta `export PAQUETE_8090`. El bloque simula por
omisión; con `--ejecutar` aplica el cambio y, si una comprobación falla, vuelve solo al commit anterior.

```bash
cd /var/www/ANFECA_8090 && sudo env PAQUETE_8090="$PAQUETE_8090" bash scripts/anfeca_8090/servidor/10_11_actualizar_8090.sh
```

## Domicilio y SEPOMEX en 8090

La consulta por código postal lee `colonia` → `alcaldia_municipio` → `entidad_federativa` de la copia. Si el diagnóstico
del paso 1 muestra `colonia` en 0, cargue el catálogo con el paquete SQL ya validado de la Fase 9. El bloque:
- solo inserta lo faltante, en una transacción, como el propietario sin login;
- comprueba la estructura 37/185/37/37/37/97 antes y después;
- hace un respaldo previo;
- se puede repetir sin duplicar.

El paquete de instalación trae el SQL postal en `sepomex_sql.tar.gz`:

```bash
cd "$R" && sudo install -d -m 700 /var/lib/anfeca8090 && sudo tar -xzf "$PAQUETE_8090/sepomex_sql.tar.gz" -C /var/lib/anfeca8090 && sudo env CONFIRMAR_SEPOMEX_8090=si PAQUETE_SQL=/var/lib/anfeca8090/SEPOMEX_ANFECA bash scripts/anfeca_8090/servidor/10_7_sepomex_8090.sh
```

La autorización de datos y el envío **no dependen de `APP_ENV`**:
- CP, colonia y municipio son obligatorios y se validan contra el catálogo en el servidor;
- se guardan calle, números y entidad.

**Limitación real del modelo:** el CP, la colonia y el municipio no se conservan después de guardar. Mis datos los pide
de nuevo al modificar.

Reversión: `PROCEDIMIENTO_REVERSION_8090.md`.

## Histórico de certificados obligatorio para el cierre

Después de preparar la base y SEPOMEX, use el [procedimiento OBS-016](OBS_016_HISTORICO_INSTITUCIONAL.md) para exportar, transferir por el canal institucional, importar y verificar el histórico. Un 8090 existente recibe este procedimiento independiente. El cierre requiere un histórico no vacío, coincidencia íntegra con la exportación autorizada y el código de vinculación OBS-015. El respaldo de solicitudes y catálogos sigue su procedimiento propio.

## Parche incremental OBS-017 a OBS-024

Después del parche OBS-001 a OBS-016 de Work, aplique el [parche OBS-017 a OBS-024](OBS_017_024_PARCHE_SOLICITANTE.md) con su comando único. Consolida la corrección local de `HistoricoCertificados.php`, no reinstala 8090 y no modifica PostgreSQL.
