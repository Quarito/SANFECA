# ANFECA · Entrega final del módulo solicitante (`ANFECA_ENTREGA_FINAL_V2.tar.gz`)

Un solo archivo con una sola versión del sistema: OBS-001 a OBS-024 (entrega `3480c68`, probada en el servidor institucional de pruebas) más **OBS-025 a OBS-028** (institución en tres columnas, compactación integral, convocatorias desde PostgreSQL y nombres propios). Tiene dos modalidades independientes:

> **Antes de la modalidad 1 (OBS-027):** desde esta versión, iniciar una solicitud exige una convocatoria con periodo de registro vigente según `convocatoria.conv_fecha_inicio_registro` y `conv_fecha_fin_registro` (fecha del servidor en `America/Mexico_City`). En la copia de laboratorio las convocatorias 1–3 registran del 01/01/2027 al 31/12/2027 (**futuras**). Ejecute el diagnóstico de convocatorias (abajo) y confirme las fechas con la ANFECA: si son futuras, tras actualizar no se podrán iniciar solicitudes nuevas (las enviadas y sus acuses no se afectan). Ver `docs/MATRIZ_CONVOCATORIAS_OBS_027.md`.

- **Modalidad 1:** actualización incremental de 8090 (no reinstala).
- **Modalidad 2:** instalación completa en un servidor nuevo, sin Internet.

El mecanismo es el mismo con el que se instaló 8090: bundle Git, `vendor/` y `public/build/` incluidos, SEPOMEX y huellas SHA-256.

| Carpeta | Contenido |
|---|---|
| `aplicacion/` | `repositorio.bundle` (historia y commit verificables) y `dependencias.tar.gz` (`vendor/` sin dependencias de desarrollo, compatible con PHP ≥ 8.4.1, y `public/build/` de Vite sin fuentes remotas) |
| `actualizacion_8090/` | Parche de archivos OBS-025 a OBS-028 sobre `3480c68`, con huellas de predecesores, respaldo, reversión y diagnóstico de solo lectura |
| `datos/` | `sepomex_sql.tar.gz`: catálogo postal completo (32 entidades, 2,478 municipios, 158,507 colonias), datos públicos |
| `scripts/` | `00_diagnostico`, `01_actualizar_8090`, `02_exportar_referencia`, `03_instalar_nuevo`, `04_verificar`, `05_revertir_instalacion`, `06_historico`, plantillas e `instalacion.conf.ejemplo` |
| `docs/` | Procedimientos, matriz de cumplimiento, manual del solicitante, resultados de pruebas |

No contiene `.env`, contraseñas, APP_KEY, sesiones, expedientes, el histórico real ni datos personales. Los datos institucionales con información personal (el histórico) y la base de referencia de catálogos se generan en el servidor institucional con los scripts del paquete y viajan por separado, por el canal institucional.

---

## Comandos en Windows PowerShell (equipo con Internet)

Descargue `ANFECA_ENTREGA_FINAL_V2.tar.gz` y `ANFECA_ENTREGA_FINAL_V2.tar.gz.sha256`, y verifique la huella:

```powershell
Get-FileHash .\ANFECA_ENTREGA_FINAL_V2.tar.gz -Algorithm SHA256
```

Transfiera los archivos al servidor (sustituya el usuario y la IP de cada servidor):

```powershell
scp .\ANFECA_ENTREGA_FINAL_V2.tar.gz .\ANFECA_ENTREGA_FINAL_V2.tar.gz.sha256 servidorweb@192.168.7.130:~/anfeca_paquetes/
```

Conéctese por SSH:

```powershell
ssh servidorweb@192.168.7.130
```

## Comandos en AlmaLinux

### Verificación y extracción (cualquier servidor)

```bash
cd ~/anfeca_paquetes && sha256sum -c ANFECA_ENTREGA_FINAL_V2.tar.gz.sha256 && tar -xzf ANFECA_ENTREGA_FINAL_V2.tar.gz && cd ANFECA_ENTREGA_FINAL_V2 && sha256sum --strict -c SHA256SUMS | tail -1 && cat manifiesto.txt
```

### Modalidad 1 · Actualización de 8090 (comando único)

```bash
sudo bash scripts/00_diagnostico.sh 8090 && sudo bash scripts/01_actualizar_8090.sh --ejecutar && sudo bash scripts/04_verificar.sh 8090
```

- El primer paso diagnostica en solo lectura.
- El segundo simula y luego aplica. Antes de aplicar respalda en `/var/backups/anfeca8090/parche_obs_025_028_<fecha>`.
  - Verifica la huella de cada archivo de `3480c68` y se detiene sin cambiar nada si alguno difiere.
  - Al terminar informa la situación de cada convocatoria (vigente, futura, vencida…).
  - Revierte solo si una comprobación falla.
- El tercero verifica servicios, HTTP, base, catálogos, histórico, PDF y Vite.

No toca PostgreSQL, `.env` ni APP_KEY. No recarga SEPOMEX ni el histórico. Conserva solicitudes, folios, usuarios, documentos, acuses y convocatorias.

Diagnóstico de convocatorias (solo lectura, **ejecutar antes de actualizar**):

```bash
sudo -u postgres psql -h /run/anfeca-pg8088 -p 5488 -d certificacion_anfeca_8090 -f actualizacion_8090/diagnostico_convocatorias.sql
```

