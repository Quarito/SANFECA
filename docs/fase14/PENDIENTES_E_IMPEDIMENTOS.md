# Pendientes e impedimentos (Fase 14)

1. **H-10 modalidades sin puntuación**: sin regla institucional ni documento normativo en el repositorio; no se inventó ninguna. `anfeca_coordinacion.evaluacion.modalidades_sin_puntuacion` queda vacío. Necesario: fuente (reglamento/convocatoria/instrumento, versión, página) para primera vez, refrendo ordinario, art. 13, art. 14 y sus incisos.
2. **Máximo de puntuación**: 5 000 por referencia de la responsable; falta verificarlo contra la convocatoria vigente (`conv_puntuacion_max` en laboratorio vale 100).
3. **Folio de evaluación / dictamen / folio de certificado**: formatos institucionales no disponibles; `eval_folio_evaluacion` queda NULL. `tipo_dictamen` vacío en 8097: no se inserta; los dictámenes **no** están integrados.
4. **Corrección de una evaluación registrada**: sin procedimiento autorizado; el sistema responde 409 y no modifica.
5. **Rol que evalúa**: se reutiliza la autorización de recepción física (coordinación con `consultar_expedientes` y alcance); confirmar si debe restringirse al superusuario.
6. **H-06** encabezados/pies: no abordado.
7. **H-13** el evento CO no se re-evalúa tras correcciones posteriores a la recepción; hoy la evaluación exige documentación electrónica completa en el momento de evaluar. Falta definir el tratamiento administrativo de un expediente Completado que se vuelve inconsistente.
8. **COORD-07**: cierra la sesión de cualquier cuenta que abra Coordinación sin autorización (incluye solicitantes). Revisar con la institución.
9. **Catálogos**: ver `auditoria-catalogos/` (documentos y estados documentales incorporados, roles/privilegios, IDs 1–6 de estados).
10. **Entorno**: sin PHP 8.3.37, PHP 8.5.12, PostgreSQL 18.6 ni PHP-FPM; Node 22 en lugar de 24; sin pruebas contra los casos reales del 8097 (solicitudes 1–4), solo equivalentes de laboratorio.
11. **Tests**: el paquete 8097 no incluye `tests/`; las pruebas de este repositorio son scripts de laboratorio (`scripts/anfeca_verificacion/laboratorio`); no hay suite PHPUnit.
