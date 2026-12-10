# Procedimiento: incorporar la autorización institucional fuera de Git (1.1.0)

Las llaves de producción ya existen: **no se regeneran, la privada no se transfiere y la autorización real no se sube a GitHub.** El TAR 1.1.0 viaja con `config/anfeca_institucional.php` **vacío**. La institución incorpora, en su equipo, la llave **pública** y el documento firmado.

## Datos de la autorización (los emite la institución)
Identidad institucional (correo en KDF), dominio `certificacion.anfeca.unam.mx`, HTTPS, puerto 443, facultades `tecnico` y `usuarios`, ventana ≤ 24 h. Si vence la autorización de 24 h, se emite **otra con identificador nuevo en minúsculas**; no se extiende automáticamente y no permite eludir una activación legítimamente concluida (marca de cierre / cuenta existente).

## Pasos (equipo institucional)
```bash
bash scripts/operacion/paquete/incorporar_en_paquete.sh certificacion_anfeca-1.1.0.tar.gz \
  --llave=/ruta/llave_publica_admin.pem --autorizacion=/ruta/autorizacion.json \
  --salida=certificacion_anfeca-1.1.0-institucional.tar.gz
```
El script verifica la firma RSA-SHA256 con la llave indicada, rechaza llaves privadas y autorizaciones sin las facultades `tecnico`/`usuarios`, reemplaza `config/anfeca_institucional.php`, regenera `VERSION_CANDIDATO.json` declarando el ajuste (`corresponde_exactamente_al_commit = false`) y reempaqueta con los mismos permisos. Imprime únicamente huellas SHA-256. La alternativa equivalente al construir: `ANFECA_LLAVE_PUBLICA=… ANFECA_AUTORIZACION=… construir_paquete_qa.sh`.
