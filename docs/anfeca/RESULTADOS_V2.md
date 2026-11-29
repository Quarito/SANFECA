# ANFECA · Resultados de pruebas · Entrega V2 (OBS-025 a OBS-028)

Laboratorio aislado: PHP 8.5.12, PostgreSQL 18.6 con el modelo físico de 37 tablas, Chromium (Playwright), datos ficticios. La copia de prueba
se sirvió en `APP_ENV=production` con `APP_DEBUG=false`. El código probado es idéntico al del commit de la entrega en `app/`, `config/`,
`database/`, `resources/`, `routes/` y `public/` (verificado con `diff`). PHP 8.4.27 del servidor institucional no estuvo disponible.

## Batería integral (`07_pruebas.sh`, parte B)

| Grupo | Contenido | Resultado |
|---|---|---|
| 0 | Esquema físico frente a la referencia (37 tablas, 185 atributos, 37 FK, 97 índices, 37 secuencias) | Sin diferencias |
| 1 | Flujo completo con estudios profesionales | 34/34 |
| 2 | Estudios profesionales en PostgreSQL | 15/15 |
| 3 | Domicilio y código postal (navegador) | 12/12 |
| 4 | Sesiones (servidor) | 22/22 |
| 5 | Sesiones (navegador) | 13/13 |
| 6 | Recuperación de contraseña: concurrencia, caducidad, enumeración, límites, registros | 10/10 |
| 7 | Pantallas desde navegador (solicitante y coordinación, 1366/768/390 px) | 29/29 |
| 8 | OBS-017 a OBS-024 (regresión) | 95/95 |
| 9 | OBS-027 (30 casos) y OBS-028 (8 casos) | 38/38 |
| **Total** | | **268/268** |

## Pruebas complementarias

| Prueba | Resultado |
|---|---|
| `prueba_convocatorias_servicio.php` (fecha institucional, ambigüedad, sin regla, inconsistencia, tabla vacía; transacción revertida) | 9/9 |
| PostgreSQL no disponible: respuesta 500 sin SQLSTATE, excepción, puerto ni traza | Aprobada |
| OBS-025: 8 casos de institución de procedencia (incluido móvil 390 px) | 8/8 con capturas antes/después |
| OBS-026: 22 pantallas × 4 resoluciones (88 mediciones reales) | Ver `MATRIZ_VISUAL_OBS_026.md` |
| Recorridos del manual A, B, C (registro → acuse) | 48 capturas, 0 fallas |

## Ensayo del parche sobre la réplica de 8090 (3480c68)

| Paso | Resultado |
|---|---|
| Simulación: huellas de los 28 predecesores | Coinciden |
| Aplicación con falla de recarga de PHP-FPM (sin systemd en el laboratorio) | Reversión automática correcta |
| Aplicación (recarga simulada solo en laboratorio) | Correcta; informe de convocatorias: las tres **futuras** (2027) |
| Reversión | Correcta (`Convocatorias.php` retirado, `/login` 200) |
| Reaplicación | Correcta |

## Limitaciones

- SMTP institucional no verificado (los correos se escriben en un registro).
- PHP 8.4.27 no disponible; la sintaxis y `vendor/` son compatibles (`PHP_VERSION_ID >= 80401`).
- Sin pruebas en el servidor institucional: las ejecuta el responsable autorizado con los scripts del paquete.
