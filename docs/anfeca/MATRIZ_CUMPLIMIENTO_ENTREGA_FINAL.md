# Matriz de cumplimiento · ANFECA_ENTREGA_FINAL

Rama `integracion/anfeca-8090-obs-017-023`. Las pruebas son de **laboratorio**: PostgreSQL 18.6, PHP 8.5.12 y datos ficticios. Ninguna se ejecutó en el servidor real.

Siglas de la evidencia:

- **B:** batería integral 230/230 (`docs/resultados/0*.txt`). Grupos: 1 flujo completo, 2 estudios, 3 domicilio, 4–5 sesiones, 6 recuperación, 7 pantallas en navegador, 8 OBS.
- **R:** réplica `/var/www/ANFECA_8090` con la base `397772e` más la corrección local.
- **N:** instalación nueva de ensayo desde el TAR (`docs/resultados/ensayo_*.txt`).

## Observaciones OBS-001 a OBS-024

| OBS | Implementación | Prueba | Resultado |
|---|---|---|---|
| 001 Favicon/logotipo | Vistas del solicitante (Work) | B7 pantallas | Aprobada |
| 002 Domicilio con CP primero | `ActualizarDatos.vue`, `DatosPersonales` (Work) | B3 12/12 (orden OBS-002) | Aprobada |
| 003 Tipos de personal reales | `SeleccionCertificacionController` (Work) | B1 [6], B2 | Aprobada |
| 004 Solo ANFECA, convocatorias 1–3 de 2027 | `Catalogo::convocatoria` (Work) | B1, B8 | Aprobada |
| 005 Ficha institucional | `InstitucionProcedencia.vue` (Work, ajustada por OBS-020) | B1 [9], capturas | Aprobada |
| 006 Capitalización | `NombreParaMostrar` (Work) | B7 | Aprobada |
| 007 Académicos en `persona_estudio_profesional` | `FormacionPdm` (Work) | B1 [9], B2 | Aprobada |
| 008 Menú con verde persistente | `sidebar-certificacion` (Work) | B7 | Aprobada |
| 009 Confirmaciones de etapas anteriores | Controladores (Work) | B8 (OBS-019) | Aprobada |
| 010 Presentación de autorización | Vistas (Work) | B7 | Aprobada |
| 011 Visor local | `visor-solicitante.js` (Work) | B8 visor por inciso | Aprobada |
| 012 «Entregado» y `sodo_url` | `DocumentosPdm` (Work) | B1 [10], B8 | Aprobada |
| 013 Finalización | `RegistroCompletadoController` (Work) | B1 [13] | Aprobada |
| 014 Acuse | `acuse-recepcion.blade.php` (Work + OBS-023) | B1 [14], B8 acuse por inciso | Aprobada |
| 015 CURP o nombre completo | `HistoricoCertificados::identidadCoincide` (Work) | PHPUnit 8/8, B8 | Aprobada |
| 016 Carga del histórico | `scripts/historico` (Work), `06_historico.sh` | N: exportar, importar, verificar, idempotencia y bloqueo en 8090 | Aprobada en laboratorio |
| 017 Consolidación y corrección local | `HistoricoCertificados` (`whereIn` Certificación/Refrendo, ANFECA); parche que reconoce la corrección local | B8, R: simulación, aplicación, reversión, conflicto | Aprobada |
| 018 Área histórica bloqueada | `Catalogo::areaHistorica`, `SeleccionCertificacion.vue`, validación en el servidor | B8: área, manipulación, equivalencia, dos certificados, sin equivalencia | Aprobada |
| 019 Mensajes verdes | `DatoRefrendoController`, `DocumentoProbatorioController`; Certificación muestra los errores | B8 en los cinco incisos | Aprobada |
| 020 Institución de procedencia | `InstitucionProcedencia.vue` | Capturas 1366 y 390 px (180 px de captura) | Aprobada (revisión visual) |
| 021 Registrarse en el login | `login.blade.php`, `login.css` | B8, `04_verificar` en R y N | Aprobada |
| 022 Ayudas académicas | `FormacionAcademica.vue` | Capturas 1366 y 390 px | Aprobada (revisión visual) |
| 023 Artículo 13/14 | `Catalogo::articulo`, `Tramites`, `RequisitosArticulo`, `DocumentosProbatorios.vue`, finalización, acuse | B8 por inciso (13.1, 14, 14.1, 14.2, 14.3), 16/16 de grafías; R: expediente sin inciso reproducido y retomado | Aprobada |
| 024a Link solo en primera vez | `RequisitosArticulo::pideLink` y vistas | B8: primera vez con Link en `sodo_url`; refrendos con `sodo_url` NULL | Aprobada |
| 024b Recuperación de contraseña | `RecuperacionCuentas` (sin brokers, `MINUTOS = 60`) | B6 10/10 (vigencia de 60 min, uso único, concurrencia, alteración, cierre de sesión, sin token en registros, límites); B1 flujo completo | Aprobada. SMTP institucional **pendiente** |

## Requisitos de la entrega

