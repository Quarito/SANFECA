# Resultados OBS-017 a OBS-024 (laboratorio)

Fecha: 2026-11-29. Commit `b792ca5` de la rama `integracion/anfeca-8090-obs-017-023`, con base `397772e` de Work.
Paquete: `ANFECA_8090_parche_OBS-017-024_b792ca54b676.tar`, SHA-256 `770f8e4ff63ecfed07865c0566321c993f9bf455419261b05c45f91026b3cf17`.

Entorno: laboratorio con PostgreSQL 18.6 y PHP 8.5.12. PHP 8.4.27 no estaba disponible: el acceso a php.net está bloqueado. El compilado se generó con Node 22.23.5 y Vite 8.3.5; el servidor no compila. Solo se usaron datos ficticios. La base de prueba se creó nueva con el esquema físico de 37 tablas, SEPOMEX y los catálogos del laboratorio, y quedó alineada con 8090:

- `documento` con las descripciones reales;
- «Entregado» como estado inicial;
- convocatorias 1, 2 y 3 de 2027;
- `hice_tipo` «Certificación»/«Refrendo».

## Batería completa: 230/230

| Grupo | Resultado |
|---|---|
| 0 Esquema | físico código 0; oficial código 2, con las 17 diferencias documentadas de siempre |
| 1 Flujo completo (registro → acuse, refrendo art. 14.1, coordinación) | 34/34 |
| 2 Estudios profesionales | 15/15 |
| 3 Domicilio y código postal (navegador) | 12/12 |
| 4–5 Sesiones (servidor y navegador) | 22/22 · 13/13 |
| 6 Recuperación de contraseña | 10/10 |
| 7 Pantallas en navegador (1366/768/390) | 29/29 |
| 8a `articulo_subindice` (grafías, ambigüedad, sin modificar el catálogo) | 16/16 |
| 8b OBS-017 a OBS-024 por HTTP | 79/79 |

El grupo 8b cubre:

- **Incisos 13.1, 14, 14.1, 14.2 y 14.3**, con estas verificaciones en cada uno:
  - persistencia en `soli_art13`, `soli_art14` y `soli_id_articulo`;
  - Formación sin el mensaje verde de la etapa anterior;
  - documentos del inciso y ausencia de Link;
  - formato Word (incluida su descarga) cuando aplica;
  - sin los documentos del inciso no se guarda nada y la finalización se bloquea;
  - `solicitud_documento` con el catálogo real, estado «Entregado» y `sodo_url` NULL;
  - visor documental y consulta del expediente sin Link;
  - envío y acuse que lista los documentos del inciso, sin Link.
- **Primera vez:** el Link es obligatorio y se guarda en `sodo_url` de la constancia; el envío se completa.
- **Refrendo normal:**
  - histórico con eventos «Certificación»/«Refrendo» reconocido como ANFECA (primera vez 2012, refrendo 1 en 2023, refrendo correspondiente 2);
  - el área viene del histórico, un área manipulada se rechaza y se guarda el id real;
  - sin Link, con `sodo_url` NULL, y con envío y acuse;
  - un refrendo duplicado se rechaza.
- **Validación de identidad:**
  - sin CURP, coincide por nombre completo;
  - «Otras Profesiones» se resuelve al área 5;
  - un nombre o una CURP ajenos se rechazan;
  - un área sin equivalencia muestra un error claro.
- **Dos certificados:** cada folio usa su área. Un certificado vigente no inicia refrendo.
- **Expediente de artículo 14 sin inciso:** vuelve a Datos de refrendo y se retoma con su formación.

## Ensayo del parche en la réplica `/var/www/ANFECA_8090`

La réplica tenía la versión 397772e más la corrección local de `HistoricoCertificados.php`, y una base de laboratorio con el expediente de artículo 14 en el estado reportado (`soli_art14` marcado y `soli_id_articulo` NULL).

1. **Antes del parche:** Documentos probatorios mostraba solo Constancia, Comprobante y Link. El defecto quedó reproducido.
2. **Comando único:** la simulación reconoció la corrección local, y la ejecución respaldó, aplicó y pasó las comprobaciones:
   - `/login` 200 con el botón Registrarse;
   - `/registro/certificacion` 302 y `/.env` 404;
   - esquema físico con código 0;
   - incisos y documentos reconocidos.
3. **El mismo expediente:** al entrar se redirige a Datos de refrendo («Seleccione nuevamente el inciso…»). Con 14.2 muestra Constancia, Comprobante, Carta solicitud y Documento probatorio, sin Link.
4. **Reversión:** se restauró la corrección local y se retiró el archivo nuevo. Al reaplicar, una segunda ejecución responde «El parche ya está aplicado».
5. **Fallo de comprobación (primer ensayo):** un error del propio script de comprobación provocó la reversión automática, que dejó el estado previo exacto. El error se corrigió antes de generar el paquete final.
6. **Conflicto:** con un archivo alterado, el instalador se detiene con «CONFLICTO» y no cambia nada.

## Capturas

Las capturas se generaron en el laboratorio a 1366 y 390 px, con datos ficticios, y no se publican en GitHub:

- login con el botón Registrarse;
- Formación con Institución de procedencia compacta (captura de 180 px) y las dos notas homologadas;
- Documentos del artículo 14 en dos columnas, sin Link.

## Pendiente en 8090

- Ejecutar `diagnostico_articulo_subindice.sql` y confirmar la grafía real de `articulo_subindice`. El parche reconoce grafías distintas. Si un inciso no aparece, la pantalla lo informa y no se guarda el supuesto incompleto.
- Confirmar en la CNCA la asignación documento-inciso descrita en `OBS_017_024_PARCHE_SOLICITANTE.md`.
- Confirmar el funcionamiento con PHP-FPM 8.4.27 en el paso 6 del instalador.

## Entrega final (ANFECA_ENTREGA_FINAL.tar.gz)

Ensayos con el paquete único (laboratorio; las salidas completas están en `docs/resultados/` dentro del TAR):

- **Modalidad 1:** sobre la réplica de 8090 revertida al estado de Work más la corrección local, `01_actualizar_8090.sh --ejecutar` aplicó con respaldo. `04_verificar.sh 8090` dio 0 fallas.
- **Modalidad 2:** en orden, se ejecutaron:
  - `02_exportar_referencia.sh` desde la base 8090 del laboratorio;
  - `00_diagnostico.sh`, con 0 impedimentos;
  - `03_instalar_nuevo.sh --ejecutar`: base, permisos, estructura 37/185/37/37/37/97, 21 catálogos con huellas idénticas, SEPOMEX completo, código del bundle, `.env` y APP_KEY propios;
  - `06_historico.sh` exportar, importar, verificar y repetir la carga sin duplicar; también se comprobó que se detiene si el destino es 8090;
  - `04_verificar.sh`, con 0 fallas;
  - la batería OBS sobre la instalación nueva, 79/79;
  - `05_revertir_instalacion.sh`, que conservó un volcado previo.
- **No ensayado:** PHP-FPM, systemd, Apache y SELinux en un servidor nuevo, porque el laboratorio no los tiene. Tampoco PHP 8.4.27 ni SMTP institucional.
