# Fase 17.2 · Inventario de archivos modificados

> Parte 1: cierre diferencial (esta continuación) frente a `2e7c318`. Parte 2: acumulado frente a `f88fa54`.

Base: `2e7c318` · HEAD: `ec4fd52657a37ebfe4bd2c9575f96d97de641caa` · generado: 2026-12-09T22:38Z

## Código operativo (viaja en el paquete)

| Estado | Archivo |
|---|---|
| M | `app/Console/Commands/AuditarCatalogosAnfeca.php` |
| M | `app/Console/Commands/AutorizacionAnfeca.php` |
| M | `app/Models/Cuenta.php` |
| M | `app/Services/Admin/AutorizacionAdmin.php` |
| M | `app/Services/Admin/CuentasAdmin.php` |
| M | `app/Services/Admin/PanelTecnico.php` |
| M | `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php` |
| M | `app/Services/Anfeca/AutorizacionDatos.php` |
| M | `app/Services/Coordinacion/AdministracionCoordinador.php` |
| M | `config/anfeca_8088.php` |
| M | `database/referencia_institucional/catalogos_referencia.json` |

## Herramientas institucionales y de operación (scripts/operacion)

| Estado | Archivo |
|---|---|
| M | `scripts/operacion/auditoria/matriz_38_tablas.py` |
| A | `scripts/operacion/auditoria/no_regresion_h20.sh` |

## Laboratorio y pruebas (NO viajan en el paquete)

