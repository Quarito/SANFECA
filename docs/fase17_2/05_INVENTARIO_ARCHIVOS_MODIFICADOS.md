# Fase 17.2 · Inventario de archivos modificados (ajuste complementario 1.0.9: frente a 3577737)
Base: `3577737` · HEAD: `87cd7bc50c6ff3a058ba504037c8c34d637afdbc` · generado: 2026-12-10T01:17Z

## Código operativo (viaja en el paquete)

| Estado | Archivo |
|---|---|
| M | `app/Services/Admin/PanelTecnico.php` |
| A | `app/Services/Admin/PersistenciaAlmacen.php` |
| M | `app/Services/Admin/VersionCandidato.php` |
| M | `resources/js/app.js` |
| A | `resources/js/components/coordinacion/EvaluacionesIndicadores.vue` |
| M | `resources/js/components/coordinacion/EvaluacionesTabla.vue` |
| M | `resources/views/coordinacion/evaluaciones.blade.php` |

## Herramientas institucionales y de operación (scripts/operacion)

| Estado | Archivo |
|---|---|
| M | `scripts/operacion/persistencia/verificar_persistencia.sh` |

## Laboratorio y pruebas (NO viajan en el paquete)

| Estado | Archivo |
|---|---|
| M | `scripts/anfeca_verificacion/laboratorio/ejecutar_regresion.sh` |
| M | `scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.js` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_ajuste_complementario.php` |
| A | `scripts/anfeca_verificacion/laboratorio/pruebas_f172_ajuste_complementario.sh` |

## Documentación y reglas (NO viajan)

| Estado | Archivo |
|---|---|
| M | `docs/fase17_2/20_ESTRATEGIA_PERSISTENCIA_PRIVADA.md` |
| M | `docs/fase17_2/22_PROCEDIMIENTO_ACTUALIZACION_8097.md` |
| M | `docs/fase17_2/23_PENDIENTES_INSTITUCIONALES.md` |
| A | `docs/fase17_2/24_EVIDENCIAS_INSTITUCIONALES_8097.md` |

## Dependencias

Sin cambios en `composer.json`, `composer.lock`, `package.json` ni `package-lock.json` (sin dependencias nuevas).

## Archivos no modificados que se verificaron expresamente

- `despliega-app` (/usr/local/bin): no es parte del repositorio ni se modificó.
- Ninguna migración ni seeder institucional: `database/migrations` no existe; `DatabaseSeeder` no escribe en catálogos.
- Archivos AÑADIDOS por esta fase que serían secretos o artefactos prohibidos (`.env`, claves `.pem`, TAR, volcados `.sql`/`.dump`): 0 (los `.sql`, `.tar.gz` y `.env.example` que ya existían en el repositorio son de fases anteriores y no se tocaron).
