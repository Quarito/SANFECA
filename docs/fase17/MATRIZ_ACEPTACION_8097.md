# Pruebas de aceptación — Fase 17.1 (cierre) · laboratorio frente a 8097

**Laboratorio** = resultado real obtenido aquí (PHP 8.3.6, PostgreSQL 16.15, datos ficticios; regresión sobre el código final, con las banderas JSON en false y en true). **Institucional (8097)** = **NO ejecutado**: lo realiza el equipo institucional; la columna se deja en «Pendiente» y **no se declara superado nada que no se haya ejecutado**. Evidencia: `evidencias/final2/`.

| # | Aceptación | Laboratorio (suite · resultado) | Institucional 8097 |
|---|---|---|---|
| 1 | Activación Admin dentro de las 24 h | `pruebas_f17_inicializacion` F17I-05…13 · 36/36; navegador 17/17 | Pendiente |
| 2 | Enlaces vencidos (30 min) | F17I-13; navegador `ventana` 6/6 | Pendiente |
| 3 | Reenvío (invalida el anterior; 1/min, 5/h) | F17I-11/12; navegador F17A-04 | Pendiente |
| 4 | Intentos fallidos (sin consumir; sin bloqueo permanente) | F17I-14/15/16; navegador F17A-08/09 | Pendiente |
| 5 | Alta transaccional (reversión completa) | F17I-14/18/19 (defecto detectado y corregido) | Pendiente |
| 6 | Concurrencia (4 procesos: 1 activa) | F17I-32 | Pendiente |
| 7 | Activación exitosa sin operaciones del despliegue | `pruebas_f17_despliegue_sin_operaciones.sh` 13/13 (despliegue **simulado**, no el 8097) | **Pendiente (incluye entrega real de correo)** |
| 8 | Cierre persistente (Admin inactivo / sin marca / sin cuenta) | F17I-21/22/23; navegador F17A-14/15/16 | Pendiente |
| 9 | Vencimiento total de la ventana | F17I-24/25/26; navegador `ventana` | Pendiente |
| 10 | Reinicios y despliegues posteriores | F17I-06/07/25 | Pendiente |
| 11 | Imposibilidad de activar con otro correo / otro origen | F17I-04/09/10 | Pendiente |
| 12 | Separación Admin–solicitantes | F17I-12/20/29–31; `pruebas_f17_admin_persistencia` 15/15 | Pendiente |
| 13 | Inicio de sesión real del Admin | F17I-20; navegador F17A-12; despliegue F17X-07/08 | Pendiente |
| 14 | Superusuario | `pruebas_f17_acceso` 19/19; F17G-40/41; navegador autorización F17D-13 | Pendiente |
| 15 | Siete zonas | `pruebas_f17_regionales` 33/33 | Pendiente |
| 16 | Solicitantes | `pruebas_c5_solicitantes` 23/23, C5 confirmación 32/32; S2 navegador solicitante 15/15 | Pendiente |
| 17 | Autorización de datos personales | `pruebas_f17_autorizacion` 20/20 y 37/37; navegador 16/16 ×2 (T3 no ejecutado) | Pendiente |
| 18 | Formación académica | `pruebas_cedula_profesional` (flujo real de formación) 63/63 y 67/67; S2 navegador | Pendiente |
| 19 | Cédula profesional | `pruebas_cedula_profesional` 63/63 y 67/67 (la «transferencia transparente» usa `DROP NOT NULL` **solo en la base de prueba**) | Pendiente |
| 20 | SEPOMEX | Validación de domicilio cubierta por S2 navegador (44/44) y solicitantes; **la verificación contra el catálogo SEPOMEX real cargado en el 8097 no se ejecutó** | Pendiente |
| 21 | Refrendos | C5 / R04 71/71 / H-20 aceptación 37/37 | Pendiente |
| 22 | Artículos 13 y 14 (evaluación sin puntuación, `rece_art13/14`) | `pruebas_f14_evaluaciones` 30/30; C5 antecedentes 22/22; H-20 aceptación 37/37 | Pendiente |
| 23 | Documentos | C5 recepción 14/14, correcciones 23/23 y AUD-01..11 58/58; R04 | Pendiente |
| 24 | Compromiso | S2 / R04 (flujo de solicitante) | Pendiente |
| 25 | Envío | S2 navegador solicitante 15/15; R04 | Pendiente |
| 26 | Acuses (original/actualizado; `PdfNativo`, `GeneradorAcuse`, `PublicacionAcuse` sin cambios) | R04 71/71 | Pendiente |
| 27 | Evaluaciones | F14-EVAL 30/30; **navegador F14 22/22** | Pendiente |
| 28 | Seguimiento | F14 31/31; S2 44/44; F17D-13 | Pendiente |
| 29 | Seguridad de rutas | `pruebas_f17_seguridad` 21/21 (F17S-45 detectó un conflicto de ruta, corregido en la fase previa) | Pendiente |
| 30 | Cuatro combinaciones JSON | `ejecutar_combinaciones_json.sh` (ff, ft, tf, tt: 7/7, 20·37, 31/31, 63/63; H-20 37/37 con E=true) | Pendiente (estado efectivo en 8097: Admin → Auditoría) |
| 31 | Integridad de las 38 tablas | `anfeca:verificar-esquema`: 38/38, 190/190, 38 FK, 98 índices, 38 secuencias, 0 diferencias | Pendiente (base real) |
| 32 | Compilación Vue/Vite | `npm run build` correcto; 10 suites de navegador (Chromium) sin errores de consola | Pendiente (`verificar_recursos_vite.sh` por HTTP en 8097) |
| 33 | **Coordinación F14 (las tres pruebas pendientes)** | **N05, N09 y F152-O04 diagnosticadas y resueltas**: fallaban por **datos de laboratorio ausentes** (no había expediente «Completada» ni evaluable; son fixtures de laboratorio, no regresión). Con `prep_f14_navegador.php` el navegador F14 pasa **22/22**; además se corrigió una **carrera** en N16 (la prueba leía la base antes de que respondiera el servidor) | Pendiente |
