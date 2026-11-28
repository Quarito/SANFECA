# Materiales para los manuales de usuario de ANFECA

Base: candidato `d45c046` de `integracion/anfeca-8090-cierre`, **sin modificaciones**. Esta carpeta solo agrega
documentación; no forma parte del paquete de instalación.

| Contenido | Archivo |
|---|---|
| Manual del solicitante | `solicitante/manual_solicitante.md` y `.docx` |
| Manual de la Coordinación Nacional | `coordinacion_nacional/manual_coordinacion_nacional.md` y `.docx` |
| Manual de la Coordinación Regional | `coordinacion_regional/manual_coordinacion_regional.md` y `.docx` |
| Capturas PNG (1366 × 768, página completa) y acuses PDF | `capturas/` |
| Matriz de pantallas | `matriz_pantallas.md` |
| Índice de capturas | `indice_capturas.md` |
| Mensajes de validación (textos exactos) | `mensajes_validacion.md` |
| Herramientas de captura y generación | `herramientas/` |

## Cómo se obtuvieron las capturas

- **Entorno:** laboratorio aislado; copia del candidato servida en `APP_ENV=production`, PostgreSQL 18.6 con la
  estructura de 37 tablas sin cambios y catálogo postal cargado. Chromium (Playwright) a 1366 × 768.
- **Perfiles:** todos ficticios y creados desde cero (correos `@example.test`):
  - solicitante de primera vez (con posgrado);
  - solicitante de refrendo con dos certificados históricos (ANFECA y CACECA) por el artículo 14, inciso 14.1;
  - coordinación nacional;
  - coordinación de la zona 7.
- **Antecedentes de refrendo:** se agregaron solo en la base de laboratorio.
- **Documentos adjuntos:** imágenes y PDF con la leyenda «DOCUMENTO FICTICIO PARA PRUEBAS».
- **Aviso de inactividad:** la sesión de la copia se redujo a 1 minuto solo para capturar el aviso y después se
  restauró a 120.
- **Sin pruebas institucionales:** no se usó ningún dato real y nada se ejecutó en el servidor institucional. Las
  pruebas del 8090 en el servidor siguen en curso.

Para regenerar las capturas, use `herramientas/capturas_manual.cjs` (documentado en su encabezado) y después
`herramientas/generar_indices.py`. Para regenerar los Word, use `herramientas/generar_docx.sh`.
