# Entrega · TAR integral candidato a liberación 1.0.9 (Fase 17.2, cierre definitivo)

| Dato | Valor |
|---|---|
| Archivo | `certificacion_anfeca-1.0.9.tar.gz` (425 archivos; se entrega por el canal de la sesión, no se versiona en Git) |
| **SHA-256** | `7b6371bd0b969e96dd016a10738de4afa0e9e276c7d54314231c63ca890c4dce` |
| Commit de origen (código del paquete) | `c18b535d366b7674e6df2c7156edfe43b844e84c` · rama `integracion/anfeca-fase17-2-integral` |
| Origen del árbol | `git archive` de ese commit (+ `public/build` compilado con Vite desde sus fuentes y fuentes locales; 13 recursos referenciados) |
| Huella del código | `52e993bea6df17b90cf530948515a2c2831aefdeb477f66c43b5826e36c78092` (359 archivos; ver `VERSION_CANDIDATO.json`) |
| Referencia SQL esperada | `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` SHA-256 `ec95c06f75da53a00b65ccaca65ac59eb17789733db78409c4f3308fe64a1774` (se entrega aparte; no viaja en el TAR) |

Verificado en laboratorio: extracción íntegra; `anfeca:version` → «identificada» (y «COINCIDE» con el SQL cuando está instalado); una modificación → «modificada» con el archivo; declarada con `--declarar-ajustes` → «identificada_con_ajustes».
**No contiene:** llaves privadas, contraseñas, credenciales, `.env`, SQL, expedientes, acuses, almacén privado, autorizaciones de 8097, `scripts/`, `docs/` ni pruebas (`INVENTARIO_ARCHIVOS.txt`). Contiene `config/institucional/README.md` pero **no** la llave pública (la coloca la institución) ni `autorizacion_admin/autorizacion.json`.
**Estado:** candidato a liberación; **no es liberación definitiva** hasta las pruebas de aceptación institucional (`23_PENDIENTES_INSTITUCIONALES.md`).
