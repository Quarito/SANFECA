# F17 · Inventario de archivos modificados respecto del commit inicial `8ca623a`

Generado con `git diff --name-status 8ca623a HEAD`. **Código de aplicación (empaquetable):**

| Estado | Archivo |
|---|---|
| M | `AGENTS.md` |
| M | `CLAUDE.md` |
| A | `app/Console/Commands/AccesoAnfeca.php` |
| A | `app/Console/Commands/AdminAltaAnfeca.php` |
| A | `app/Console/Commands/AuditarModeloAnfeca.php` |
| A | `app/Console/Commands/AutorizacionAnfeca.php` |
| M | `app/Console/Commands/VerificarEsquemaOficial.php` |
| A | `app/Http/Controllers/Admin/PanelAdminController.php` |
| A | `app/Http/Controllers/Admin/UsuariosAdminController.php` |
| M | `app/Http/Controllers/Auth/LoginController.php` |
| A | `app/Http/Middleware/AccesoAdmin.php` |
| M | `app/Http/Middleware/AccesoCoordinacion.php` |
| A | `app/Http/Middleware/ParametrosNumericosAcotados.php` |
| A | `app/Http/Middleware/ReautenticacionAdmin.php` |
| M | `app/Http/Middleware/SoloSolicitantes.php` |
| M | `app/Models/Cuenta.php` |
| M | `app/Providers/AppServiceProvider.php` |
| A | `app/Services/Admin/AutorizacionAdmin.php` |
| A | `app/Services/Admin/CuentasAdmin.php` |
| A | `app/Services/Admin/PanelTecnico.php` |
| A | `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php` |
| M | `app/Services/Anfeca/Autenticacion/ProveedorCuentas.php` |
| A | `app/Services/Anfeca/AutorizacionDatos.php` |
| M | `app/Services/Anfeca/ExpedienteSolicitante.php` |
| M | `app/Services/Coordinacion/AdministracionCoordinador.php` |
| M | `app/Services/Coordinacion/AlcanceZona.php` |
| M | `app/Services/Coordinacion/RecepcionDocumental.php` |
| M | `app/Services/Coordinacion/SeguimientoRegistros.php` |
| M | `bootstrap/app.php` |
| M | `config/anfeca_8088.php` |
| A | `config/anfeca_admin.php` |
| M | `resources/js/app.js` |
| A | `resources/js/components/admin/AdminIncidencias.vue` |
| A | `resources/js/components/admin/AdminInicio.vue` |
| A | `resources/js/components/admin/AdminPanelDiagnostico.vue` |
| A | `resources/js/components/admin/AdminSeguimiento.vue` |
| A | `resources/js/components/admin/AdminUsuarios.vue` |
| A | `resources/views/admin/incidencias.blade.php` |
| A | `resources/views/admin/inicio.blade.php` |
| A | `resources/views/admin/layout.blade.php` |
| A | `resources/views/admin/panel.blade.php` |
| A | `resources/views/admin/seguimiento.blade.php` |
| A | `resources/views/admin/usuarios.blade.php` |
| M | `resources/views/auth/login.blade.php` |
| M | `routes/web.php` |

**Pruebas y herramientas de laboratorio/auditoría (no se empaquetan):**

| Estado | Archivo |
|---|---|
| M | `scripts/anfeca_verificacion/laboratorio/arnes_http.php` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_regresion.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/prep_f17_admin_navegador.php` |
| A | `scripts/anfeca_verificacion/laboratorio/prep_f17_autenticacion.php` |
| A | `scripts/anfeca_verificacion/laboratorio/prep_f17_recuperacion_sesiones.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_navegador.js` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_autorizacion.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_recuperacion.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_recuperacion_sesiones.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_seguridad.php` |
| A | `scripts/anfeca_verificacion/laboratorio/reproducir_f17_autenticacion.sh` |
| A | `scripts/operacion/auditoria/escanear_persistencia.py` |

**Documentación (27 archivos en `docs/`):** `docs/fase17/**`, `docs/arquitectura/{CONTROL_LIBERACION,REGLAS_DESPLIEGUE}.md`, `docs/arquitectura/decisiones/ADR-003-*.md`, `docs/anfeca/AMPLIACIONES_MODELO.md`.

Resumen: ` 86 files changed, 4562 insertions(+), 72 deletions(-)`. Sin cambios en: `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `vite.config.js`, migraciones, SQL, `GeneradorAcuse`, `PublicacionAcuse`, `PdfNativo`, Solicitantes (salvo `ProveedorCuentas` y `ExpedienteSolicitante::autorizar`/bloqueo, descritos en el diagnóstico).
