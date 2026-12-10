# Entrega · TAR integral actualizado 1.0.9 (ajuste complementario final)

| Dato | Valor |
|---|---|
| Archivo | `certificacion_anfeca-1.0.9.tar.gz` (427 archivos; se entrega por el canal de la sesión, no se versiona en Git). **Sustituye** al TAR anterior de la misma versión (SHA-256 `7b6371bd…4dce`, commit `c18b535`) |
| **SHA-256** | `f42692ea39cab32d4819c56c82f216ef741b1ae4bf7746d7742027c4a7dac62c` |
| Commit de origen (código del paquete) | `6f12a35979b3e0dfe33adbf97342c28822ce1d44` · rama `integracion/anfeca-fase17-2-integral` |
| Origen del árbol | `git archive` de ese commit (+ `public/build` compilado con Vite desde sus fuentes, 13 recursos, y fuentes locales) |
| Huella del código | `79a7685ad5527b673f69364b0b13db6dde3f21f9da2fc88cc48aed18c7fc6fd3` (360 archivos; ver `VERSION_CANDIDATO.json`) |
| Referencia SQL | `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql`, SHA-256 `ec95c06f75da53a00b65ccaca65ac59eb17789733db78409c4f3308fe64a1774` (sin cambios; se entrega aparte del TAR) |
| Referencia de catálogos | El TAR incluye la **empaquetada (incompleta)** (`sha256_empaquetada` en el manifiesto). **No debe sustituir la consolidada** de 8097: ver `22_PROCEDIMIENTO_ACTUALIZACION_8097.md` §6 |

Verificado en laboratorio sobre una copia extraída: `anfeca:version` → «identificada» (y «COINCIDE» con el SQL); al reemplazar la referencia de catálogos por otra, el código sigue «identificada» y la referencia se informa aparte.
**No contiene** llaves privadas, contraseñas, credenciales, `.env`, SQL, expedientes, acuses, almacén privado, autorizaciones de 8097, `scripts/`, `docs/` ni pruebas. **Pruebas de laboratorio ≠ pruebas institucionales:** ver `24_EVIDENCIAS_INSTITUCIONALES_8097.md`. Candidato; no liberación definitiva hasta la aceptación institucional (`23_PENDIENTES_INSTITUCIONALES.md`).
