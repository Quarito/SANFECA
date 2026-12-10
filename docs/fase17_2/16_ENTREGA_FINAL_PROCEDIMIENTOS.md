# Fase 17.2 · Entrega final: procedimientos, llave pública y diagnóstico de solo lectura

**No se generó TAR.** La institución construye `certificacion_anfeca-1.0.9.tar.gz` con su procedimiento y su lista permitida (`scripts/operacion/paquete/LISTA_PERMITIDA.txt`). La causa del incidente real del superusuario **no está confirmada**; solo hay causas posibles corregidas y probadas en laboratorio (documento 02).

## 1. El despliegue NO necesita modificar catálogos
- Sin migraciones, sin seeders institucionales, sin DDL, sin reinicio de secuencias, sin cambios de permisos PostgreSQL, sin `composer update` ni dependencias nuevas.
- La aplicación no inserta, actualiza ni elimina filas de los 15 catálogos protegidos (matriz de 38 tablas, control de liberación L5 y pruebas preventivas con rol PostgreSQL de solo lectura sobre catálogos: `42501` en los 15).
- La activación del Admin técnico usa el rol institucional **`admin` (ID 4) existente** (en 8097 ya existe; en otros ambientes lo registra la institución); si no existiera, se niega (`rol_admin_no_existe`) en lugar de crearlo.
- Los valores no autorizados o pendientes que ya existan en 8097 (privilegio `admin_usuarios`, asignación del participante, organismos duplicados 4–6; los privilegios 1–4, sus asignaciones confirmadas y el rol 4 admin SÍ están autorizados) son **hallazgos de datos** con propuesta separada (documento 04); no bloquean la instalación.

