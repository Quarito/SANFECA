# Despliegue del ambiente 8090 (rama `integracion/anfeca-8090-cierre`)

**Estado: preparado. No se ha ejecutado en el servidor** (esta sesión no tiene SSH). No se debe declarar instalado hasta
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

## 1 · Copia del candidato y diagnóstico consolidado (solo lectura)

```bash
R=$HOME/anfeca_trabajo/cierre-8090; [ -d "$R/.git" ] || git clone --branch integracion/anfeca-8090-cierre https://github.com/Quarito/SANFECA.git "$R"; git -C "$R" fetch origin integracion/anfeca-8090-cierre && git -C "$R" checkout -q --detach FETCH_HEAD && git -C "$R" log -1 --oneline && cd "$R" && sudo bash scripts/anfeca_8090/servidor/10_0_diagnostico_consolidado.sh
```

Revisa:
- el puerto 8090 y el directorio destino;
- que la base y los roles destino no existan;
- PHP CLI y PHP-FPM 8.5.12, Composer y extensiones;
- Apache, PostgreSQL, Node y Vite;
- SELinux, espacio y permisos;
- conteos de catálogos;
- cambios locales del frontend de 8086.

Envíe el archivo `~/diagnostico_8090_<fecha>.txt`.

**No continúe si:**
- la ruta, el puerto, la base o los roles ya existen;
- PHP no es 8.5.12;
- falta `pdo_pgsql`.

## 2 · Respaldo verificable y copia de estructura y catálogos

8088 solo se lee. Pide la contraseña nueva del rol `anfeca_8090` (no se muestra ni se guarda en Git).

```bash
cd $HOME/anfeca_trabajo/cierre-8090 && sudo env CONFIRMAR=si bash scripts/anfeca_8090/servidor/10_2_respaldo_copia.sh && export RESPALDO_8090=$(sudo ls -1dt /var/backups/anfeca8090/10_2_* | head -1) && echo "RESPALDO_8090=$RESPALDO_8090"
```

El bloque toma volcado y huellas de la misma instantánea, restaura con el propietario sin login y compara DDL, filas y
secuencias. Comprueba la estructura: 37 tablas, 185 atributos, 37 PK, 37 FK, 97 índices y 37 secuencias. Ante cualquier
diferencia se detiene y el rol queda sin login.

## 3 · Simulación de la instalación (no ejecuta nada)

```bash
cd $HOME/anfeca_trabajo/cierre-8090 && sudo env REPO="$PWD" COMMIT_8090="$(git rev-parse HEAD)" RESPALDO_8090="$RESPALDO_8090" bash scripts/anfeca_8090/servidor/10_3_crear_ambiente.sh
```

## 4 · Instalación, verificación y perfiles ficticios

Ejecútelo después de revisar la simulación. Pide la contraseña del rol definida en el paso 2.

```bash
cd $HOME/anfeca_trabajo/cierre-8090 && sudo env REPO="$PWD" COMMIT_8090="$(git rev-parse HEAD)" RESPALDO_8090="$RESPALDO_8090" bash scripts/anfeca_8090/servidor/10_3_crear_ambiente.sh --ejecutar && sudo bash scripts/anfeca_8090/servidor/10_5_verificar_ambiente.sh && sudo env CONFIRMAR_PERFILES_8090=si RESPALDO_8090="$RESPALDO_8090" bash scripts/anfeca_8090/servidor/10_4_perfiles_ficticios.sh
```

- **10.3** compila con Composer (`--no-dev`) y Vite; la compilación necesita salida a packagist, npm y fonts.bunny.net.
  Después configura permisos y SELinux y comprueba la estructura física exacta antes de iniciar el servicio.
- **10.5** comprueba:
  - la configuración efectiva (`production`, 120 min, cookie, caché, `pgsql` en 5488);
  - los permisos del rol;
  - que solo escucha en `127.0.0.1:8090`;
  - la cookie propia y que `.env` esté protegido.
- **10.4** crea los perfiles ficticios:
  - coordinación nacional, zona 6 y zona 7;
  - antecedentes de refrendo para tres solicitantes: uno con un certificado, otro con dos certificados (ANFECA y
    CACECA) y otro del artículo 14.

  Primera vez y posgrado se registran desde cero en el navegador. Las contraseñas quedan en
  `$RESPALDO_8090/coordinacion-ficticia.tsv` (privado, fuera de Git). El bloque se detiene si el destino ya tiene
  personas, usuarios, solicitudes o históricos.

## 5 · Acceso desde el navegador (túnel SSH autorizado)

En el equipo de quien prueba:

```bash
ssh -N -L 8090:127.0.0.1:8090 servidorweb@192.168.7.130
```

**URL del ambiente: http://127.0.0.1:8090/login** (solo a través del túnel). Casos y resultados esperados en
`MATRIZ_MANUAL_8090.md`.

## 6 · Actualizar el código del 8090 instalado

Simula por omisión. Con `--ejecutar` se aplica; si una comprobación falla, vuelve solo al commit anterior.

```bash
cd /var/www/ANFECA_8090 && sudo env RAMA=integracion/anfeca-8090-cierre bash scripts/anfeca_8090/servidor/10_11_actualizar_8090.sh
```

## Limitación del modelo vigente (bloqueo esperado)

El modelo vigente no conserva el código postal, la colonia ni el municipio del domicilio. Con `APP_ENV=production`, el
bloqueo de Work impide autorizar los datos personales y enviar trámites (D01 de la matriz). En 8090 se puede probar:
- login, registro, recuperación de contraseña, panel, Mis datos y la búsqueda SEPOMEX;
- control de sesión;
- coordinación nacional y regional (dashboard, bandeja y seguimiento).

Certificación, refrendo, formación, documentos, compromiso, envío y acuse dependen de esa autorización. Se prueban en el
laboratorio aislado (`APP_ENV=testing`, nunca en el candidato institucional). Además, la búsqueda por código postal
solo devuelve resultados si la copia tiene el catálogo SEPOMEX: el conteo de `colonia` aparece en el diagnóstico del
paso 1.

Reversión: `PROCEDIMIENTO_REVERSION_8090.md`.
