# Índice de capturas

Capturas reales del candidato `d45c046` (rama `integracion/anfeca-8090-cierre`) en el **laboratorio**, servido en `APP_ENV=production` y resolución 1366 × 768 (página completa). Todos los datos son **ficticios**. Folio de primera vez: **14** · folio de refrendo (artículo 14): **15**. No corresponden a pruebas en el servidor institucional.

Prefijos: **S** solicitante · **R** refrendo · **N** coordinación nacional · **Z** coordinación regional.

| Archivo | Pantalla o paso | Perfil | Ruta | Nota |
|---|---|---|---|---|
| `S01_login.png` | Inicio de sesión | Público | `/login` |  |
| `S02_login_error.png` | Inicio de sesión · credenciales incorrectas | Público | `/login` |  |
| `S03_registro_vacio.png` | Registro de datos personales | Público | `/registro/datos-personales` |  |
| `S04_sepomex_cp_inexistente.png` | Registro · código postal inexistente | Público | `/registro/datos-personales` | El mensaje aparece al intentar continuar: El código postal no se encuentra en el catálogo nacional de Correos de México. |
| `S05_sepomex_varias_colonias.png` | Registro · código postal con varias colonias | Público | `/registro/datos-personales` | Colonias ofrecidas: Arcos, Arcos Vallarta |
| `S06_sepomex_colonia_seleccionada.png` | Registro · selección de colonia | Público | `/registro/datos-personales` |  |
| `S07_sepomex_cambio_cp.png` | Registro · cambio de código postal (campos dependientes actualizados) | Público | `/registro/datos-personales` |  |
| `S08_registro_validaciones.png` | Registro · validaciones del servidor | Público | `/registro/datos-personales` |  |
| `S10_mis_datos_antes_autorizar.png` | Mis datos · antes de autorizar | Solicitante | `/mis-datos` |  |
| `S11_mis_datos_modificar.png` | Mis datos · modificar (revalidar código postal) | Solicitante | `/mis-datos` |  |
| `S12_mis_datos_guardado.png` | Mis datos · cambios guardados | Solicitante | `/mis-datos` |  |
| `S13_autorizacion_sin_confirmar.png` | Autorización · sin marcar la confirmación | Solicitante | `/mis-datos` |  |
| `S14_autorizacion_confirmada.png` | Autorización de datos personales | Solicitante | `/mis-datos` |  |
| `S15_certificacion.png` | Selección de certificación (primera vez) | Solicitante | `/registro/certificacion` |  |
| `S16_panel.png` | Panel principal | Solicitante | `/panel` |  |
| `S17_mis_datos_autorizados.png` | Mis datos · autorizados (solo consulta) | Solicitante | `/mis-datos` |  |
| `S18_certificacion_primera_vez_llena.png` | Selección de certificación · primera vez | Solicitante | `/registro/certificacion` |  |
| `S19_formacion_vacia.png` | Formación académica | Solicitante | `/registro/formacion-academica` | Folio 14 |
| `S20_formacion_autorizar_incompleta.png` | Formación académica · autorizar sin completar | Solicitante | `/registro/formacion-academica` |  |
| `S21_institucion_procedencia.png` | Formación · institución de procedencia (ficha) | Solicitante | `/registro/formacion-academica` |  |
| `S22_estudios_licenciatura_busqueda.png` | Formación · búsqueda de licenciatura (estudios profesionales) | Solicitante | `/registro/formacion-academica` |  |
| `S23_formacion_guardada.png` | Formación académica · licenciatura y posgrado guardados | Solicitante | `/registro/formacion-academica` |  |
| `S24_documentos_vacio.png` | Documentación probatoria | Solicitante | `/registro/documentos-probatorios` |  |
| `S25_documentos_incompletos.png` | Documentación probatoria · falta el comprobante de pago | Solicitante | `/registro/documentos-probatorios` |  |
| `S26_documentos_pago_registrados.png` | Documentación probatoria y pago registrados | Solicitante | `/registro/documentos-probatorios` |  |
| `S27_compromiso.png` | Aceptación y compromiso | Solicitante | `/registro/compromiso` |  |
| `S28_compromiso_sin_aceptar.png` | Aceptación y compromiso · sin aceptar | Solicitante | `/registro/compromiso` |  |
| `S29_finalizacion_previa.png` | Finalización · revisión antes del envío | Solicitante | `/registro/completado` |  |
| `S30_finalizacion_enviada.png` | Finalización · solicitud enviada (folio) | Solicitante | `/registro/completado` | Folio 14 |
| `S31_acuse.pdf → S31_acuse-1.png` | Acuse de recepción (PDF) | Solicitante | `/registro/acuse/14` |  |
| `S32_formacion_solo_consulta.png` | Formación académica · solicitud enviada (solo consulta) | Solicitante | `/registro/certificacion` |  |
| `S33_recuperar.png` | Recuperación de contraseña | Público | `/recuperar` |  |
| `S34_recuperar_curp_invalida.png` | Recuperación · CURP inválida | Público | `/recuperar` |  |
| `S35_recuperacion_enviada.png` | Recuperación · solicitud enviada | Público | `/recuperacion-enviada` |  |
| `S36_nueva_contrasena.png` | Recuperación · nueva contraseña (enlace válido) | Público | `/restablecer` |  |
| `S37_enlace_invalido.png` | Recuperación · enlace inválido o vencido | Público | `/restablecer` |  |
| `S38_sesion_aviso_inactividad.png` | Sesión por inactividad · aviso previo al cierre | Solicitante | `/panel` | Captura con la sesión del laboratorio reducida a 1 minuto solo para mostrar el aviso; en el candidato la sesión es de 120 minutos |
| `S39_sesion_finalizada.png` | Sesión finalizada por inactividad | Solicitante | `/sesion-finalizada` |  |
| `R01_certificado_ajeno.png` | Certificación · certificado histórico de otra persona | Solicitante (refrendo) | `/registro/certificacion` |  |
| `R02_certificados_historicos.png` | Certificación · certificado histórico encontrado (refrendo) | Solicitante (refrendo) | `/registro/certificacion` |  |
| `R03_refrendo_articulos.png` | Datos de refrendo · artículos 13 y 14 | Solicitante (refrendo) | `/registro/refrendo` |  |
| `R04_refrendo_articulo14.png` | Datos de refrendo · artículo 14, inciso 14.1 | Solicitante (refrendo) | `/registro/refrendo` |  |
| `R05_documentos_articulo14.png` | Documentación probatoria · documentos del artículo 14 | Solicitante (refrendo) | `/registro/documentos-probatorios` |  |
| `R06_refrendo_enviado.png` | Finalización · refrendo enviado | Solicitante (refrendo) | `/registro/completado` | Folio 15 |
| `R07_acuse_refrendo.pdf → R07_acuse_refrendo-1.png` | Acuse de recepción · refrendo artículo 14 | Solicitante (refrendo) | `/registro/acuse/15` |  |
| `R08_segundo_certificado_caceca.png` | Certificación · segundo certificado histórico (CACECA) | Solicitante (refrendo) | `/registro/certificacion` |  |
| `N01_dashboard.png` | Coordinación · inicio (tarjetas y distribuciones) | Coordinación nacional | `/coordinacion` |  |
| `N02_bandeja.png` | Coordinación · bandeja de solicitudes | Coordinación nacional | `/coordinacion/solicitudes` |  |
| `N03_bandeja_filtro_refrendo.png` | Coordinación · bandeja filtrada (refrendo) | Coordinación nacional | `/coordinacion/solicitudes` |  |
| `N04_expediente.png` | Coordinación · detalle del expediente | Coordinación nacional | `/coordinacion/solicitudes/14` | Folio 14 |
| `N05_visor_documental.png` | Coordinación · visor documental (comprobante de pago) | Coordinación nacional | `/coordinacion/solicitudes/14` |  |
| `N06_seguimiento.png` | Coordinación · seguimiento de registros | Coordinación nacional | `/coordinacion/seguimiento` |  |
| `N07_seguimiento_detalle.png` | Coordinación · seguimiento: etapas y avance de una persona | Coordinación nacional | `/coordinacion/seguimiento/24` |  |
| `N08_seguimiento_borradores.png` | Coordinación · seguimiento: solicitudes en borrador | Coordinación nacional | `/coordinacion/seguimiento` |  |
| `Z01_dashboard_zona7.png` | Coordinación regional · inicio (zona 7) | Coordinación regional | `/coordinacion` |  |
| `Z02_bandeja_zona7.png` | Coordinación regional · bandeja (solo su zona) | Coordinación regional | `/coordinacion/solicitudes` |  |
| `Z03_expediente_zona7.png` | Coordinación regional · expediente de su zona | Coordinación regional | `/coordinacion/solicitudes/14` |  |
| `Z04_fuera_de_zona.png` | Coordinación regional · expediente de otra zona (no disponible) | Coordinación regional | `/coordinacion/solicitudes/15` | Respuesta 404 |
| `Z05_seguimiento_zona7.png` | Coordinación regional · seguimiento de su zona | Coordinación regional | `/coordinacion/seguimiento` |  |
