# Fase 17.2 · Inventario de archivos modificados

Base: `fe0d314` · HEAD: `028b6b36d3ee4de56b21b5e9a36a4143d543f880` · generado: 2026-12-09T19:57Z

## Código operativo (viaja en el paquete)

| Estado | Archivo |
|---|---|
| M | `app/Console/Commands/AdminAltaAnfeca.php` |
| M | `app/Console/Commands/AdminEstadoAnfeca.php` |
| A | `app/Console/Commands/AdminRevocarAnfeca.php` |
| M | `app/Console/Commands/AnfecaCoordinadorAlta.php` |
| M | `app/Console/Commands/AuditarCatalogosAnfeca.php` |
| M | `app/Console/Commands/CargarCatalogosAnfeca.php` |
| M | `app/Console/Commands/CoordinadoresCompatibilidadAnfeca.php` |
| A | `app/Console/Commands/VerificarLiberacionAnfeca.php` |
| A | `app/Console/Commands/VersionAnfeca.php` |
| M | `app/Http/Controllers/Admin/ActivacionAdminController.php` |
| M | `app/Http/Controllers/Admin/UsuariosAdminController.php` |
| M | `app/Http/Controllers/Auth/LoginController.php` |
| M | `app/Http/Controllers/Coordinacion/ExpedienteController.php` |
| M | `app/Http/Middleware/AccesoAdmin.php` |
| M | `app/Http/Middleware/ReautenticacionAdmin.php` |
| M | `app/Models/Cuenta.php` |
| M | `app/Policies/SolicitudCertificacionPolicy.php` |
| M | `app/Providers/AppServiceProvider.php` |
| A | `app/Services/Admin/AuditoriaAdmin.php` |
| M | `app/Services/Admin/AutorizacionAdmin.php` |
| M | `app/Services/Admin/AutorizacionInicialAdmin.php` |
| A | `app/Services/Admin/AutorizacionTecnica.php` |
| M | `app/Services/Admin/CuentasAdmin.php` |
| M | `app/Services/Admin/InicializacionAdmin.php` |
| M | `app/Services/Admin/PanelTecnico.php` |
| A | `app/Services/Admin/VersionCandidato.php` |
| M | `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php` |
| M | `app/Services/Anfeca/Autenticacion/ProveedorCuentas.php` |
| M | `app/Services/Anfeca/Autenticacion/RecuperacionCuentas.php` |
| A | `app/Services/Anfeca/Autenticacion/ResolucionIdentificador.php` |
| M | `app/Services/Anfeca/Catalogo.php` |
| M | `app/Services/Coordinacion/AdministracionCoordinador.php` |
| M | `app/Services/Coordinacion/AlcanceZona.php` |
| M | `app/Services/Coordinacion/RecepcionDocumental.php` |
| M | `app/Services/Coordinacion/SeguimientoRegistros.php` |
| M | `autorizacion_admin/README.md` |
| M | `config/anfeca_8088.php` |
| M | `config/anfeca_admin.php` |
| A | `config/institucional/README.md` |
| A | `database/referencia_institucional/catalogos_referencia.json` |
| M | `resources/js/components/admin/AdminUsuarios.vue` |
| M | `resources/views/auth/login.blade.php` |
| M | `routes/web.php` |

## Herramientas institucionales y de operación (scripts/operacion)

| Estado | Archivo |
|---|---|
| A | `scripts/operacion/auditoria/inventario_cambios.sh` |
| A | `scripts/operacion/auditoria/matriz_38_tablas.py` |
| M | `scripts/operacion/autorizacion_admin/emitir_autorizacion.php` |
| M | `scripts/operacion/paquete/LISTA_PERMITIDA.txt` |

## Laboratorio y pruebas (NO viajan en el paquete)

| Estado | Archivo |
|---|---|
| A | `scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_c5.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_combinaciones_json.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/ejecutar_navegadores.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_regresion.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_s2.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/prep_f17_admin_navegador.php` |
| A | `scripts/anfeca_verificacion/laboratorio/prep_navegador_h20.php` |
| A | `scripts/anfeca_verificacion/laboratorio/prep_navegador_solicitante.php` |
| A | `scripts/anfeca_verificacion/laboratorio/prep_navegador_ui.php` |
| M | `scripts/anfeca_verificacion/laboratorio/preparar_despliegue_simulado.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_c5_antecedentes.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_c5_confirmacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_c5_correcciones.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_coordinacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_auditoria.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_autenticacion.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_proteccion_catalogos.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_seguridad_final.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso_ampliado.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_persistencia.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_despliegue_sin_operaciones.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_inicializacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_json_efectivo.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_regionales.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_seguridad.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_h20_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_h20_operacion.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_r04_coordinacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_s2_aud.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_s2_navegador.js` |