| Requisito | Componente | Prueba | Resultado |
|---|---|---|---|
| TAR único con dos modalidades | `crear_entrega_final.sh` | Generado y extraído; `SHA256SUMS` interno verificado | Aprobado |
| Código consolidado en GitHub con bundle | Rama publicada; `aplicacion/repositorio.bundle` | `git bundle verify`; clonación del commit en N | Aprobado |
| `vendor` compatible con PHP 8.4.27 | `dependencias.tar.gz` (`platform_check` ≥ 8.4.1) | `platform_check`; lint de 131 archivos en PHP 8.3 | Aprobado. **Ejecución en 8.4.27 pendiente** |
| Compilados Vite y recursos locales | `public/build` (sin fuentes remotas), formato Word | `04_verificar` en R y N | Aprobado |
| Modelo físico 37/185/37/37/37/97 | Restauración de la referencia | `03` paso 4 y `anfeca:verificar-esquema` = 0 en N | Aprobado |
| Catálogos institucionales | `02_exportar_referencia.sh` | Huellas por tabla, 21 catálogos idénticos en N | Aprobado (laboratorio) |
| SEPOMEX completo | `datos/sepomex_sql.tar.gz`, `10_7` parametrizado | N: estructura sin cambios, 32/2478/158507 | Aprobado |
| Actualización incremental de 8090 | `01_actualizar_8090.sh` | R: simulación, aplicación, reversión, reaplicación, conflicto, verificación 0 fallas | Aprobado (réplica) |
| Instalación nueva parametrizada | `03_instalar_nuevo.sh` y plantillas | N con `ENSAYO_SIN_SERVICIOS=1`: base, código, `.env`, SEPOMEX, verificación 0 fallas, solicitante 79/79 | Aprobado parcialmente: **PHP-FPM, systemd, Apache y SELinux no se ensayaron** |
| Diagnóstico | `00_diagnostico.sh` | N: 0 impedimentos | Aprobado (laboratorio) |
| Verificación posterior | `04_verificar.sh` | R y N: 0 fallas | Aprobado |
| Respaldo y reversión | `revertir_parche.sh`, `05_revertir_instalacion.sh` | R: reversión exacta; N: reversión con volcado previo | Aprobado |
| Sin datos personales ni credenciales | Inspección del paquete | Búsqueda de secretos en la construcción | Aprobado |

## Bloqueos y pendientes para el servidor real

1. **PHP 8.4.27.** No estaba disponible en el laboratorio (php.net, el PPA y GitHub están bloqueados). `vendor` exige ≥ 8.4.1, el lint en 8.3 pasó y 8090 ya opera el mismo `composer.lock` con 8.4.27. La comprobación definitiva es el paso de verificación en 8090.
2. **Apache, PHP-FPM, systemd y SELinux.** No existen en el laboratorio. Las plantillas derivan de las de 8090, ya probadas en el servidor, pero en un servidor nuevo se validan con `03 --ejecutar` y `04`.
3. **SMTP institucional.** Sin credenciales ni servidor de correo disponibles. En pruebas se usa `MAIL_MAILER=log`; en producción hay que configurarlo y enviar un correo de recuperación real.
4. **Grafía real de `articulo_subindice` en 8090.** No es conocida. El código reconoce grafías distintas; confirmarla con el diagnóstico SQL.
5. **Asignación documento–inciso** (Constancia 3 frente a Documento probatorio 4): confirmación de la CNCA.
6. **Manual del solicitante.** Corresponde a la versión `d45c046`: no muestra el botón Registrarse ni el área bloqueada. El flujo es el mismo.
7. **Pruebas en el servidor real** (8090 actualizado, servidor de pruebas y producción): las ejecuta el responsable institucional.

## V2 · OBS-025 a OBS-028 (sobre `3480c68`)

| Requisito | Estado | Evidencia |
|---|---|---|
| OBS-025 institución en tres columnas, segunda fila dinámica, sin vacíos/NULL | Cumplido | 8 casos con capturas antes/después (`docs/evidencias`) |
| OBS-026 compactación sin zoom, escala, campos ocultos, `overflow: hidden` ni fuentes menores | Cumplido con 3 excepciones documentadas a 1366 × 768 | `MATRIZ_VISUAL_OBS_026.md` y `.xlsx` |
| OBS-027 disponibilidad desde `convocatoria` (sin listas fijas), fecha del servidor, revalidación en transacción, sin folio al bloquear | Cumplido | 30 + 9 pruebas; `MATRIZ_CONVOCATORIAS_OBS_027.md` |
| OBS-027 solicitudes enviadas y acuses conservados; borrador tras el cierre conservado y envío bloqueado | Cumplido (regla pendiente de ratificación) | Pruebas 18–20 |
| OBS-028 nombres propios en Vue y Laravel, sin alterar histórico ni personas existentes | Cumplido | 8 pruebas + coincidencia con histórico |
| Sin cambios de estructura, migraciones, catálogos, convocatorias reales, histórico, `.env` o APP_KEY | Cumplido | Parche de archivos; ensayo en réplica |
| Parche incremental con huellas, respaldo, reversión automática | Cumplido | Ensayo: falla simulada → reversión; aplicación; reversión; reaplicación |
| Batería integral con el código final | Ver `RESULTADOS_V2.md` | `docs/resultados/` |
| Fechas reales de convocatorias de 8090 | **Pendiente institucional** | `diagnostico_convocatorias.sql` |
