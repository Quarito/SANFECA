<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

## REGLAS ARQUITECTÓNICAS PERMANENTES (ANFECA) — obligatorias en todas las fases

Fuente: `docs/arquitectura/REGLAS_ARQUITECTURA.md`, `docs/arquitectura/POLITICA_PERSISTENCIA.md`, `docs/arquitectura/decisiones/ADR-001-PERSISTENCIA-ETAPAS.md` y `docs/deuda_tecnica/DT-001-PERSISTENCIA-ETAPAS.md`. Leerlas antes de desarrollar.

1. PostgreSQL es la fuente de verdad preferente para la información crítica.
2. Antes de desarrollar una funcionalidad, identificar dónde persistirá cada dato.
3. No usar almacenamiento externo para nuevas autorizaciones, estados o decisiones críticas sin aprobación expresa.
4. No modificar el modelo institucional (tablas, columnas, llaves, índices, secuencias, catálogos, migraciones estructurales) sin autorización.
5. No reutilizar atributos con una finalidad distinta a la establecida en el modelo.
6. Documentar las limitaciones del modelo antes de implementar soluciones alternativas.
7. Toda excepción requiere justificación, respaldo, recuperación, reversión y pruebas (ADR + deuda técnica).
8. Las actualizaciones de código no eliminan ni sustituyen información operativa; los paquetes no incluyen datos operativos.
9. Proteger siempre las funcionalidades existentes en producción (Solicitantes).
10. No declarar cerrada una implementación solo con pruebas de laboratorio: distinguir implementación, validación de laboratorio, validación institucional, riesgos, bloqueadores y deuda técnica.

11. Los PDF nuevos se generan con PHP nativo (`PdfNativo`); no incorporar Dompdf, TCPDF, FPDF ni otras dependencias documentales, procesos externos ni servicios de Internet; no modificar `GeneradorAcuse.php`, `PublicacionAcuse.php` ni `PdfNativo.php` sin autorización (ADR-002).

12. Despliegue (Fase 16, `docs/arquitectura/REGLAS_DESPLIEGUE.md`): no copiar atributos del laboratorio al servidor activo; no usar `cp -a` para superponer overlays; no trasladar permisos 700/600 a recursos públicos; verificar propietarios, permisos y SELinux; validar todos los recursos públicos por HTTP antes de publicar el manifiesto; Artisan con ruta absoluta y usuario autorizado; respaldar archivos y metadatos; registrar línea, instrucción y código de salida de cada error; incluir archivos residuales en la reversión; verificar HTTP 200 tras instalar o revertir; no usar el 8097 como laboratorio de ensayo y error.

13. Autorización de datos (Fase 17, ADR-003): `usuario.usua_estatus` expresa solo la habilitación de la cuenta (ACTIVO/INACTIVO; DATOS_AUTORIZADOS es un valor histórico reconocido); la autorización de datos personales es evidencia independiente por persona (`AutorizacionDatos`); el acceso de coordinadores no depende de ella; no inferir autorizaciones ni inventar fechas; no convertir registros históricos masivamente sin autorización; la única escritura de la autorización es el JSON de `AutorizacionDatos` (requiere `ANFECA_AUTORIZACION_JSON=true`; sin él se rechaza, ver regla 18).