## 2. Requisitos exactos de la llave pública institucional
| Requisito | Valor |
|---|---|
| Ubicación | `config/institucional/llave_publica_admin.pem` (en el árbol de código; **no** junto a `autorizacion_admin/`) |
| Formato | PEM de llave **pública** RSA (`-----BEGIN PUBLIC KEY-----`, SPKI); la emite `scripts/operacion/autorizacion_admin/emitir_autorizacion.php claves` (RSA 3072 bits; se admite ≥ 2048) |
| Algoritmo de firma | RSA con SHA-256 (PKCS#1 v1.5), extensión `openssl` de PHP; sin `sodium` |
| Permisos | lectura para el usuario del servicio web (644); propiedad de la institución |
| Llave privada | se guarda **fuera** del servidor, del repositorio y del paquete; nunca se sube a GitHub |
| Si falta, es ilegible o es otra | **ninguna** autorización técnica es válida (denegación por defecto): inexistente, inválida o sustituida no habilitan accesos (F172S-11) |
| Entornos | la variable `ANFECA_LLAVE_PUBLICA_LAB` solo se admite con `APP_ENV` local/testing; en producción se ignora |
| Verificación | `php artisan anfeca:admin-estado` imprime la **huella SHA-256** de la llave vigente (sin imprimir la llave); la huella del código (`anfeca:version`) la incluye porque `config/` forma parte de la huella |
| Rotación | colocar la nueva llave **invalida** las autorizaciones firmadas con la anterior; hay que reemitirlas |

## 3. Procedimiento de instalación (sobre 8097, tras la autorización institucional; no se ejecutó aquí)
Ver `03_PLAN_INSTALACION_REVERSION_8097.md` (pasos 0–3). Resumen:
1. Respaldo coordinado (archivos, metadatos, `.env`, almacén privado, PostgreSQL). `.env` no se sobrescribe.
2. Extracción en directorio nuevo, copia con `install -m`, permisos 755/644, `config:clear route:clear view:clear`.
3. La institución coloca `config/institucional/llave_publica_admin.pem` y, si activará el perfil técnico, `autorizacion_admin/autorizacion.json` firmada (origen = `APP_URL`, ventana ≤ 24 h).
4. `php artisan anfeca:version` (versión verificable; `VERSION_CANDIDATO.json` lo genera el empaquetado con `anfeca:version --generar --numero=1.0.9 --commit=<sha>`).
5. `php artisan anfeca:verificar-esquema` y `php artisan anfeca:verificar-liberacion --antes=<exportación previa>` (solo lectura).
6. Validar `/login`, `/coordinacion` y los recursos de `public/build` (HTTP 200).

## 4. Procedimiento de reversión
1. Restaurar archivos y metadatos desde el respaldo; retirar los residuales nuevos (listados en el documento 03 §4).
2. **La base no requiere reversión** (esta versión no escribe en catálogos ni crea objetos). Las cuentas administrativas creadas por la activación son datos operativos: solo se retiran con un procedimiento institucional explícito.
3. Conservar `admin_tecnico/` y `auditoria_admin/` del almacén privado (evidencia).
4. Verificar HTTP 200 y `anfeca:verificar-esquema`.

## 5. Comandos de diagnóstico del superusuario real — EXCLUSIVAMENTE de lectura
```bash
php artisan anfeca:acceso <identificador-del-superusuario>      # rol, estatus, persona, clase de hash, destino, sesión/cookie, causas (sin secretos)
php artisan anfeca:admin-estado                                   # activación inicial, llave pública (huella), cuentas técnicas, correo efectivo
php artisan anfeca:coordinadores-compatibilidad                   # cuentas administrativas históricas y su estado
php artisan anfeca:auditar-catalogos --json                       # contenido de los 15 catálogos (no escribe)
php artisan anfeca:verificar-liberacion --antes=<archivo>         # estructura, catálogos, huérfanos, escrituras no autorizadas
php artisan anfeca:verificar-esquema                              # 38 tablas vs el modelo vigente
php artisan anfeca:version                                        # versión verificable del código instalado
```
Consultas SQL de solo lectura: véase el documento 04 §5 y, para el superusuario: `SELECT u.usua_id_usuario, u.usua_nombre, r.rol_nombre, u.usua_estatus, p.pers_activo FROM usuario u JOIN rol r ON r.rol_id_rol=u.usua_id_rol JOIN persona p ON p.pers_id_persona=u.usua_id_persona WHERE r.rol_nombre='superusuario';` y duplicados: `SELECT lower(usua_nombre), count(*) FROM usuario GROUP BY 1 HAVING count(*)>1;`. No restablecer hashes ni crear accesos especiales.

## 6. Limitaciones declaradas
Versiones institucionales (PHP 8.5.12, PostgreSQL 18.6 y, después, PHP 8.3.37) **no probadas aquí** (laboratorio: PHP 8.3.6, PostgreSQL 16.15): la validación es institucional. La causa real del incidente del superusuario **no está confirmada**.

## 7. Cierre diferencial: configuración, lista permitida y verificación de no regresión
- **Configuración necesaria:** `ANFECA_AUTORIZACION_JSON=true` (lo fija el responsable institucional; el código no cambia interruptores) con almacenamiento privado persistente y respaldado; sin ella las nuevas autorizaciones de datos se rechazan (no hay recurso a PostgreSQL). Lectura de los 5 casos históricos `DATOS_AUTORIZADOS`: sin cambios.
- **Asignaciones requeridas en `rol_privilegio`** (solo lectura previa con `anfeca:auditar-catalogos`): superusuario→1,2,3; coordinador→1,2; admin→4. Sin ellas, acceso denegado (`anfeca:acceso <identificador>` → `SIN_PRIVILEGIO_ASIGNADO`).
- **No regresión de H-20 (solo lectura, desde el repositorio Git):** `bash scripts/operacion/auditoria/no_regresion_h20.sh f88fa54` → «H-20 INTACTO». Evidencia: `evidencia_final/no_regresion_h20.txt`.
- **Lista permitida de empaquetado:** `scripts/operacion/paquete/LISTA_PERMITIDA.txt` (sin cambios en esta continuación). Código operativo modificado que viaja: `app/Console/Commands/{AuditarCatalogosAnfeca,AutorizacionAnfeca}.php`, `app/Models/Cuenta.php`, `app/Services/Admin/{AutorizacionAdmin,CuentasAdmin,PanelTecnico}.php`, `app/Services/Anfeca/AutorizacionDatos.php`, `app/Services/Anfeca/Autenticacion/DiagnosticoAcceso.php`, `app/Services/Coordinacion/AdministracionCoordinador.php`, `config/anfeca_8088.php`, `database/referencia_institucional/catalogos_referencia.json`. No viajan (la lista los excluye): `scripts/`, `docs/`, pruebas, fixtures, llaves, `.env`, SQL.
- **Reversión de esta continuación:** restaurar los archivos listados desde el respaldo (la base no se modifica). Las autorizaciones JSON ya registradas se conservan (evidencia): tras restaurar una copia de la base, `php artisan anfeca:autorizacion tras-restauracion`.

## 8. Cierre definitivo: dónde está cada entregable
1. Commit final y archivos modificados: `05_INVENTARIO_ARCHIVOS_MODIFICADOS.md` (frente a `bbc2115`). 2. Evidencias de pruebas: `15_RESULTADOS_PRUEBAS.md` §8 y `evidencia_final/cierre_definitivo/`. 3. SQL oficial corregido: `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` (SHA-256 `ec95c06f…1774`; se entrega aparte del TAR). 4. Manifiesto de versión: `VERSION_CANDIDATO.json` dentro del TAR (generado por `scripts/operacion/paquete/generar_version.php`). 5. Actualización puntual sobre 8097: `22_PROCEDIMIENTO_ACTUALIZACION_8097.md`. 6. Persistencia y reversión: `20_ESTRATEGIA_PERSISTENCIA_PRIVADA.md` + `scripts/operacion/persistencia/`. 7. TAR y SHA-256: ver el informe de entrega (se construye con `ANFECA_VERSION_CANDIDATO=1.0.9 scripts/operacion/paquete/construir_paquete_qa.sh <salida> <commit>`). 8. Firma de la autorización inicial de producción: `21_ACTIVACION_ADMINISTRATIVA_Y_FIRMA_PRODUCCION.md`. 9. Pendientes institucionales: `23_PENDIENTES_INSTITUCIONALES.md`.
**El TAR no contiene** llaves privadas, contraseñas, credenciales, `.env`, expedientes, acuses, almacén privado, SQL ni autorizaciones particulares de 8097 (lista permitida + exclusiones; verificado en el inventario del paquete).
