# Matriz consolidada de observaciones · módulo solicitante

Estado según la evidencia disponible en el repositorio (rama `claude/festive-mccarthy-8f9oa3`). Para cada observación anterior, el detalle está en el documento indicado.

| Observación | Estado | Evidencia / documento |
|---|---|---|
| OBS-001 a OBS-016 | Integradas (Work y V1) | `MATRIZ_CUMPLIMIENTO_ENTREGA_FINAL.md`, `OBS_016_HISTORICO_INSTITUCIONAL.md`, `RESULTADOS_PRUEBAS.md` |
| OBS-017 a OBS-024 | Integradas | `OBS_017_024_PARCHE_SOLICITANTE.md`, `RESULTADOS_OBS_017_024.md` |
| OBS-025 a OBS-028 | Integradas | `OBS_025_028_ENTREGA_V2.md`, `MATRIZ_VISUAL_OBS_026.md`, `MATRIZ_CONVOCATORIAS_OBS_027.md`, `RESULTADOS_V2.md` |
| OBS-029 a OBS-032 | Integradas | `OBS_029_032_ENTREGA_FINAL.md` |
| OBS-033 | Integrada (catálogo de personal 1 a 3) | `prueba_obs_033.py`; H-015 |
| OBS-034 a OBS-040 | **Sin registro en el repositorio** | Deben cotejarse con la bitácora institucional. No se declaran atendidas aquí |
| H-001 a H-012 | **Sin registro en el repositorio** | Igual que la fila anterior |
| H-013 Mensaje de teléfono único | Integrada | `prueba_h013_h019.py` H-013.1–5 |
| H-014 Aviso de convocatoria | Integrada | H-014.1–6 y navegador N-H014 |
| H-015 Catálogo de personal | Integrada; corrección SQL controlada disponible | H-015.1–4, `verificar_catalogo_y_rol.php` |
| H-016 Normalización de texto | Integrada (paridad PHP/JS) | `prueba_h016_normalizacion.mjs`, H-016.1–4 |
| H-017 Volver al catálogo | Integrada | N-H017.1–7 |
| H-018 Espacio de posgrado | Integrada (−7 px) | N-H018.1–2 |
| H-019 Alta de títulos y privilegios | Integrada | H-019.1–6, verificador |
| H-020 Persistencia y protección de enviadas | Integrada | `prueba_h020.py` 11/11 |
| H-020.1 Diseño original bloqueado | Integrada | H020.2–3, capturas |
| H-021 Pie de página y estructura | Integrada (estructura). La compactación fina por etapa quedó fuera del alcance acordado | `medir_h021`, N-H021.* |
| H-022 | **Sin registro en el repositorio** | Debe cotejarse |
| H-023 Organismo | Integrada (`orac_estado` BOOLEAN, modelo de 38 tablas) | `prueba_h023_h027.py` H023.1–10, N-H023.1–3 |
| H-024 Tipo de personal inhabilitado | Integrada | H024.1–3, N-H024.1 |
| H-025 Áreas homologadas | Integrada | H025.1, N-H025.1–2 |
| H-026 Compromiso definitivo | Integrada | H026.1–4, N-H026.1 |
| H-027 Solo PDF de 5 MB | Integrada | H027.1–9, N-H027.1–3 |
| SMTP institucional | Integrado: código real de 8095, sin credenciales | Recuperación 10/10; construcción del transporte `anfeca-smtp` verificada |
| Modelo de 38 tablas | Integrado | `anfeca:verificar-esquema --referencia=fisica`: 38/38, sin diferencias |
| AUD-003 Fecha límite de documentación | **Resuelta** por decisión institucional: texto fijo con la fecha **26/02/2027** en negritas (`TextoCompromiso::FECHA_LIMITE`); sin columna nueva, sin variable de `.env` y sin fechas de convocatoria | `prueba_aud_003_010.py` AUD003.1–2; `AUD_003_010_ANALISIS.md` |
| AUD-010 Refrendo con históricos sin evaluación | Refrendo solicitado identificado y vinculado por folio histórico; sin registros ficticios. **Limitación pendiente:** la persistencia en `refrendo_certificado` exige `rece_id_solicitud` y la carga institucional de certificados históricos en `certificado` (`cert_id_evaluacion` NULL autorizado, H-INST-002; no se inventan evaluaciones) | AUD010.1–7; verificador con la nulabilidad autorizada de `cert_id_evaluacion` (H-INST-002) |
| Instalación desde cero | `instalar_anfeca.sh` (verificar, instalar, publicar), `desinstalar_anfeca.sh`, plantillas de Apache y PHP-FPM, `.env` de producción, `verificar_instalacion.php` y SQL de privilegios mínimos (manual) | Instalación limpia desde el TAR final con Apache y PHP-FPM 8.5 y 8.4 (`RESULTADOS_PRUEBAS_FINAL.md`) |
| Documentos de formación (4 PDF) | Se conservan en `persona_estudio_profesional.pees_url_titulo` y `pees_url_cedula` (OBS-007/012; **confirmado por H-INST-001**). No están en `documento` ni en `solicitud_documento`; el verificador y `anfeca:catalogos` ya no los exigen ni insertan | `MATRIZ_PANTALLA_TABLA_CAMPO.md` |
| HTTPS/TLS y SMTP real | **Pendientes** de acreditación institucional; condición para la apertura pública | `SEGURIDAD_PENDIENTE_HTTPS_SMTP.md` |
| AlmaLinux 9 y SELinux | **No probados** en laboratorio (repositorios inaccesibles); el instalador aplica contextos y booleanos y se detiene si falta `httpd_can_network_connect_db` | `REQUISITOS_INFRAESTRUCTURA.md` |