14. Control permanente de liberación (Fase 17, `docs/arquitectura/CONTROL_LIBERACION.md`): ninguna entrega se considera concluida sin auditoría estructural (`anfeca:verificar-esquema`, `anfeca:auditar-modelo`) y semántica de los atributos afectados, revisión de las operaciones de escritura (`scripts/operacion/auditoria/escanear_persistencia.py`), validación de catálogos, roles y privilegios, pruebas de persistencia, autenticación y seguridad (matriz de rutas × perfiles), revisión del almacenamiento privado, regresión funcional, inventario de diferencias autorizadas, registro de hallazgos abiertos, procedimiento de reversión y autorización de liberación. El código se adapta al modelo institucional, nunca al revés: no modificar nulabilidad, restricciones ni relaciones para resolver deficiencias del código; compatibilidad física no es autorización institucional; el perfil técnico (superusuario con autorización firmada) no adquiere facultades académicas; no incorporar terminal web, SQL arbitrario, ejecución de comandos, edición de JSON o `.env`, ni suplantación; el acceso se concede por rol institucional (y, en el perfil técnico, por autorización firmada), nunca por privilegios ni por correos en el código.
15. Modelo institucional vigente (precisión posterior a la Fase 17): la referencia principal de TODA auditoría y entrega es el modelo PowerDesigner institucional de **38 tablas** (firma `38|190|38|38|38|98`; `anfeca_modelo_38_tablas_vigente.sql`; `anfeca:verificar-esquema` usa `--referencia=vigente` por omisión). Las referencias de 36 y 37 tablas son **antecedentes históricos**: sus diferencias frente al modelo vigente no se clasifican como ampliaciones no autorizadas. Los elementos del modelo vigente se verifican individualmente (atributos, tipos, nulabilidad, relaciones, restricciones, índices, secuencias) y la auditoría semántica y funcional de cada atributo sigue siendo obligatoria. Ver `docs/arquitectura/MODELO_INSTITUCIONAL_38_TABLAS.md`.
16. Roles, privilegios y Administración técnica (Fase 17.2, cierre diferencial; `docs/fase17_2/10_ROLES_Y_AUTORIZACION_TECNICA.md`, `17_MATRIZ_AUTORIZACION.md`): catálogo ROL autorizado: **1 solicitante, 2 coordinador, 3 superusuario, 4 admin**; ningún otro rol (ni `coordinador_zona_N`, ni roles por zona). **Admin = solo Administración técnica; superusuario = Coordinación nacional académica; coordinador = Coordinación regional; solicitante = trámites propios.** Privilegios institucionales confirmados: **1 `consultar_solicitudes`, 2 `consultar_expedientes`, 3 `alcance_nacional`, 4 `admin_tecnico`**; asignaciones confirmadas (ROL_PRIVILEGIO): superusuario → 1, 2, 3; coordinador → 1, 2; admin → 4. Se integran al mecanismo efectivo existente (`Cuenta::tienePrivilegio()` → `puedeConsultarSolicitudes/Expedientes`, `tieneAlcanceNacional`, `esAdminTecnico`; middleware, políticas y `AlcanceZona` sin cambios de estructura; **no hay sistema de permisos paralelo**): rol + privilegio asignado, **denegado por defecto** si falta la asignación. El **solicitante no depende de privilegios** (su asignación está pendiente de definición; no se bloquea por su ausencia y su acceso se limita a sus propios registros). Un solo privilegio técnico (`admin_tecnico`); **`admin_usuarios` (privilegio 5, observado en 8097) NO está autorizado y ninguna operación depende de él**: la gestión de cuentas se rige por la facultad `usuarios` de la autorización firmada. **La aplicación NUNCA inserta roles, privilegios ni asignaciones** (el rol admin y sus asignaciones los crea una operación institucional; si no existe el rol, la activación se niega). El rol admin **nunca adquiere facultades académicas**, ni aun sin autorización, con firma inválida, sin llave pública o sin almacén privado; el superusuario **no adquiere facultades técnicas**. Se conservan autorizaciones firmadas (RSA-SHA256), llave pública institucional en `config/institucional/`, identidad, revocación, facultades explícitas (`tecnico`/`usuarios`), reautenticación, auditoría operativa y coexistencia de perfiles por persona.
17. Catálogos institucionales de solo lectura (Fase 17.2, `docs/fase17_2/14_CONTROL_LIBERACION_PERMANENTE.md`): **el desarrollo se adapta al modelo y a los catálogos institucionales, nunca al contrario**. La autorización del rol admin **no se extiende** a ningún otro catálogo (privilegio, rol_privilegio, organismo_accede_certificacion, c_estado_solicitud, documento, estado_documento, nivel_profesional, area_certificacion, articulo_subindice, tipo_convocatoria, tipo_comunicacion, tipo_dictamen, tipo_personal_academico, convocatoria): conservan exactamente los valores definidos por el responsable técnico; solo los privilegios 1–4 y las asignaciones confirmadas (regla 16) están autorizados: `admin_usuarios`, los privilegios/asignaciones incorporados por el desarrollo y las asignaciones del solicitante son pendientes de definición. Prohibido en el código, scripts de instalación y pruebas operativas: crear tablas, atributos, llaves, índices o secuencias; modificar tipos, nulabilidad o restricciones; crear roles, privilegios o asignaciones; insertar, actualizar o eliminar valores de los 15 catálogos protegidos (rol, privilegio, rol_privilegio, organismo_accede_certificacion, c_estado_solicitud, documento, estado_documento, nivel_profesional, area_certificacion, articulo_subindice, tipo_convocatoria, tipo_comunicacion, tipo_dictamen, tipo_personal_academico, convocatoria); reiniciar secuencias; ejecutar migraciones o seeders institucionales; modificar permisos PostgreSQL de la aplicación. Operaciones autorizadas que se conservan: registro de títulos profesionales (`estudio_profesional`) y carga SEPOMEX. Toda liberación pasa por `anfeca:verificar-liberacion` (solo lectura: estructura, contenido de catálogos antes/después, integridad referencial, escrituras no autorizadas, permisos; códigos 0 verificado · 1 hallazgos · 2 sin conexión · 3 referencia ilegible · 4 NO VERIFICABLE) y por las pruebas preventivas `pruebas_f172_proteccion_catalogos.sh`. La referencia institucional no se regenera. Un valor no institucional existente (p. ej. privilegio `admin_usuarios`, organismos duplicados 4–6) es un **hallazgo de datos** para una propuesta de conciliación separada, nunca algo que el instalador corrija. No generar el TAR (lo construye la institución).
18. Estado de cuenta y autorización de datos (Fase 17.2, `docs/fase17_2/12_ESTADOS_DE_USUARIO_Y_DATOS_AUTORIZADOS.md`): el dominio institucional de `usuario.usua_estatus` es **exclusivamente ACTIVO / INACTIVO**; las nuevas operaciones solo escriben esos dos valores. **`DATOS_AUTORIZADOS` NO es un valor válido para nuevas operaciones**: es un hallazgo histórico de 8097 que solo se **lee** (se reconoce la cuenta habilitada y se bloquean los datos ya autorizados), sin convertirlo, fecharlo ni fabricar evidencia; desactivar una cuenta con ese valor se rechaza (409) para no perder la autorización personal. `pers_activo` es un control independiente (NULL/false = persona no activa, fail-closed). La **autorización de datos personales** se escribe SOLO con el servicio existente `AutorizacionDatos` en su JSON privado por persona; **si el almacenamiento JSON no está disponible (`ANFECA_AUTORIZACION_JSON` desactivada o sin testigo de commit) la autorización se rechaza con un mensaje claro: nunca hay recurso silencioso a PostgreSQL**. Para operar se requiere `ANFECA_AUTORIZACION_JSON=true` (lo fija el responsable institucional; el código y el desarrollo no cambian interruptores). H-20 (`EtapasSolicitud` y servicios asociados, `ANFECA_ETAPAS_JSON`, estados BO/EN/CO y RF/FA/DP/CA) es **componente protegido: no se modifica**; su no regresión se comprueba con `scripts/operacion/auditoria/no_regresion_h20.sh f88fa54`. Los JSON de autorización de datos y de H-20 no se mezclan.
19. Dominios y catálogos observados (Fase 17.2, `docs/fase17_2/18_MATRIZ_DOMINIOS.md`): la existencia de un valor en una base de pruebas **no lo autoriza**. Se distingue: autorizado / observado / histórico / incorporado por el desarrollo / pendiente de definición (clasificación `PENDIENTE_DE_DEFINICION` en `anfeca:auditar-catalogos`, informativa). No se convierten hallazgos de auditoría en reglas de negocio ni se introducen valores de catálogo para satisfacer necesidades del código; ante una definición no confirmada: documentarla y continuar con lo autorizado, sin inventar una solución. Organismos: 1 ANFECA, 2 CACECA, 3 CACSLA autorizados; 4, 5 y 6 son duplicados detectados (solo propuesta de conciliación independiente).

