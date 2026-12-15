# Empaquetado institucional (sin firmas por destinatario)

Un solo TAR para todas las altas futuras. El empaquetador solo conserva la **llave pública institucional histórica** (necesaria para que sigan funcionando los vínculos de los planes A, B y C) y designa al/los **emisor(es) inicial(es)**:

```bash
bash scripts/operacion/paquete/incorporar_en_paquete.sh certificacion_anfeca-1.1.1-plan-d-rc2-qa.tar.gz \
  --llave=<llave_publica_raiz.pem> \
  --emisor-inicial=<identificador_de_acceso_del_superusuario> \
  --salida=certificacion_anfeca-1.1.1.tar.gz
```
Verificaciones (probadas en `evidencias/empaquetador.txt`): rechaza llave privada; rechaza un TAR que no contenga el mecanismo de invitaciones (código, rutas, vistas, recursos Vite) o que aún contenga `MandatoAdmin`; en modo producción exige que la llave sea la **raíz original** (huella fijada) para no perder los vínculos históricos; valida el identificador del emisor; declara el ajuste en `VERSION_CANDIDATO.json` (correspondencia exacta con Git = `false`); mantiene permisos 750/640 y UID/GID 0; no admite `.env`, llaves, `.sql`, `.dump`, `.log`, `vendor`, `node_modules`, `.git` ni `storage`. **No** se generan ni incorporan mandatos, firmas por destinatario ni autorizaciones nuevas.
Si el paquete también debe conservar documentos de los planes A/B/C aún vigentes, se siguen incorporando con `--autorizacion`, `--politica` y `--recuperacion` como en 1.1.1-rc1 (opcional).
