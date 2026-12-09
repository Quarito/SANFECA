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

13. Autorización de datos (Fase 17, ADR-003): `usuario.usua_estatus` expresa solo la habilitación de la cuenta (ACTIVO/INACTIVO; DATOS_AUTORIZADOS es un valor histórico reconocido); la autorización de datos personales es evidencia independiente por persona (`AutorizacionDatos`); el acceso de coordinadores no depende de ella; no inferir autorizaciones ni inventar fechas; no convertir registros históricos masivamente sin autorización; `ANFECA_AUTORIZACION_JSON=false` por omisión.

14. Control permanente de liberación (Fase 17, `docs/arquitectura/CONTROL_LIBERACION.md`): ninguna entrega se considera concluida sin auditoría estructural (`anfeca:verificar-esquema`, `anfeca:auditar-modelo`) y semántica de los atributos afectados, revisión de las operaciones de escritura (`scripts/operacion/auditoria/escanear_persistencia.py`), validación de catálogos, roles y privilegios, pruebas de persistencia, autenticación y seguridad (matriz de rutas × perfiles), revisión del almacenamiento privado, regresión funcional, inventario de diferencias autorizadas, registro de hallazgos abiertos, procedimiento de reversión y autorización de liberación. El código se adapta al modelo institucional, nunca al revés: no modificar nulabilidad, restricciones ni relaciones para resolver deficiencias del código; compatibilidad física no es autorización institucional; el perfil `admin` técnico es independiente del superusuario y no adquiere facultades académicas; no incorporar terminal web, SQL arbitrario, ejecución de comandos, edición de JSON o `.env`, ni suplantación; el acceso se concede por rol y privilegios, nunca por correos en el código.
15. Modelo institucional vigente (precisión posterior a la Fase 17): la referencia principal de TODA auditoría y entrega es el modelo PowerDesigner institucional de **38 tablas** (firma `38|190|38|38|38|98`; `anfeca_modelo_38_tablas_vigente.sql`; `anfeca:verificar-esquema` usa `--referencia=vigente` por omisión). Las referencias de 36 y 37 tablas son **antecedentes históricos**: sus diferencias frente al modelo vigente no se clasifican como ampliaciones no autorizadas. Los elementos del modelo vigente se verifican individualmente (atributos, tipos, nulabilidad, relaciones, restricciones, índices, secuencias) y la auditoría semántica y funcional de cada atributo sigue siendo obligatoria. Ver `docs/arquitectura/MODELO_INSTITUCIONAL_38_TABLAS.md`.
16. Inicialización del Admin técnico (Fase 17.1 final, `docs/fase17/INICIALIZACION_ADMIN_C01.md`): sin `.env`, SQL ni Artisan para quien despliega. La confianza es una **autorización firmada por la institución dentro del paquete** (`autorizacion_admin/`, no versionada; identidad solo como KDF; origen por `APP_URL`; ventana ≤ 24 h desde la primera solicitud web, persistente en el almacén privado, sin reinicio; enlace de 30 min, uno nuevo invalida el anterior). El correo por sí solo no concede nada; el privilegio lo da el rol `admin` tras titularidad del buzón y alta transaccional (un rechazo revierte todo y no consume la activación). Cierre persistente (marca o cuenta `admin`; no se reabre por Admin inactivo). El catálogo `admin` (5 filas) solo se inserta con autorización expresa firmada. Pruebas del 8097 y producción usan autorizaciones distintas. En producción no se abre con correo simulado y los registros enmascaran enlaces. El perfil regional es el rol `coordinador` con la zona por institución.

Vigentes además: estados administrativos BO=7, EN=8, CO=9; `ANFECA_ETAPAS_JSON=false` por omisión hasta superar los controles institucionales; PDM apagado; sin Password Broker ni ANUIES; no modificar `/usr/local/bin/despliega-app`; no desplegar en 8097/producción sin autorización; una inconsistencia nunca desbloquea un expediente.
