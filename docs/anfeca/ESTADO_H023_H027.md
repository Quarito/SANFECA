# H-023 a H-027 · Estado de integración (29/11/2026)

## Código implementado y probado en laboratorio (PHP 8.4/8.5, PostgreSQL 18.6, Chromium)

| Hallazgo | Implementación | Prueba |
|---|---|---|
| H-023 Organismo | `Catalogo::organismos()` lee `public.organismo_accede_certificacion` (siglas y `orac_estado`). La sección «Organismo» muestra ANFECA, CACECA y CACSLA en horizontal, con selección única, sin valor predeterminado para usuarios nuevos y sin relación con la convocatoria. Se guarda en `persona.pers_id_organismo_accede_certificacion` en la misma transacción de la selección. En expedientes enviados se muestra bloqueado y el servidor responde 409 | `prueba_h023_h027.py` H023.1–10; navegador N-H023.1–3 |
| H-024 Tipo de personal | Se muestran los tres tipos de PostgreSQL. Los que no admite ninguna convocatoria vigente quedan visibles e inhabilitados. El servidor rechaza la selección por petición directa (reglas existentes) | H024.1–3; N-H024.1 |
| H-025 Áreas de Formación | Las opciones muestran `area_certificacion.area_descripcion`. El valor interno y las reglas académicas no cambian | H025.1; N-H025.1–2 |
| H-026 Compromiso | Texto definitivo en dos párrafos, con la fecha límite fija 26/02/2027 en negritas (AUD-003, `TextoCompromiso::FECHA_LIMITE`, sin variable de entorno ni columna). La leyenda de autorización se conserva. El acuse usa el mismo texto | H026.1–4; N-H026.1 |
| H-027 Solo PDF | `App\Rules\PdfValido`: extensión, MIME por contenido, firma `%PDF-`, `%%EOF`, archivo no vacío y máximo 5 MB, en Formación y Documentos. En Vue: `accept`, validación previa y la leyenda «PDF. Máximo 5 MB.». Los documentos JPG/PNG anteriores siguen consultables | H027.1–9; N-H027.1–3 |
| 38 tablas | Verificadores con 38 tablas y comprobación de organismo. La firma completa de estructura se toma de `ESTRUCTURA_APROBADA` (no se supone) | `verificar_compatibilidad_8095.php` |

**Resultados:**

| Prueba | Resultado |
|---|---|
| H-023 a H-027 (HTTP + PostgreSQL) | 27/27 |
| Navegador (cuatro resoluciones, captura y consulta) | 44/44 |
| Regresión H-013 a H-019 | 54/54 |
| H-020 | 11/11 |
| Lint de PHP 8.4 y 8.5 | 0 errores |
| Pruebas unitarias | 8/8 |

## Insumos institucionales (resueltos el 30/11/2026)

1. El esquema institucional de 38 tablas se integró como `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql`. `orac_estado` es BOOLEAN; firma `38|190|38|38|38|98`. El *fixture* de laboratorio se sustituyó por la estructura real.
2. El código SMTP real de 8095 quedó integrado sin credenciales. `AppServiceProvider.php` combina `anfeca-smtp` con el registro *scoped* de convocatorias.
3. Los pendientes de infraestructura (validación nativa, HTTPS y TLS) están en `DICTAMEN_LIBERACION_ANFECA.md` y `SEGURIDAD_PENDIENTE_HTTPS_SMTP.md`.
