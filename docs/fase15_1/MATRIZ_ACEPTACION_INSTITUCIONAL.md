# Matriz de aceptación institucional — candidato QA 1.0.8-rc1

Estados: **Lab** = verificado en laboratorio (evidencia citada); **Pend. inst.** = debe ejecutarse en el ambiente institucional; **Bloq.** = bloqueado por falta de acceso/recurso. La aceptación institucional **no está otorgada**.

| # | Criterio de aceptación | Cómo verificar (comando/prueba) | Lab | Institucional |
|---|---|---|---|---|
| 1 | Paquete íntegro y reproducible | `sha256sum -c` del TAR; reconstrucción desde el commit del manifiesto da el mismo SHA | Sí (construido 2 veces, mismo SHA) | Pend. |
| 2 | Sin contenido prohibido (scripts, SQL, .env, JSON operativos, acuses, logs, .git, node_modules, storage, vendor) | `verificar_y_comparar.py` | Sí: 0 violaciones; control negativo detecta 8 | Pend. |
| 3 | Conciliación con TAR 1.0.7 | `COMPARACION_CONTRA_1_0_7.md` | Sí (310 idénticos / 36 distintos justificados / 9 nuevos / 3 no incluidos) | Pend. cotejo con árbol real 8097 |
| 4 | Dependencias sin cambios | `composer.lock`/`composer.json`/`package.json` idénticos al 1.0.7 | Sí | Pend. |
| 5 | PHP 8.3.37 | `verificar_compatibilidad.sh` + suites en el servidor | Estática solamente | **Bloq.** (sin 8.3.37 en laboratorio) |
| 6 | PHP 8.5.12 | ídem | Estática solamente | **Bloq.** |
| 7 | PostgreSQL 18.6 | `sonda_pg.php`, `diagnostico_institucional.sh` §3 | Real en 16.15 | **Bloq.** |
| 8 | Recursos Vite correctos | `verificar_recursos_vite.sh http://127.0.0.1:8097` | Sí (manifiesto completo; Node 22) | Pend. (HTTP 200, propietario/SELinux) |
| 9 | Solicitantes sin regresión (flujo completo, acuse original) | Suites C5/cédula/R04 + navegador solicitantes | Sí (0 fallas) | Pend. con datos reales/copia |
| 10 | Coordinación (zonas, roles, estados, evaluaciones, visor, edición) | Suites F14/R04/C5 + navegador 48 | Sí | Pend. |
| 11 | Estados generales 7/8/9 con compatibilidad histórica | `pruebas_h20_aceptacion.php` | Sí | Pend. en copia de 8097 |
| 12 | `ANFECA_ETAPAS_JSON=false` por omisión; sin filas 1-6 nuevas al activarla | config + H20-A24 | Sí | Pend. |
| 13 | Persistencia protegida en actualización/reversión | `validar_posterior.sh`, `comparar_snapshots.sh`, `pruebas_h20_operacion.sh` | Sí (simulado) | **Bloq.** (`despliega-app` sin comprobar) |
| 14 | Respaldo y restauración coordinados | `respaldo_coordinado.sh`, `restaurar_coordinado.sh` | Sí (simulado) | Pend. |
| 15 | Catálogos auditados sin modificar | `anfeca:auditar-catalogos` | Sí (laboratorio) | Pend. sobre 8097 |
| 16 | Generador PDF nativo intacto | SHA-256 de `GeneradorAcuse/PublicacionAcuse/PdfNativo` = TAR 1.0.7 | Sí | Pend. (descarga de acuse original) |
| 17 | OBS-01..04 | cotejo de huellas (`HUELLAS_CANDIDATO_PARA_COTEJO.txt`) | No evaluable | **Pend. (evidencia auténtica del 8097)** |
| 18 | Homologación H-06 | capturas `docs/h06` | Sí | Pend. |
| 19 | Sin modelo/catálogos/estructuras nuevas | revisión de diff y `huella_estructural` | Sí | Pend. |
