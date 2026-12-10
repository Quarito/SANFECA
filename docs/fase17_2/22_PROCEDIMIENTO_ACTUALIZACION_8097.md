# Fase 17.2 · Cierre definitivo · Procedimiento de actualización PUNTUAL sobre 8097

**Lo ejecuta el equipo institucional en el ambiente existente 8097. Este repositorio no interviene en 8097.** Candidato anterior instalado: `bbc2115` (PHP 8.5.12, Laravel 13.42.0, PostgreSQL 18.6, 38 tablas, H-20 desactivado, autorización JSON activa). **No se modifica PostgreSQL** (ni estructura ni datos); **no se tocan** `.env`, `ANFECA_ETAPAS_JSON`, `ANFECA_AUTORIZACION_JSON`, `autorizacion_admin/autorizacion.json`, `config/institucional/llave_publica_admin.pem` ni el almacén privado.

## 1. Archivos de código que cambian respecto de `bbc2115` (viajan en el TAR integral)
`app/Console/Commands/VersionAnfeca.php` · `app/Http/Controllers/Admin/PanelAdminController.php` · `app/Http/Controllers/Coordinacion/CoordinadoresController.php` · `app/Models/Cuenta.php` · `app/Services/Admin/{AutorizacionInicialAdmin,CuentasAdmin,PanelTecnico,VersionCandidato}.php` · `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php` · `app/Services/Anfeca/PersistenciaAntecedentes.php` · `app/Services/Coordinacion/AlcanceZona.php` · `config/anfeca_8088.php` · `config/anfeca_admin.php` · `resources/js/components/admin/AdminUsuarios.vue` (+ `public/build` recompilado) · `VERSION_CANDIDATO.json` (nuevo). **No cambian** `EtapasSolicitud` ni ningún componente H-20 (`scripts/operacion/auditoria/no_regresion_h20.sh`), `AutorizacionDatos`, dictámenes, solicitantes ni catálogos.
Fuera del TAR (se entregan aparte): `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` (+ `.sha256`) corregido, SHA-256 `ec95c06f75da53a00b65ccaca65ac59eb17789733db78409c4f3308fe64a1774` (ya instalado en 8097 por la institución: **verificar que coincide**).

## 2. Antes (solo lectura)
1. Respaldo coordinado (archivos + PostgreSQL + almacén privado) con los scripts de `scripts/operacion/`.
2. `php artisan anfeca:version` (estado actual), `php artisan anfeca:verificar-esquema` (esperado: sin diferencias contra la referencia corregida), `php artisan anfeca:auditar-catalogos --exportar=/ruta/antes.json`.
3. Persistencia: `bash scripts/operacion/persistencia/verificar_persistencia.sh /ruta/inventario_antes.txt` (documento 20). **Recomendado trasladar el almacén a un volumen persistente ANTES de actualizar el código** (así la actualización no puede eliminarlo).

## 3. Actualización
1. Extraer `certificacion_anfeca-1.0.9.tar.gz` en un directorio NUEVO (`tar --no-same-owner --no-same-permissions`); verificar su SHA-256 contra el archivo `.sha256` de la entrega.
2. Conservar de la versión actual: `.env`, `storage/` (o el enlace al volumen persistente), `config/institucional/llave_publica_admin.pem`, `autorizacion_admin/autorizacion.json` (si existe), `database/sql/oficial/*.sql` corregido y su `.sha256`, `vendor/` si no cambió `composer.lock`.
3. Sustituir el código por el de la versión nueva (directorio nuevo + conmutación, no copia parcial); permisos 755/644; propietario del servicio web.
4. `php artisan config:clear && route:clear && view:clear`.
5. Si se aplicó algún ajuste local al paquete: `php artisan anfeca:version --declarar-ajustes --motivo="…"` (documento 15 §OBS-01).

## 4. Verificación posterior (solo lectura)
| Comprobación | Esperado |
|---|---|
| `php artisan anfeca:version` | `identificada` con versión 1.0.9 y el commit del paquete (o «identificada_con_ajustes» si se declararon ajustes); modelo SQL: «COINCIDE» |
| Admin → Diagnóstico → «Versión del candidato instalado» | Ya no «NO IDENTIFICABLE» |
| `php artisan anfeca:verificar-esquema` | 38/38 tablas, 190/190 atributos, 38 FK, 98 índices, 38 secuencias, **sin diferencias** (cert_id_evaluacion integer NULL) |
| `php artisan anfeca:verificar-liberacion --antes=/ruta/antes.json` | Sin cambios en catálogos (los 10 históricos coinciden; pendientes de aprobación se informan) |
| Admin → Usuarios | Estado ACTIVO/INACTIVO; los solicitantes históricos con «Datos autorizados (antecedente histórico)» en columna aparte; sin «DATOS_AUTORIZADOS» |
| Admin → Diagnóstico → Incidencias | Si el almacén sigue en la versión: «Persistencia: …» (no «Evidencia de etapas pendiente»); el coordinador inactivo de zona 1 ya no figura como error |
| Dictámenes, solicitantes, Coordinación, acuses | Sin cambios (3 solicitudes completadas con sus 3 acuses originales) |
| `bash scripts/operacion/auditoria/no_regresion_h20.sh f88fa54` (desde el repositorio) | H-20 intacto |

## 5. Reversión
Reconmutar al directorio de la versión anterior (`bbc2115`), restaurando `config:clear`. La base no requiere reversión (no se modificó). El almacén privado (volumen) es común a ambas versiones.

## 6. Ajuste complementario 1.0.9 · exclusiones y dependencias (obligatorio)
- **Persistencia por bind mount (ya implementada por la institución):** `/var/lib/anfeca/8097/private` → `/var/www/ANFECA_8097/storage/app/private`. La actualización **no** debe tocar `storage/app/private`: nada de `rm -rf storage`, `rsync --delete`, `mv`/renombrar el directorio de la versión con el montaje activo, ni desmontar sin necesidad. **PHP-FPM depende del montaje** (arrancar después; reiniciar tras cambios; `RequiresMountsFor=`). Verificación posterior: Diagnóstico → «Persistencia del almacén privado» = «Montaje externo (bind mount)».
- **Referencia consolidada de catálogos:** el paquete incluye `database/referencia_institucional/catalogos_referencia.json` (referencia **incompleta** para los 10 catálogos históricos). **No debe sustituir** la consolidada integrada por la institución: antes de copiar, `sha256sum` del archivo instalado; después, comprobar que no cambió (si el despliegue lo sobrescribió, restaurar la copia previa). El diagnóstico muestra «Referencia de catálogos (SHA-256)» y avisa si difiere de la empaquetada (es lo esperado en 8097). La referencia ya no forma parte de la huella del código.
- **Lista de conservación en la actualización:** `.env` · `storage/app/private` (montaje) · `config/institucional/llave_publica_admin.pem` · `autorizacion_admin/autorizacion.json` · `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` (+ `.sha256`, SHA-256 `ec95c06f…1774`) · `database/referencia_institucional/catalogos_referencia.json` (consolidada) · `VERSION_AJUSTES.json` si existe.
- **Indicadores de Evaluaciones (OBS-17.2-08):** tras desplegar, comprobar que las tarjetas «Pendientes» y «Con evaluación registrada» cambian al guardar una evaluación, sin F5 (requiere los recursos `public/build` nuevos).
