# Archivos modificados · entrega de instalación desde cero

Base: `e41c1a3` (entrega definitiva anterior). Commit entregado: ver `manifiesto.txt` del paquete y el informe de entrega.

| Estado | Archivo | Propósito |
|---|---|---|
| Modificado | `app/Services/Anfeca/TextoCompromiso.php` | AUD-003: fecha límite fija 26/02/2027 |
| Modificado | `config/anfeca_8088.php` | Sin variable de fecha; nulabilidad estricta del modelo |
| Modificado | `docs/anfeca/AUD_003_010_ANALISIS.md` | Documentación |
| Modificado | `docs/anfeca/DICTAMEN_LIBERACION_ANFECA.md` | Documentación |
| Modificado | `docs/anfeca/ESTADO_H023_H027.md` | Documentación |
| Modificado | `docs/anfeca/LEEME_SISTEMA_FINAL.md` | Documentación |
| Modificado | `docs/anfeca/MANUAL_TECNICO_ANFECA.md` | Documentación |
| Modificado | `docs/anfeca/MATRIZ_OBSERVACIONES_ANFECA.md` | Documentación |
| Modificado | `scripts/anfeca_8088/pruebas/prueba_aud_003_010.py` | Prueba: base de laboratorio confirmada explícitamente |
| Modificado | `scripts/anfeca_8088/pruebas/prueba_h013_h019.py` | Prueba: base de laboratorio confirmada explícitamente |
| Modificado | `scripts/anfeca_8088/pruebas/prueba_h020.py` | Prueba: base de laboratorio confirmada explícitamente |
| Modificado | `scripts/anfeca_8088/pruebas/prueba_h023_h027.py` | Prueba: base de laboratorio confirmada explícitamente |
| Modificado | `scripts/anfeca_8088/pruebas/prueba_h023_h027_navegador.py` | Prueba: base de laboratorio confirmada explícitamente |
| Modificado | `scripts/anfeca_8088/pruebas/prueba_recuperacion_seguridad.py` | Espera el correo diferido (PHP-FPM) |
| Modificado | `scripts/anfeca_entrega/crear_sistema_final.sh` | Constructor del paquete: lista explícita, revisión recursiva, inventario |
| Nuevo | `scripts/anfeca_entrega/desinstalar_anfeca.sh` | Recuperación ante instalación fallida |
| Nuevo | `scripts/anfeca_entrega/env.produccion.ejemplo` | Plantilla de .env de producción (sin secretos) |
| Nuevo | `scripts/anfeca_entrega/instalacion_anfeca.conf.ejemplo` | Parámetros de instalación |
| Nuevo | `scripts/anfeca_entrega/instalar_anfeca.sh` | Instalador desde cero (verificar, instalar, publicar) |
| Nuevo | `scripts/anfeca_entrega/plantillas/apache-vhost.conf` | VirtualHost propio |
| Nuevo | `scripts/anfeca_entrega/plantillas/php-fpm-pool.conf` | Pool PHP-FPM propio con límites de carga |
| Nuevo | `scripts/anfeca_entrega/sql/permisos_minimos_rol_operativo.sql` | Privilegios mínimos (ejecución manual) |
| Modificado | `scripts/anfeca_entrega/verificar_compatibilidad_8095.php` | Aclara que AppServiceProvider.php se actualiza a propósito |
| Nuevo | `scripts/anfeca_entrega/verificar_instalacion.php` | Verificador de base, catálogos y privilegios efectivos |
| Nuevo | `docs/anfeca/ARCHIVOS_MODIFICADOS.md` | Documentación |
| Nuevo | `docs/anfeca/MANUAL_INSTALACION_DESDE_CERO.md` | Documentación |
| Nuevo | `docs/anfeca/MATRIZ_PANTALLA_TABLA_CAMPO.md` | Documentación |
| Nuevo | `docs/anfeca/POSTGRESQL_PRIVILEGIOS.md` | Documentación |
| Nuevo | `docs/anfeca/REQUISITOS_INFRAESTRUCTURA.md` | Documentación |
| Nuevo | `docs/anfeca/RESPALDO_RECUPERACION.md` | Documentación |

Código de la aplicación modificado: solo `TextoCompromiso.php` y `config/anfeca_8088.php`. Sin cambios de estructura, migraciones, seeders ni datos.
