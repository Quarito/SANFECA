# Reversión del ambiente 8090

`scripts/anfeca_8090/servidor/10_10_revertir_8090.sh` deshace la instalación de 10.3 sin borrar nada definitivamente.
Solo actúa sobre objetos con nombre «8090»: no toca 8086, 8088, 8008 ni producción.

| Qué | Cómo |
|---|---|
| VirtualHost `anfeca-8090.conf` | Se mueve a `/var/backups/anfeca8090/retirado_<fecha>/`; `apachectl configtest` y recarga |
| PHP-FPM `php-fpm-anfeca8090` | Se detiene y deshabilita; su unidad y `/etc/anfeca8090` se mueven al mismo directorio |
| Firewall | En loopback (por omisión) no hay regla; si se usó `RED_PERMITIDA`, se retira la regla rica de 8090 |
| `/var/www/ANFECA_8090` | Se mueve (código, `.env`, almacenamiento de datos ficticios) |
| Base y roles (solo con `RETIRAR_BD=si`) | `pg_dump -Fc` con huella y comprobación de lectura; la base se **renombra** `…_retirada_<fecha>` con CONNECT revocado; `anfeca_8090` queda sin login. Sin DROP |

Primero simulación y después ejecución:

```bash
cd $HOME/anfeca_trabajo/cierre-8090 && sudo bash scripts/anfeca_8090/servidor/10_10_revertir_8090.sh
```

```bash
cd $HOME/anfeca_trabajo/cierre-8090 && sudo bash scripts/anfeca_8090/servidor/10_10_revertir_8090.sh --ejecutar
```

Para retirar también la base (opcional):

```bash
cd $HOME/anfeca_trabajo/cierre-8090 && sudo env RETIRAR_BD=si bash scripts/anfeca_8090/servidor/10_10_revertir_8090.sh --ejecutar
```

Para volver solo el **código** a la versión anterior, sin desinstalar:

```bash
cd /var/www/ANFECA_8090 && sudo bash scripts/anfeca_8090/servidor/10_11_actualizar_8090.sh --volver
```

El respaldo de 10.2 (`/var/backups/anfeca8090/10_2_<fecha>`) no se toca y permite reconstruir la copia.
