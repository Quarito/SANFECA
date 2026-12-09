# Inventario de archivos modificados · Fase 17.1 (cierre 8097) respecto de la referencia publicada `b0bc87c`

Sin migraciones, sin DDL, sin cambios en `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `database/` ni `despliega-app`; el TAR 1.0.8 no se tocó y no se generó ningún TAR.

| Tipo | Archivo |
|---|---|
| M | `AGENTS.md` |
| M | `CLAUDE.md` |
| M | `app/Console/Commands/AdminEstadoAnfeca.php` |
| M | `app/Http/Controllers/Admin/ActivacionAdminController.php` |
| A | `app/Http/Middleware/IniciarVentanaActivacion.php` |
| A | `app/Services/Admin/AutorizacionInicialAdmin.php` |
| M | `app/Services/Admin/InicializacionAdmin.php` |
| M | `app/Services/Admin/PanelTecnico.php` |
| A | `autorizacion_admin/.gitignore` |
| A | `autorizacion_admin/README.md` |
| M | `bootstrap/app.php` |
| M | `config/anfeca_admin.php` |
| M | `resources/js/app.js` |
| M | `resources/js/components/admin/AdminActivacion.vue` |
| M | `resources/views/admin/activacion-enviada.blade.php` |
| M | `resources/views/admin/activacion.blade.php` |
| A | `scripts/anfeca_verificacion/laboratorio/prep_f14_navegador.php` |
| A | `scripts/anfeca_verificacion/laboratorio/preparar_despliegue_simulado.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.js` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.js` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_despliegue_sin_operaciones.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_inicializacion.php` |
| A | `scripts/operacion/autorizacion_admin/emitir_autorizacion.php` |
| M | `scripts/operacion/paquete/LISTA_PERMITIDA.txt` |
| A/M | `docs/fase17/*` (INICIALIZACION_ADMIN_C01, ACTUALIZACION_8097, EMPAQUETADO_FINAL, MATRIZ_ACEPTACION_8097, MATRIZ_FINAL_CIERRE_8097, RESULTADOS_PRUEBAS_F17_1_FINAL, este inventario) y `docs/fase17/evidencias/{final2,activacion_admin}/` |

Archivos nuevos que **no** viajan en el TAR por sí solos: `autorizacion_admin/{llave_publica.pem,autorizacion.json}` (los produce la institución al empaquetar; ignorados por Git).
Residuales que deben retirarse en una reversión: ver `ACTUALIZACION_8097.md` §5.
