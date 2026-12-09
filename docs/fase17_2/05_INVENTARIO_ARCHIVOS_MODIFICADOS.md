# Fase 17.2 · Inventario de archivos modificados (adecuación del rol admin: diferencias respecto de f88fa54)

Base: `f88fa54` · HEAD: `813686415bef9e6788d550b79c3ea56475885129` · generado: 2026-12-09T21:18Z

## Código operativo (viaja en el paquete)

| Estado | Archivo |
|---|---|
| M | `app/Console/Commands/AdminAltaAnfeca.php` |
| M | `app/Console/Commands/AdminEstadoAnfeca.php` |
| M | `app/Console/Commands/AuditarCatalogosAnfeca.php` |
| M | `app/Http/Controllers/Admin/ActivacionAdminController.php` |
| M | `app/Http/Controllers/Auth/LoginController.php` |
| M | `app/Http/Middleware/AccesoAdmin.php` |
| M | `app/Http/Middleware/SoloSolicitantes.php` |
| M | `app/Models/Cuenta.php` |
| M | `app/Services/Admin/AutorizacionTecnica.php` |
| M | `app/Services/Admin/CuentasAdmin.php` |
| M | `app/Services/Admin/InicializacionAdmin.php` |
| M | `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php` |
| M | `app/Services/Anfeca/Autenticacion/RecuperacionCuentas.php` |
| M | `app/Services/Anfeca/Autenticacion/ResolucionIdentificador.php` |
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
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_proteccion_catalogos.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_rol_admin.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_seguridad_final.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso_ampliado.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_persistencia.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_despliegue_sin_operaciones.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_inicializacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_regionales.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_h20_operacion.sh` |

## Documentación y reglas (NO viajan)

| Estado | Archivo |
|---|---|
| M | `AGENTS.md` |
| M | `CLAUDE.md` |
| M | `docs/fase17_2/01_MATRIZ_HALLAZGOS.md` |
| M | `docs/fase17_2/02_MATRIZ_DIAGNOSTICO_AUTENTICACION.md` |
| M | `docs/fase17_2/03_PLAN_INSTALACION_REVERSION_8097.md` |
| M | `docs/fase17_2/04_PROPUESTA_CONCILIACION_8097.md` |
| M | `docs/fase17_2/10_ROLES_Y_AUTORIZACION_TECNICA.md` |
| M | `docs/fase17_2/16_ENTREGA_FINAL_PROCEDIMIENTOS.md` |
| A | `docs/fase17_2/17_MATRIZ_AUTORIZACION.md` |
| M | `docs/fase17_2/MATRIZ_AUDITORIA_38_TABLAS.md` |

## Dependencias

Sin cambios en `composer.json`, `composer.lock`, `package.json` ni `package-lock.json` (sin dependencias nuevas).

## Archivos no modificados que se verificaron expresamente

- `despliega-app` (/usr/local/bin): no es parte del repositorio ni se modificó.
- Ninguna migración ni seeder institucional: `database/migrations` no existe; `DatabaseSeeder` no escribe en catálogos.
- Archivos AÑADIDOS por esta fase que serían secretos o artefactos prohibidos (`.env`, claves `.pem`, TAR, volcados `.sql`/`.dump`): 0 (los `.sql`, `.tar.gz` y `.env.example` que ya existían en el repositorio son de fases anteriores y no se tocaron).