| Estado | Archivo |
|---|---|
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_c5.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_combinaciones_json.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_navegadores.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_regresion.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_s2.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_privilegios.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_proteccion_catalogos.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso_ampliado.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_autorizacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_autorizacion_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_despliegue_sin_operaciones.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_json_efectivo.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_regionales.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_h20_operacion.sh` |

## Documentación y reglas (NO viajan)

| Estado | Archivo |
|---|---|
| M | `AGENTS.md` |
| M | `CLAUDE.md` |
| M | `docs/fase17_2/01_MATRIZ_HALLAZGOS.md` |
| M | `docs/fase17_2/03_PLAN_INSTALACION_REVERSION_8097.md` |
| M | `docs/fase17_2/04_PROPUESTA_CONCILIACION_8097.md` |
| M | `docs/fase17_2/06_COMPATIBILIDAD_Y_PENDIENTES_INSTITUCIONALES.md` |
| M | `docs/fase17_2/10_ROLES_Y_AUTORIZACION_TECNICA.md` |
| M | `docs/fase17_2/12_ESTADOS_DE_USUARIO_Y_DATOS_AUTORIZADOS.md` |
| M | `docs/fase17_2/14_CONTROL_LIBERACION_PERMANENTE.md` |
| M | `docs/fase17_2/17_MATRIZ_AUTORIZACION.md` |
| A | `docs/fase17_2/18_MATRIZ_DOMINIOS.md` |
| A | `docs/fase17_2/19_AUDITORIA_DE_ESCRITURAS.md` |
| M | `docs/fase17_2/MATRIZ_AUDITORIA_38_TABLAS.md` |
| M | `docs/fase17_2/evidencia_final/control_antes.txt` |
| M | `docs/fase17_2/evidencia_final/control_comparar_A.json` |
| M | `docs/fase17_2/evidencia_final/control_comparar_B.json` |
| M | `docs/fase17_2/evidencia_final/control_despues.txt` |
| M | `docs/fase17_2/evidencia_final/esquema_A.txt` |
| M | `docs/fase17_2/evidencia_final/esquema_B.txt` |
| M | `docs/fase17_2/evidencia_final/lint.txt` |
| M | `docs/fase17_2/evidencia_final/navegadores_resumen.txt` |
| A | `docs/fase17_2/evidencia_final/no_regresion_h20.txt` |
| A | `docs/fase17_2/evidencia_final/privilegios_y_autorizacion_json.txt` |
| M | `docs/fase17_2/evidencia_final/regresion_plantilla_A.txt` |
| M | `docs/fase17_2/evidencia_final/regresion_plantilla_B.txt` |
| M | `docs/fase17_2/evidencia_final/sha.txt` |

## Dependencias

Sin cambios en `composer.json`, `composer.lock`, `package.json` ni `package-lock.json` (sin dependencias nuevas).

## Archivos no modificados que se verificaron expresamente

- `despliega-app` (/usr/local/bin): no es parte del repositorio ni se modificó.
- Ninguna migración ni seeder institucional: `database/migrations` no existe; `DatabaseSeeder` no escribe en catálogos.
- Archivos AÑADIDOS por esta fase que serían secretos o artefactos prohibidos (`.env`, claves `.pem`, TAR, volcados `.sql`/`.dump`): 0 (los `.sql`, `.tar.gz` y `.env.example` que ya existían en el repositorio son de fases anteriores y no se tocaron).

---

# Parte 2 · Acumulado frente a f88fa54
Base: `f88fa54` · HEAD: `ec4fd52657a37ebfe4bd2c9575f96d97de641caa` · generado: 2026-12-09T22:38Z

## Código operativo (viaja en el paquete)

| Estado | Archivo |
|---|---|
| M | `app/Console/Commands/AdminAltaAnfeca.php` |
| M | `app/Console/Commands/AdminEstadoAnfeca.php` |
| M | `app/Console/Commands/AuditarCatalogosAnfeca.php` |
| M | `app/Console/Commands/AutorizacionAnfeca.php` |
| M | `app/Http/Controllers/Admin/ActivacionAdminController.php` |
| M | `app/Http/Controllers/Auth/LoginController.php` |
| M | `app/Http/Middleware/AccesoAdmin.php` |
| M | `app/Http/Middleware/SoloSolicitantes.php` |
| M | `app/Models/Cuenta.php` |
| M | `app/Services/Admin/AutorizacionAdmin.php` |
| M | `app/Services/Admin/AutorizacionTecnica.php` |
| M | `app/Services/Admin/CuentasAdmin.php` |
| M | `app/Services/Admin/InicializacionAdmin.php` |
| M | `app/Services/Admin/PanelTecnico.php` |
| M | `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php` |
| M | `app/Services/Anfeca/Autenticacion/RecuperacionCuentas.php` |
| M | `app/Services/Anfeca/Autenticacion/ResolucionIdentificador.php` |
| M | `app/Services/Anfeca/AutorizacionDatos.php` |
| M | `app/Services/Coordinacion/AdministracionCoordinador.php` |
| M | `app/Services/Coordinacion/SeguimientoRegistros.php` |
| M | `config/anfeca_8088.php` |
| M | `config/anfeca_admin.php` |
| M | `database/referencia_institucional/catalogos_referencia.json` |
| M | `routes/web.php` |

## Herramientas institucionales y de operación (scripts/operacion)

| Estado | Archivo |
|---|---|
| M | `scripts/operacion/auditoria/matriz_38_tablas.py` |
| A | `scripts/operacion/auditoria/no_regresion_h20.sh` |

## Laboratorio y pruebas (NO viajan en el paquete)

| Estado | Archivo |
|---|---|
| M | `scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_c5.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_combinaciones_json.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_navegadores.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_regresion.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_s2.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_privilegios.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_proteccion_catalogos.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_rol_admin.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_seguridad_final.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso_ampliado.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_persistencia.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_autorizacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_autorizacion_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_despliegue_sin_operaciones.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_inicializacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_json_efectivo.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_regionales.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_h20_operacion.sh` |

## Documentación y reglas (NO viajan)

| Estado | Archivo |
|---|---|
| M | `AGENTS.md` |
| M | `CLAUDE.md` |
| M | `docs/fase17_2/00_INFORME_EJECUTIVO.md` |
| M | `docs/fase17_2/01_MATRIZ_HALLAZGOS.md` |
| M | `docs/fase17_2/02_MATRIZ_DIAGNOSTICO_AUTENTICACION.md` |
| M | `docs/fase17_2/03_PLAN_INSTALACION_REVERSION_8097.md` |
| M | `docs/fase17_2/04_PROPUESTA_CONCILIACION_8097.md` |
| M | `docs/fase17_2/05_INVENTARIO_ARCHIVOS_MODIFICADOS.md` |
| M | `docs/fase17_2/06_COMPATIBILIDAD_Y_PENDIENTES_INSTITUCIONALES.md` |
| M | `docs/fase17_2/10_ROLES_Y_AUTORIZACION_TECNICA.md` |
| M | `docs/fase17_2/12_ESTADOS_DE_USUARIO_Y_DATOS_AUTORIZADOS.md` |
| M | `docs/fase17_2/14_CONTROL_LIBERACION_PERMANENTE.md` |
| M | `docs/fase17_2/15_RESULTADOS_PRUEBAS.md` |
| M | `docs/fase17_2/16_ENTREGA_FINAL_PROCEDIMIENTOS.md` |
| A | `docs/fase17_2/17_MATRIZ_AUTORIZACION.md` |
| A | `docs/fase17_2/18_MATRIZ_DOMINIOS.md` |
| A | `docs/fase17_2/19_AUDITORIA_DE_ESCRITURAS.md` |
| M | `docs/fase17_2/MATRIZ_AUDITORIA_38_TABLAS.md` |
| M | `docs/fase17_2/evidencia_final/control_antes.txt` |
| M | `docs/fase17_2/evidencia_final/control_comparar_A.json` |
| M | `docs/fase17_2/evidencia_final/control_comparar_B.json` |
| M | `docs/fase17_2/evidencia_final/control_despues.txt` |
| M | `docs/fase17_2/evidencia_final/esquema_A.txt` |
| M | `docs/fase17_2/evidencia_final/esquema_B.txt` |
| M | `docs/fase17_2/evidencia_final/lint.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/activacion.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/admin.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/autdatos_false.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/autdatos_true.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/capturas_admin/03_permisos_nacional.png` |
| M | `docs/fase17_2/evidencia_final/navegador/capturas_admin/04_permisos_tecnico.png` |
| M | `docs/fase17_2/evidencia_final/navegador/capturas_admin/06_reautenticacion.png` |
| M | `docs/fase17_2/evidencia_final/navegador/capturas_admin/07_alta_error_password.png` |
| M | `docs/fase17_2/evidencia_final/navegador/capturas_admin/09_cuenta_creada.png` |
| M | `docs/fase17_2/evidencia_final/navegador/capturas_admin/12_desactivar.png` |
| M | `docs/fase17_2/evidencia_final/navegador/capturas_admin/16_tecnico_solo_consulta.png` |
| M | `docs/fase17_2/evidencia_final/navegador/f14.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/f16.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/h20.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/s2.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/s2sol.txt` |
| M | `docs/fase17_2/evidencia_final/navegador/s2var.txt` |
| M | `docs/fase17_2/evidencia_final/navegadores_resumen.txt` |
| A | `docs/fase17_2/evidencia_final/no_regresion_h20.txt` |
| A | `docs/fase17_2/evidencia_final/privilegios_y_autorizacion_json.txt` |
| M | `docs/fase17_2/evidencia_final/regresion_plantilla_A.txt` |
| M | `docs/fase17_2/evidencia_final/regresion_plantilla_B.txt` |
| M | `docs/fase17_2/evidencia_final/sha.txt` |

## Dependencias

Sin cambios en `composer.json`, `composer.lock`, `package.json` ni `package-lock.json` (sin dependencias nuevas).

## Archivos no modificados que se verificaron expresamente

- `despliega-app` (/usr/local/bin): no es parte del repositorio ni se modificó.
- Ninguna migración ni seeder institucional: `database/migrations` no existe; `DatabaseSeeder` no escribe en catálogos.
- Archivos AÑADIDOS por esta fase que serían secretos o artefactos prohibidos (`.env`, claves `.pem`, TAR, volcados `.sql`/`.dump`): 0 (los `.sql`, `.tar.gz` y `.env.example` que ya existían en el repositorio son de fases anteriores y no se tocaron).
