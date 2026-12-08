# Entrega Fase 15.1 — candidato QA 1.0.8-rc1 (NO PRODUCCIÓN)

| Entregable | Archivo |
|---|---|
| Paquete de código (candidato QA) | `certificacion_anfeca-1.0.8-rc1-qa.tar.gz` |
| SHA-256 | `3f346abeb164765c547c260fbffc7bb07ffe99c0bc1dfaf4ce8906ba98a19d4b` (`certificacion_anfeca-1.0.8-rc1-qa.tar.gz.sha256`) |
| Inventario completo de archivos | `INVENTARIO_ARCHIVOS.txt` (370 archivos) |
| Manifiesto de versión y commit | `MANIFIESTO_VERSION_Y_COMMIT.json` (construido desde el commit `9ff48a56114fd06d7476fe874549d578c5cde8e1`; reconstruido desde ese commit da el mismo SHA) |
| Comparación contra el TAR institucional 1.0.7 | `COMPARACION_CONTRA_1_0_7.md` / `.tsv` |
| Informe de exclusiones | `INFORME_EXCLUSIONES.md` (0 violaciones) |
| Huellas para cotejo OBS | `HUELLAS_CANDIDATO_PARA_COTEJO.txt` |
| Informe de compatibilidad | `../COMPATIBILIDAD_CANDIDATO.md` |
| Procedimientos de instalación, respaldo y reversión | `../PROCEDIMIENTOS_INSTALACION_RESPALDO_REVERSION.md` |
| Matriz de aceptación institucional | `../MATRIZ_ACEPTACION_INSTITUCIONAL.md` |
| Comandos de validación del 8097 | `../VALIDACION_INSTITUCIONAL_8097.md` |
| Inventario de persistencia y respaldo | `../INVENTARIO_PERSISTENCIA_Y_RESPALDO.md` |

Los commits posteriores a `9ff48a5` solo agregan documentación y scripts de operación, **fuera** de la lista permitida: no alteran el paquete. Reconstruir: `bash scripts/operacion/paquete/construir_paquete_qa.sh <dir_nuevo> 9ff48a56114fd06d7476fe874549d578c5cde8e1` (requiere `public/build` compilado con Vite).
