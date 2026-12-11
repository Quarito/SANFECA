# Procedimiento de empaquetado definitivo (TAR 1.1.1 con autorizaciones auténticas)

Separación de materiales: **candidato de desarrollo** (`certificacion_anfeca-1.1.1-rc1-qa.tar.gz`, sin autorizaciones) · **herramientas institucionales** (`scripts/operacion/…`) · **material criptográfico privado** (solo en la institución) · **autorizaciones firmadas** (JSON) · **paquete final**.

```bash
bash scripts/operacion/paquete/incorporar_en_paquete.sh certificacion_anfeca-1.1.1-rc1-qa.tar.gz \
  --llave=raiz_publica.pem \
  --recuperacion=recuperacion_<usuario>.json   `# repetible` \
  --requiere-recuperacion \
  --salida=certificacion_anfeca-1.1.1.tar.gz
```
Verifica ANTES de escribir: rechaza llaves privadas; firma válida con la llave pública indicada; en producción, huella DER = raíz original; estructura y finalidad exclusiva; vigencia; origen `certificacion.anfeca.unam.mx:443` y ambiente `produccion`; sin ids duplicados ni material de laboratorio; el TAR de origen contiene el código de recuperación, la ruta, la vista y los recursos Vite; no contiene `.env`, llaves, `.sql/.dump/.log`, `vendor`, `node_modules`, `.git`, `storage`. Regenera `VERSION_CANDIDATO.json` declarando los ajustes (correspondencia exacta con el commit = `false`) y reempaqueta con permisos 750/640 (public 755/644) y UID/GID 0. Imprime solo ids y SHA-256.

**Rechazo:** con `--requiere-recuperacion` y sin `--recuperacion`, termina con código 4 y no genera TAR (probado). Con la llave privada, termina con error (probado).

Tras generar: calcular SHA-256, verificar con `verificar_instalacion.sh`, y entregar el TAR para `despliega-app`. El responsable de producción **solo instala el TAR**.
