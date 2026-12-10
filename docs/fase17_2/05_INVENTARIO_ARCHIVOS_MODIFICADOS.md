# Fase 17.2 · Inventario de archivos modificados (cierre definitivo: frente a bbc2115)
Base: `bbc2115` · HEAD: `807ec0d7528ba82bbc7960ed75f0e4ea8ef74246` · generado: 2026-12-10T00:41Z

## Código operativo (viaja en el paquete)

| Estado | Archivo |
|---|---|
| M | `app/Console/Commands/VersionAnfeca.php` |
| M | `app/Http/Controllers/Admin/PanelAdminController.php` |
| M | `app/Http/Controllers/Coordinacion/CoordinadoresController.php` |
| M | `app/Models/Cuenta.php` |
| M | `app/Services/Admin/AutorizacionInicialAdmin.php` |
| M | `app/Services/Admin/CuentasAdmin.php` |
| M | `app/Services/Admin/PanelTecnico.php` |
| M | `app/Services/Admin/VersionCandidato.php` |
| M | `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php` |
| M | `app/Services/Anfeca/PersistenciaAntecedentes.php` |
| M | `app/Services/Coordinacion/AlcanceZona.php` |
| M | `autorizacion_admin/README.md` |
| M | `config/anfeca_8088.php` |
| M | `config/anfeca_admin.php` |
| M | `database/sql/oficial/CORRECCIONES_AUTORIZADAS.md` |
| M | `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` |
| M | `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql.sha256` |
| M | `resources/js/components/admin/AdminUsuarios.vue` |

## Herramientas institucionales y de operación (scripts/operacion)

| Estado | Archivo |
|---|---|
| M | `scripts/operacion/autorizacion_admin/emitir_autorizacion.php` |
| M | `scripts/operacion/paquete/construir_paquete_qa.sh` |
| A | `scripts/operacion/paquete/generar_version.php` |
| A | `scripts/operacion/persistencia/trasladar_almacen.sh` |
| A | `scripts/operacion/persistencia/verificar_persistencia.sh` |

## Laboratorio y pruebas (NO viajan en el paquete)

| Estado | Archivo |
|---|---|
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_navegadores.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_regresion.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/prep_f17_admin_navegador.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_c5_antecedentes.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_c5_confirmacion.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_c5_correcciones.php` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.sh` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_cierre_definitivo.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_persistencia.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_navegador.js` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_s2_aud.php` |

## Documentación y reglas (NO viajan)

| Estado | Archivo |
|---|---|
| M | `AGENTS.md` |
| M | `CLAUDE.md` |
| M | `docs/fase17/EMPAQUETADO_FINAL.md` |
| M | `docs/fase17/INICIALIZACION_ADMIN_C01.md` |
| M | `docs/fase17/PROCEDIMIENTO_ADMIN_ALTA_Y_RECUPERACION.md` |
| M | `docs/fase17/PROPUESTA_INICIALIZACION_ADMIN.md` |
| M | `docs/fase17/PROPUESTA_ROL_ADMIN_Y_PRIVILEGIOS.md` |
| M | `docs/fase17_2/01_MATRIZ_HALLAZGOS.md` |
| M | `docs/fase17_2/07_EVIDENCIAS_NO_DISPONIBLES.md` |
| M | `docs/fase17_2/09_CERTIFICADOS_HISTORICOS_SIN_EVALUACION.md` |
| A | `docs/fase17_2/20_ESTRATEGIA_PERSISTENCIA_PRIVADA.md` |
| A | `docs/fase17_2/21_ACTIVACION_ADMINISTRATIVA_Y_FIRMA_PRODUCCION.md` |

## Dependencias

Sin cambios en `composer.json`, `composer.lock`, `package.json` ni `package-lock.json` (sin dependencias nuevas).

## Archivos no modificados que se verificaron expresamente

- `despliega-app` (/usr/local/bin): no es parte del repositorio ni se modificó.
- Ninguna migración ni seeder institucional: `database/migrations` no existe; `DatabaseSeeder` no escribe en catálogos.
- Archivos AÑADIDOS por esta fase que serían secretos o artefactos prohibidos (`.env`, claves `.pem`, TAR, volcados `.sql`/`.dump`): 0 (los `.sql`, `.tar.gz` y `.env.example` que ya existían en el repositorio son de fases anteriores y no se tocaron).
