# Fase 18 · Matriz de pruebas (laboratorio; no constituye aceptación institucional)

Las verificaciones se identifican en cada suite. Resultado: PASS / FAIL / BLOCKED / N/A.

| Bloque | Suite | Cobertura | Resultado |
|---|---|---|---|
| A | `pruebas_f18_activacion.php` (F18A-00…99) | INC-01 autorización incorporada; INC-03 fallos en 4 puntos y reintento; huérfano inequívoco/ambiguo/en curso/cierre/revocado; marca de cierre fallida; 3 activaciones simultáneas; renovación de ligas (vencida, sustituida, autorización 24 h, respuestas neutras, fallo de envío, hashes); admin sin privilegio; Escenario B | ver `RESULTADOS.md` |
| A | `reproducir_f18_inc03.php` | Reproducción en 1.0.9: usuarios=0, vínculo huérfano=1, activación cerrada | PASS (defecto reproducido) |
| A | `pruebas_f18_activacion_navegador.sh` (F18N) | Sobre el **TAR real** extraído: contador, aviso, vencimiento, «Solicitar nuevo enlace», liga sustituida, alta, login técnico, sin acceso académico, Diagnóstico | ver `RESULTADOS.md` |
| B | `pruebas_f18_reportes.php` (R01…R40) | Menú/acceso, alcance nacional/regional, filtros, paginación, sin duplicados, evaluaciones, XLSX real, contexto, fórmulas, ceros, volumen 20 000 filas, solo lectura | ver `RESULTADOS.md` |
| B | `pruebas_f14_navegador.js` (F18-R01…05) | Pantalla, Buscar/Limpiar, selector, descarga, sin resultados | ver `RESULTADOS.md` |
| C | `pruebas_f18_evidencias.php` (E01…E40) | 12 archivos hostiles, tamaño configurable, sin evidencia→422, token de otro folio/persona, confirmación con evidencia, idempotencia, descarga y alcance, fallos y reconciliación, históricas | ver `RESULTADOS.md` |
| C | `pruebas_f14_navegador.js` (F18-E01…07) | Icono accesible, estados, Guardar inhabilitado, persistencia | ver `RESULTADOS.md` |
| Regresión | `ejecutar_regresion.sh`, `ejecutar_navegadores.sh`, H-20 (`no_regresion_h20.sh f88fa54`) | Solicitantes, coordinación, evaluaciones, dictámenes, autenticación, persistencia, catálogos, modelo | ver `RESULTADOS.md` |
| Plataforma | `composer check-platform-reqs` | PHP 8.3.6 | PASS |