Vigentes además: estados administrativos BO=7, EN=8, CO=9; `ANFECA_ETAPAS_JSON=false` por omisión hasta superar los controles institucionales; PDM apagado; sin Password Broker ni ANUIES; no modificar `/usr/local/bin/despliega-app`; no desplegar en 8097/producción sin autorización; una inconsistencia nunca desbloquea un expediente.

20. Modelo físico y versión (Fase 17.2, cierre definitivo; `docs/fase17_2/09_…`, `20_…`, `21_…`): la referencia SQL de 38 tablas vigente es `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` (SHA-256 `ec95c06f…1774`); **`certificado.cert_id_evaluacion` admite NULL (N-01)**: es una restricción física, no una regla de negocio (toda certificación nueva exige su evaluación: 0–5000, mínimo 2000; artículos 13/14 sin puntuación y por dictamen, nunca aprobación automática); los certificados históricos sin evaluación no se modifican ni se les crean evaluaciones. El estado efectivo de la cuenta que Laravel entrega a Vue es **ACTIVO/INACTIVO**; la autorización de datos se presenta por separado y `DATOS_AUTORIZADOS` solo aparece como antecedente técnico en Auditoría. `VERSION_CANDIDATO.json` (manifiesto v2 con huella por archivo; `scripts/operacion/paquete/generar_version.php`) identifica el código empaquetado y **nunca** afirma correspondencia exacta con un commit si hay ajustes (`anfeca:version --declarar-ajustes`). El almacén privado debe residir fuera del directorio de la versión (`scripts/operacion/persistencia/`): una actualización de código jamás debe eliminarlo.