Reversión de 8090:

```bash
sudo bash "$(cat /var/backups/anfeca8090/ultimo_parche_obs_025_028.txt)/revertir_parche.sh" --ejecutar
```

### Modalidad 2 · Servidor nuevo (pruebas institucionales o producción)

**A. En 8090, solo lectura: exportar la referencia y el histórico.** Primero la referencia: estructura física y catálogos institucionales, sin datos personales.

```bash
sudo bash scripts/02_exportar_referencia.sh
```

Después el histórico (8,544 registros). Esta exportación es protegida porque contiene datos personales:

```bash
sudo bash scripts/06_historico.sh exportar
```

Transfiera ambos directorios al servidor nuevo por SCP entre servidores institucionales; nunca por GitHub ni por correo. Sustituya las fechas y el destino:

```bash
sudo tar -C /var/backups -czf /root/anfeca_datos.tar.gz anfeca_referencia/referencia_<fecha> anfeca_historico/exportacion_<fecha> && sudo scp /root/anfeca_datos.tar.gz root@<servidor_nuevo>:/root/
```

**B. En el servidor nuevo.**

1. Parámetros. Cada valor es distinto de 8090: ruta, puerto, base, roles, servicio PHP-FPM, dominio, APP_URL, sesiones y correo.

   ```bash
   sudo install -m 600 scripts/instalacion.conf.ejemplo /root/anfeca.conf && sudo vi /root/anfeca.conf
   ```

2. Datos transferidos:

   ```bash
   sudo tar -C /var/backups -xzf /root/anfeca_datos.tar.gz
   ```

3. Diagnóstico previo, de solo lectura. Si falta una dependencia indispensable, se detiene con un informe:

   ```bash
   sudo CONF=/root/anfeca.conf bash scripts/00_diagnostico.sh
   ```

4. Instalación offline. Sin `--ejecutar` simula; con `--ejecutar` instala y pide la contraseña nueva del rol de la aplicación.

   ```bash
   sudo CONF=/root/anfeca.conf REFERENCIA=/var/backups/anfeca_referencia/referencia_<fecha> bash scripts/03_instalar_nuevo.sh
   ```

   ```bash
   sudo CONF=/root/anfeca.conf REFERENCIA=/var/backups/anfeca_referencia/referencia_<fecha> bash scripts/03_instalar_nuevo.sh --ejecutar
   ```

5. Carga del histórico institucional y su verificación. La importación es idempotente; la verificación exige coincidencia exacta.

   ```bash
   sudo CONF=/root/anfeca.conf bash scripts/06_historico.sh importar /var/backups/anfeca_historico/exportacion_<fecha>
   ```

   ```bash
   sudo CONF=/root/anfeca.conf bash scripts/06_historico.sh verificar /var/backups/anfeca_historico/exportacion_<fecha>
   ```

6. Verificación final:

   ```bash
   sudo CONF=/root/anfeca.conf bash scripts/04_verificar.sh
   ```

**Qué hace `03_instalar_nuevo.sh`:**

- crea la base con un propietario sin login y un rol operativo de mínimo privilegio, igual que 8090;
- restaura la referencia y comprueba 37 tablas, 185 atributos, 37 PK, 37 FK, 37 secuencias, 97 índices y las huellas de cada catálogo;
- verifica SEPOMEX completo;
- instala el código desde el bundle, con `vendor/` y `public/build/`;
- crea un `.env` y una APP_KEY propios;
- configura permisos y SELinux, y crea un PHP-FPM y un VirtualHost propios.

No toca otros sitios, bases, roles ni servicios, y se detiene si alguno ya existe. No ejecuta migraciones, seeders, `ALTER TABLE` ni `anfeca:catalogos`.

**Reversión.** De la instalación nueva (conserva un volcado previo y el registro):

```bash
sudo REGISTRO=/var/backups/anfeca_instalaciones/instalacion_<instancia>_<fecha> bash scripts/05_revertir_instalacion.sh --ejecutar
```

Del histórico:

```bash
sudo CONF=/root/anfeca.conf bash scripts/06_historico.sh revertir /var/backups/anfeca_historico/exportacion_<fecha> <respaldo_de_esa_carga>
```

### Producción (solo con autorización institucional)

1. Use el mismo `ANFECA_ENTREGA_FINAL_V2.tar.gz` (mismo SHA-256) que se validó en el servidor de pruebas.
2. En `/root/anfeca.conf` configure:
   - `APP_URL=https://<dominio>`; la cookie segura se activa sola;
   - `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT` y `MAIL_FROM_ADDRESS` institucionales.
3. Después de instalar, capture `MAIL_USERNAME` y `MAIL_PASSWORD` en `<APP>/.env`, en el servidor, y ejecute:

   ```bash
   sudo -u apache php <APP>/artisan config:cache
   ```

4. `04_verificar.sh` debe mostrar:
   - `APP_DEBUG=false`;
   - personas, usuarios y solicitudes en 0;
   - el histórico con 8,544 registros.
5. HTTPS lo termina el Apache o el proxy institucional. Compruebe el certificado antes de habilitar el acceso.
6. No cree cuentas de prueba en producción. Habilite la red (`RED_PERMITIDA`/`ESCUCHA_IP`) solo con autorización.
