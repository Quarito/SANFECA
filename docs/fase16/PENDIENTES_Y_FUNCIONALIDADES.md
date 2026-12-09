# RC3 · Pendientes, restricciones y funcionalidades demostrables

## Funcionalidades demostrables (candidato QA)
* Solicitantes (sin cambios), Coordinación Nacional y Regional, recepción documental y física, seguimiento de registros con «Estado de solicitud» (OBS-01), evaluaciones numéricas con tabla homologada (OBS-04; mínimo 2 000, máximo 5 000), corrección de certificados, historial de acuses, visor documental, permisos por zona, estados generales 7/8/9 (H-20), encabezado/pie homologados (H-06).
* **Dictámenes (demostración con datos ficticios, bandera `ANFECA_DICTAMENES_DEMO`)**: opción única tras Evaluaciones, tarjetas y filtro por resultado (Favorable / No favorable / Improcedencia), seis formatos DIC-01..06 y vista previa PDF generada con PHP nativo; botón «Emitir dictamen» deshabilitado.

## Restricciones vigentes
Sin tablas/columnas/llaves/índices/secuencias nuevas; sin cambios de catálogos; sin Password Broker ni ANUIES; PDM apagado; sin dependencias PDF nuevas; `despliega-app` intacto; sin Evaluadores ni Excel; sin persistencia de dictámenes; sin emisión definitiva de actas ni certificados; sin despliegue en 8097/producción; `ANFECA_ETAPAS_JSON=false` y `ANFECA_DICTAMENES_DEMO=false` por omisión; Solicitantes protegido.

## Pendientes
1. Validación institucional (PHP 8.3.37/8.5.12, PostgreSQL 18.6, PHP-FPM, permisos/SELinux reales) y activación controlada de Dictámenes.
2. Máximo de 5 000 puntos por verificar contra la convocatoria vigente; `modalidades_sin_puntuacion` (H-10) pendiente de decisión.
3. Modelo de datos institucional para: evaluadores y asignación, instrumento Excel, persistencia/emisión de dictámenes, actas y emisión de certificados (suspendidos).
4. Opciones «Actas» y «Reportes» del 8097: no se reintroducen en el menú (H-01).
5. `pruebas_s2_navegador.js` no re-ejecutada por requerir estado de datos previo.
6. No se declara cerrada la Fase 16, la Fase 15 ni H-20 hasta la validación institucional. El SQL institucional se prepara por separado.
