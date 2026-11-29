# Resultados · Parche incremental 8095 (3480c68 → 615af32)

Prueba realizada el 29/11/2026 en el laboratorio, **no en el servidor institucional**. Réplica de `/var/www/ANFECA_PRUEBAS` construida con el árbol exacto de 3480c68, su compilado Vite reproducido y los tres cambios locales de correo simulados. La base fue PostgreSQL 18.6 con 37 tablas, rol propietario sin login y rol operativo con los privilegios de 8090.

| # | Prueba | Resultado |
|---|---|---|
| 1 | El `manifest.json` de 3480c68 reproducido (mismo `package-lock.json`, `ANFECA_SIN_FUENTES_REMOTAS=1`) tiene la huella `83336fd03f53e6fd94e0b1b30c20c1eb11a4804ef7cd421ca0431ce33768f0ab` | Igual a la réplica |
| 2 | `verificar_compatibilidad_8095.php` con PHP 8.4.11 y 8.5.4 | «compatible», código 0 |
| 3 | `verificar_compatibilidad_8095.php` con la configuración en caché | Se detiene (BLOQUEA) |
| 4 | `verificar_catalogo_y_rol.php` (H-015, H-019) | Verificado |
| 5 | `actualizar_anfeca_pruebas.py simular` | 39 sustituciones previstas (35 de ejecución y 4 compilados), sin escrituras |
| 6 | Simulación con una modificación local en `routes/web.php` | «DETENIDO: Diferencia local inesperada» |
| 7 | `aplicar` | Respaldo sellado con SHA-256. Los 35 archivos coinciden con 615af32 y el `manifest.json` activo también. Los archivos quedan en 0644 con su dueño, sin temporales residuales |
| 8 | Correo local (`EnlaceRecuperacion.php`, `AppServiceProvider.php`, `config/mail.php`) | Huellas idénticas antes y después |
| 9 | `verificar_recursos.py` (HTTP 200, Content-Type y SHA-256, incluido PDF.js con su trabajador) | Correcto |
| 10 | Batería `prueba_h013_h019.py` contra 8095 parcheado (HTTP, PostgreSQL y Chromium) | **54/54** |
| 11 | `revertir` | Los 35 archivos y `manifest.json` vuelven a 3480c68; los nuevos se retiran; el correo local se conserva; `/login` responde 200 |

Sin `AppServiceProvider.php` de 615af32 (se conserva el local) la batería completa pasa. El registro *scoped* de `Convocatorias` es solo una optimización.

No se probó en el servidor institucional real, con Apache, PHP-FPM ni SELinux de AlmaLinux, porque el laboratorio no tiene acceso. Esa verificación corresponde a los pasos 3 a 6 del procedimiento.
