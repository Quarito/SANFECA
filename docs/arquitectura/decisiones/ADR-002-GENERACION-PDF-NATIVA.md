# ADR-002 — Generación de documentos PDF con PHP nativo (`PdfNativo`)

- **Estado:** aceptada; **regla permanente** para todas las fases.
- **Contexto:** ANFECA genera el acuse de recepción (y sus versiones) con `GeneradorAcuse`/`PublicacionAcuse` sobre `PdfNativo`, sin Dompdf, sin procesos externos y sin Internet. La responsable del desarrollo prepara por separado los seis formatos de dictamen con PHP nativo.
- **Decisión:**
  1. Todo documento PDF **nuevo** se genera con PHP nativo aprovechando `PdfNativo` (`app/Services/Anfeca/PdfNativo.php`).
  2. **No** se incorpora Dompdf, TCPDF, FPDF ni otra dependencia de generación documental; **no** se usan procesos externos (binarios, `exec`, navegadores sin interfaz) ni servicios de Internet.
  3. `GeneradorAcuse.php`, `PublicacionAcuse.php` y `PdfNativo.php` **no se modifican** salvo autorización expresa y pruebas de regresión del acuse (producción).
  4. Las dependencias heredadas de Dompdf **no se retiran todavía** (`composer.json`/`composer.lock` sin cambios; ver H-17); su retiro requiere autorización específica.
- **Consecuencias:** el paquete no necesita fuentes ni binarios adicionales para PDF; cualquier propuesta de librería PDF debe presentarse como excepción (ADR) antes de implementarse.
- **Verificación vigente:** `GeneradorAcuse.php`, `PublicacionAcuse.php`, `PdfNativo.php`, `PdfValido.php` y `VersionesAcuse.php` son **idénticos** (SHA-256) a los del TAR institucional 1.0.7 y no tienen commits en esta rama desde la base (`docs/fase15_1/AUDITORIA_FINAL_CODIGO.md`).
