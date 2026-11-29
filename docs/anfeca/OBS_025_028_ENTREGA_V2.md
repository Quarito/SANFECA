# ANFECA · Entrega final V2 · OBS-025 a OBS-028

Base: entrega `3480c68` (OBS-001 a OBS-024), probada en el servidor institucional de pruebas. Rama de trabajo:
`integracion/anfeca-obs-025-028` (sin merge a la rama institucional). Todo se probó en laboratorio con datos ficticios.
No se modificó la estructura de PostgreSQL, ni catálogos, histórico, convocatorias institucionales, `.env` o `APP_KEY`.

## Resumen por observación

| Obs. | Tipo | Cambio | Archivos principales | Evidencia |
|---|---|---|---|---|
| OBS-025 | Visual | Institución de procedencia en tres columnas (afiliación ≈25 % con indicador, institución ≈60 %, zona ANFECA ≈15 % centrada y resaltada), separadores verticales, segunda fila dinámica (escuela o facultad, campus, sede; sin vacíos ni NULL), fondo azul suave, sin sombras ni degradados, adaptable | `resources/js/components/InstitucionProcedencia.vue` | 8 casos (solo nombre, con escuela, con campus, con sede, todos los campos con ceros iniciales, nombre extenso, inexistente, móvil 390 px) con capturas antes/después |
| OBS-026 | Visual | Compactación integral de encabezado, barra de usuario, menú lateral, títulos, campos, botones, avisos y pie; rejillas en Formación, Domicilio y Certificación. Sin zoom, escala, `overflow: hidden`, campos ocultos ni fuentes menores (base 16 px) | `public/css/anfeca-compacto-v4.css`, `login.css`, `recuperar-password.css`, plantillas con `?v=obs026` | `MATRIZ_VISUAL_OBS_026.md/.xlsx`, 22 pantallas × 4 resoluciones, capturas antes/después |
| OBS-027 | Funcional | Disponibilidad desde `convocatoria` (sin listas fijas en Vue ni Laravel), fecha del servidor en `America/Mexico_City`, revalidación en transacción, sin folio cuando se bloquea, borrador conservado y envío extemporáneo bloqueado | `app/Services/Anfeca/Convocatorias.php` (nuevo), `Catalogo.php`, `Tramites.php`, `SeleccionCertificacionController`, `RegistroCompletadoController`, `config/anfeca_8088.php`, `certificacion.blade.php`, `SeleccionCertificacion.vue` | `MATRIZ_CONVOCATORIAS_OBS_027.md`, 30 pruebas + 9 de servicio, capturas vigente/sin/futura/vencida |
| OBS-028 | Funcional | Nombres y apellidos en formato de nombre propio (Vue al salir del campo y Laravel), Unicode, acentos y Ñ, partículas (de, del, la, las, los, y…), guion y apóstrofo; sin números ni símbolos; espacios recortados; sin redistribución entre campos; histórico y personas existentes intactos; comparación con el histórico sin distinguir mayúsculas | `app/Services/Anfeca/NombrePropio.php` (nuevo), `DatosSolicitanteController`, `resources/js/utilidades/nombrePropio.js`, `DatosPersonales.vue` | 8 pruebas (4 normalizaciones, 4 rechazos) + coincidencia con histórico |

## OBS-026 · Resultado

| Resolución | Viewport efectivo | Con scroll antes | Con scroll después |
|---|---|---|---|
| 1280 × 720 | 1280 × 609 | 21/22 | 9/22 (scroll natural en pantalla pequeña) |
| 1366 × 768 (referencia) | 1366 × 657 | 21/22 | 3/22 |
| 1440 × 900 | 1440 × 789 | 19/22 | 1/22 |
| 1920 × 1080 | 1920 × 969 | 18/22 | 0/22 |

Excepciones a 1366 × 768: Formación (670 px de 657, botones visibles), Formación autorizada (681 px) y validación de registro
con 15 errores simultáneos (963 px, scroll natural necesario). Las pantallas 4 (confirmación de recuperación), 22 (descarga de acuse),
23 (aviso de inactividad) y 24 (modales) son avisos superpuestos o páginas breves: se revisaron con capturas del manual y no
generan scroll propio. Ninguna pantalla presenta scroll horizontal.

## OBS-027 · Aviso crítico antes de aplicar

En el laboratorio (copia de 8090) las convocatorias 1–3 tienen registro del **01/01/2027 al 31/12/2027**, es decir, son **futuras** hoy.
Si 8090 coincide, al aplicar el parche **no podrán iniciarse solicitudes nuevas** hasta esa fecha. Ejecute primero
`diagnostico_convocatorias.sql` (solo lectura) y obtenga la confirmación institucional de las fechas. No se cambiaron fechas reales.

## Instalación

- **Parche incremental sobre 3480c68:** `parche/ANFECA_8090_parche_OBS-025-028_<id>.tar` (ver `LEEME.txt`): simula, respalda, aplica,
  verifica y revierte automáticamente si algo falla. Verifica la huella del predecesor de cada archivo.
- **Instalación completa:** mismo procedimiento de `3480c68` (`03_instalar_nuevo.sh`) con el código V2.
- Después de aplicar: `php artisan view:clear` y `config:cache` los ejecuta el script; no hay migraciones.

## Decisiones pendientes

1. Fechas reales de las convocatorias de 8090 (OBS-027).
2. Ratificar `convocatorias_reglas` o poblar `certificacion`/`conv_id_certificacion`.
3. Regla de borradores al cierre (hoy: se conservan y no se envían).
4. Aprobación visual de OBS-025/026 (manual marcado como borrador de revisión).
5. HTTPS (SEC-001) antes de producción.