## Documentación y reglas (NO viajan)

| Estado | Archivo |
|---|---|
| M | `AGENTS.md` |
| M | `CLAUDE.md` |
| A | `docs/fase17_2/00_INFORME_EJECUTIVO.md` |
| A | `docs/fase17_2/01_MATRIZ_HALLAZGOS.md` |
| A | `docs/fase17_2/02_MATRIZ_DIAGNOSTICO_AUTENTICACION.md` |
| A | `docs/fase17_2/03_PLAN_INSTALACION_REVERSION_8097.md` |
| A | `docs/fase17_2/04_PROPUESTA_CONCILIACION_8097.md` |
| A | `docs/fase17_2/05_INVENTARIO_ARCHIVOS_MODIFICADOS.md` |
| A | `docs/fase17_2/06_COMPATIBILIDAD_Y_PENDIENTES_INSTITUCIONALES.md` |
| A | `docs/fase17_2/07_EVIDENCIAS_NO_DISPONIBLES.md` |
| A | `docs/fase17_2/08_MEJORAS_VISUALES_INCORPORADAS.md` |
| A | `docs/fase17_2/09_CERTIFICADOS_HISTORICOS_SIN_EVALUACION.md` |
| A | `docs/fase17_2/10_ROLES_Y_AUTORIZACION_TECNICA.md` |
| A | `docs/fase17_2/11_COEXISTENCIA_DE_PERFILES.md` |
| A | `docs/fase17_2/12_ESTADOS_DE_USUARIO_Y_DATOS_AUTORIZADOS.md` |
| A | `docs/fase17_2/13_COORDINADORES_VERSION_Y_AUDITORIA_OPERATIVA.md` |
| A | `docs/fase17_2/14_CONTROL_LIBERACION_PERMANENTE.md` |
| A | `docs/fase17_2/15_RESULTADOS_PRUEBAS.md` |
| A | `docs/fase17_2/16_ENTREGA_FINAL_PROCEDIMIENTOS.md` |
| A | `docs/fase17_2/MATRIZ_AUDITORIA_38_TABLAS.md` |
| A | `docs/fase17_2/evidencia_navegador/activacion.txt` |
| A | `docs/fase17_2/evidencia_navegador/admin.txt` |
| A | `docs/fase17_2/evidencia_navegador/autdatos_false.txt` |
| A | `docs/fase17_2/evidencia_navegador/autdatos_true.txt` |
| A | `docs/fase17_2/evidencia_navegador/capturas_admin/03_permisos_nacional.png` |
| A | `docs/fase17_2/evidencia_navegador/capturas_admin/04_permisos_tecnico.png` |
| A | `docs/fase17_2/evidencia_navegador/capturas_admin/06_reautenticacion.png` |
| A | `docs/fase17_2/evidencia_navegador/capturas_admin/07_alta_error_password.png` |
| A | `docs/fase17_2/evidencia_navegador/capturas_admin/09_cuenta_creada.png` |
| A | `docs/fase17_2/evidencia_navegador/capturas_admin/12_desactivar.png` |
| A | `docs/fase17_2/evidencia_navegador/capturas_admin/16_tecnico_solo_consulta.png` |
| A | `docs/fase17_2/evidencia_navegador/f14.txt` |
| A | `docs/fase17_2/evidencia_navegador/f16.txt` |
| A | `docs/fase17_2/evidencia_navegador/h20.txt` |
| A | `docs/fase17_2/evidencia_navegador/s2.txt` |
| A | `docs/fase17_2/evidencia_navegador/s2sol.txt` |
| A | `docs/fase17_2/evidencia_regresion_plantilla_A.txt` |
| A | `docs/fase17_2/evidencia_regresion_plantilla_B.txt` |

## Dependencias

Sin cambios en `composer.json`, `composer.lock`, `package.json` ni `package-lock.json` (sin dependencias nuevas).

## Archivos no modificados que se verificaron expresamente

- `despliega-app` (/usr/local/bin): no es parte del repositorio ni se modificó.
- Ninguna migración ni seeder institucional: `database/migrations` no existe; `DatabaseSeeder` no escribe en catálogos.
- Archivos AÑADIDOS por esta fase que serían secretos o artefactos prohibidos (`.env`, claves `.pem`, TAR, volcados `.sql`/`.dump`): 0 (los `.sql`, `.tar.gz` y `.env.example` que ya existían en el repositorio son de fases anteriores y no se tocaron).
