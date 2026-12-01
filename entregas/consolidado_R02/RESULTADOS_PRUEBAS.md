# Resultados de pruebas · R02

**Entorno real de las pruebas:** PHP **8.3.6** (no 8.3.37 ni 8.5.12), PostgreSQL **16.15** (no 18.6), Laravel 13.42.0 con el `composer.lock` del maestro sin modificar, Vite 8.3.5. Base de laboratorio con el volcado institucional de 38 tablas y **datos ficticios** (`*@lab.invalid`); no se tocó ninguna solicitud real. Las filas de catálogo del laboratorio (documentos, estados, incisos) se cargaron conforme a `config/anfeca_8088.php`; **pueden diferir de 8097** (ver correspondencia PostgreSQL).
Tipos: **REAL** = ejecutada contra PostgreSQL por HTTP · **INSPECCIÓN** = lectura de código · **PENDIENTE**.

| # | Escenario | Tipo | Resultado |
|---|---|---|---|
| 1 | Primera vez incompleta | REAL | OK: carga incompleta, cédula «Pendiente de carga», seguimiento borrador/formación en proceso |
| 2 | Primera vez enviada | REAL | OK: carga completa, acuse disponible, sin revisión |
| 3 | Refrendo (inciso 14) con documento obligatorio pendiente | REAL | OK: «Pendiente de carga»; seguimiento 80 %, «adicionales» en proceso |
| 4 | Refrendo 14.1 con adicionales que no aplican | REAL | OK: probatorio «No aplica»; constancia cargada; carga completa |
| 5 | Refrendo enviado con acuse disponible | REAL | OK |
| 6 | Captura 100 % sin enviar | REAL | OK: `listo_para_envio`, 7/7, envío pendiente, acuse no disponible |
| 7 | Enviada sin revisión administrativa | REAL | OK: no aparece ningún estado de revisión |
| 8 | Documento obligatorio ausente (enviada) | REAL | OK: «Pendiente de carga» + aviso; seguimiento coincide; no se altera ningún registro |
| 9 | Documento no requerido ausente | REAL | OK: «No aplica» con motivo |
| 10 | Referencia existente, archivo no disponible | REAL | OK: «No disponible» (probatorio y cédula de formación), sin botón «Ver»; 404 al pedirlo |
| 11 / 12 | Expediente autorizado / no autorizado | REAL | OK: superusuario 200; solicitante 403 |
| 13 / 14 | Acuse autorizado / no autorizado | REAL | OK: 200 PDF; borrador 403, solicitante 403, coordinador sin privilegios 403, sin sesión 302 |
| 15 | Regresión del módulo de solicitantes | REAL (parcial) | Pantallas `/panel`, `/mis-datos`, `/registro/*` sin errores 5xx. **No se ejecutó el flujo completo de captura y envío**; el diff no toca archivos de solicitantes (INSPECCIÓN) |
| 16 | Generación y visualización del acuse | REAL | OK: PDF válido desde coordinación y desde el solicitante propietario; ajeno 404; sin enviar 404. Dompdf sin cambios; **no probado bajo PHP-FPM institucional** |
| 17 | Filtros de la bandeja | REAL | OK: 51/51 HTTP (`evidencias/pruebas_http_51_regresion.txt`) |
| 18 | Seguimiento | REAL | OK: servicio sobre PostgreSQL y detalle HTTP (enviada y sin enviar) |
| 19 | COORD-013…018 conservados | REAL (HTTP) | OK 51/51. Visual/Chromium de R01; **no repetido en R02** (solo cambió HTML de Blade) |
| 20 | Integridad de Vite | REAL | Recompilación desde el commit definitivo: salida **idéntica byte a byte** a R01; `manifest.json` sin `../` ni rutas absolutas; todos los archivos referenciados incluidos |

Adicionales: **homologación expediente = seguimiento** en los 7 escenarios (REAL); **reproducción del defecto** de R01 con refrendo 14.1 → «No cargado» (`evidencias/reproduccion_defecto_R01.txt`); `php -l` OK en los PHP; sin leyendas técnicas en expediente, bandeja, inicio, seguimiento e indicadores (REAL).

**Total R02:** 54 verificaciones OK / 0 fallas (`pruebas_r02.txt`) + 51 OK / 0 fallas (`pruebas_http_51_regresion.txt`).

**No ejecutado / pendiente:** PHP 8.3.37 y 8.5.12; PostgreSQL 18.6; 8097; datos reales (folio 2); Chromium sobre R02; flujo completo de solicitantes; PHPUnit (`tests/` y dev-dependencies no recibidos); PDF reales grandes en el visor. **Nada está «Validado en 8097».**

Nota de arnés: los scripts de laboratorio de R01 sufrían un error de interpolación (`$t»`) y compartían el estado de autenticación entre peticiones; se corrigieron en la rama (instancia nueva por petición). Los scripts no forman parte del TAR.
