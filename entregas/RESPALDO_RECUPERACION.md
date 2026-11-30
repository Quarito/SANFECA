# Respaldo y recuperación · ANFECA, módulo solicitante

## Qué se respalda y quién lo hace

| Elemento | Ubicación | Responsable | Frecuencia sugerida |
|---|---|---|---|
| Base `certificacion_anfeca` | PostgreSQL | Administrador de PostgreSQL (`pg_dump -Fc`, procedimiento institucional) | Diaria, y antes de cada cambio |
| Expedientes PDF | `APP_DIR/storage/app/private/anfeca/expedientes` | Administrador del servidor | Diaria, junto con la base (deben ser coherentes) |
| `.env` (contiene `APP_KEY` y credenciales) | `APP_DIR/.env` | Administrador del servidor | Tras cada cambio; resguardo cifrado y separado |
| VirtualHost y pool | `/etc/httpd/conf.d/anfeca.conf`, `/etc/php-fpm.d/anfeca.conf` | Administrador del servidor | Tras cada cambio |
| Aplicación | `APP_DIR`, reproducible desde `ANFECA_SISTEMA_FINAL.tar.gz` | — | Con cada versión |

`APP_KEY` cifra las sesiones y firma los enlaces de recuperación. Si se pierde:
- se invalidan las sesiones y los enlaces vigentes;
- los datos de la base no se pierden.

No la reutilice entre ambientes.

## Respaldo inicial (automático en la instalación)

`instalar_anfeca.sh --instalar` crea `RESPALDOS/respaldo_inicial_anfeca_<fecha>.tar.gz` (0600) con su `.sha256`.
- **Incluye** la aplicación, `.env`, el VirtualHost y el pool.
- **No incluye** datos de PostgreSQL, sesiones ni registros.

## Respaldo periódico de archivos (ejemplo)

```bash
sudo tar -C / -czf /root/anfeca_respaldos/expedientes_$(date +%F).tar.gz var/www/anfeca/storage/app/private/anfeca var/www/anfeca/.env
```

## Recuperación

1. **Instalación fallida:** `desinstalar_anfeca.sh CONF --ejecutar` (`MANUAL_INSTALACION_DESDE_CERO.md` §8).
   - Retira solo lo creado y mueve `APP_DIR` a `RESPALDOS`. No toca la base.
2. **Restaurar la aplicación:** extraiga el respaldo inicial o el periódico con `tar -C / -xzf …`, después de verificar su `.sha256`, y luego:
   ```bash
   sudo restorecon -R /var/www/anfeca
   ```
   ```bash
   sudo -u apache php artisan config:cache
   ```
   ```bash
   sudo systemctl reload php-fpm httpd
   ```
3. **Restaurar la base:** procedimiento institucional del administrador de PostgreSQL.
   - El paquete **nunca** restaura bases automáticamente.
   - Después, valide con `anfeca:verificar-esquema --referencia=fisica` y `verificar_instalacion.php`.
4. **Coherencia:** restaure la base y los expedientes **del mismo momento**. `solicitud_documento.sodo_url`, `pago.pago_url_comprobante` y `persona_estudio_profesional.pees_url_*` apuntan a archivos de `storage/app/private`.

## Modalidad secundaria: actualización de 8095 y 8090

Los procedimientos de `actualizacion/8095` y `actualizacion/8090` conservan su propio respaldo sellado y su reversión (`LEEME_SISTEMA_FINAL.md` §2–3). No forman parte de la instalación desde cero.
