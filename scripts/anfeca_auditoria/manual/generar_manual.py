#!/usr/bin/env python3
"""ANFECA · Manual de Usuario del solicitante (DOCX, PDF, MD, capturas y matriz pantalla–captura–sección).
Uso: python3 generar_manual.py <dir_capturas_manual> <dir_capturas_pantallas_1366> <dir_evidencias_obs> <capturas_sesion> <salida> <commit>
Las capturas provienen del laboratorio con datos ficticios. Contactos y liga oficial: marcadores editables."""
import json, os, shutil, subprocess, sys
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'documentos'))
import docgen as g
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment

CM, CP, EV, SES, SAL, COMMIT = sys.argv[1:7]
FECHA = '29/11/2026'
VERSION = '3.0 (versión definitiva)'
CAP = os.path.join(SAL, 'capturas'); os.makedirs(CAP, exist_ok=True)
ind = json.load(open(os.path.join(CM, 'indice.json')))

# Acuse: primera página a PNG
for pdf in ('A08_acuse.pdf', 'C08_acuse.pdf'):
    if os.path.exists(os.path.join(CM, pdf)):
        subprocess.run(['pdftoppm', '-r', '80', '-png', '-f', '1', '-l', '1', os.path.join(CM, pdf), os.path.join(CM, pdf[:-4])], check=True)

FUENTES = {'': CM, 'P:': CP, 'E:': EV, 'S:': SES}
figuras = []        # (número, archivo destino, pie, capítulo)


def origen(ref):
    for pre, d in sorted(FUENTES.items(), key=lambda x: -len(x[0])):
        if pre and ref.startswith(pre):
            return os.path.join(d, ref[len(pre):])
    return os.path.join(CM, ref)


# ----------------------------------------------------------------------------------------------- contenido
# Cada capítulo: (título, [bloques]); bloque = ('p', texto) | ('l', [..]) | ('n', [..]) numerada | ('f', ref, pie) | ('t', enc, filas) | ('a', aviso)
LIT_COMPROMISO = 'Para completar su solicitud, deberá entregar las fotografías y el comprobante de pago conforme a lo estipulado en la convocatoria.'
LIT_FECHA = 'La fecha límite de entrega de esta documentación será el 26/02/2027.'
LIT_FIN = 'Su solicitud fue registrada correctamente.'
CAPS = [
    ('Introducción', [
        ('p', 'El Sistema de Certificación ANFECA permite a las personas académicas registrar en línea su solicitud de certificación por primera vez o '
              'de refrendo, adjuntar su documentación y obtener un acuse de recepción con folio.'),
        ('p', 'Este manual describe, pantalla por pantalla, cómo completar el trámite desde la creación de la cuenta hasta la descarga del acuse. '
              'Las imágenes provienen de un ambiente de laboratorio con datos ficticios; los nombres, CURP, folios y documentos que aparecen no '
              'corresponden a personas reales.'),
        ('a', 'Versión definitiva del módulo solicitante: incluye OBS-001 a OBS-040 y H-001 a H-027 (organismo, tipo de personal académico, '
              'áreas institucionales, nuevo compromiso y documentos exclusivamente en PDF).')]),
    ('Objetivo y alcance', [
        ('p', 'Objetivo: orientar a la persona solicitante para registrar y enviar correctamente su solicitud.'),
        ('l', ['Incluye: cuenta, recuperación de contraseña, datos personales, convocatorias, certificación por primera vez, refrendo ordinario, '
               'refrendo por artículos 13 y 14, formación académica, documentos, compromiso, envío, acuse y consulta posterior.',
               'No incluye: revisión documental, evaluación, dictamen, emisión de certificados ni funciones de Coordinación.',
               'Registrar una solicitud no equivale a obtener la certificación: la solicitud se revisará conforme a la convocatoria.'])]),
    ('Requisitos previos', [
        ('l', ['Equipo con conexión a internet y un navegador actualizado (Chrome, Edge o Firefox) con zoom al 100 %.',
               'CURP y RFC con homoclave; correo electrónico personal vigente y al menos un teléfono de 10 dígitos.',
               'Código postal del domicilio (5 dígitos, incluidos los ceros iniciales).',
               'Número de afiliación de su institución de procedencia.',
               'Títulos, cédulas, constancia de antigüedad, comprobante de pago y demás documentos exclusivamente en PDF, de hasta 5 MB cada uno.',
               'Para refrendo: número de su certificado anterior.',
               'Que exista una convocatoria con periodo de registro vigente (capítulo 10).'])]),
    ('Acceso al sistema', [
        ('p', 'Ingrese a la liga oficial del sistema: [LIGA OFICIAL DE PRODUCCIÓN — pendiente de confirmación institucional].'),
        ('n', ['Escriba su correo electrónico.', 'Escriba su contraseña.', 'Seleccione «Iniciar sesión».']),
        ('p', 'Si los datos no coinciden aparece «Usuario o contraseña incorrectos.». Tras varios intentos fallidos el sistema pide esperar unos minutos.'),
        ('f', 'G01_login.png', 'Pantalla de inicio de sesión'),
        ('f', 'G02_login_error.png', 'Mensaje de credenciales incorrectas')]),
    ('Registro de usuario', [
        ('p', 'Seleccione «Registrarse» en la pantalla de inicio. Crear una cuenta no inicia una solicitud: la solicitud se inicia después, en la etapa '
              'de certificación, y solo si existe una convocatoria vigente.'),
        ('n', ['Capture CURP, RFC, género, nombre(s) y apellidos.',
               'Escriba el código postal: el sistema consulta el catálogo de Correos de México (SEPOMEX) y llena entidad federativa y municipio o alcaldía.',
               'Elija la colonia de la lista correspondiente a ese código.',
               'Capture calle y números, correo electrónico y al menos un teléfono (particular o celular).',
               'Defina su contraseña (mínimo 12 caracteres) y confírmela.', 'Seleccione «Guardar y continuar».']),
        ('t', ['Campo', 'Regla'], [
            ['Nombre(s) y apellidos', 'Solo letras (con acentos y Ñ), espacios, guion y apóstrofo. Al salir del campo se ajustan a formato de nombre propio '
                                      '(p. ej., «maría fernanda» → «María Fernanda»; «DE LA GARZA» → «De la Garza»). Cada dato permanece en su campo.'],
            ['CURP', '18 caracteres con formato oficial; no debe estar registrada.'],
            ['RFC', '12 o 13 caracteres; no debe estar registrado.'],
            ['Correo electrónico', 'Formato válido; no debe estar registrado.'],
            ['Teléfonos', '10 dígitos; al menos uno es obligatorio.'],
            ['Código postal, colonia, municipio, entidad', 'Deben existir y corresponder entre sí en el catálogo SEPOMEX.'],
            ['Contraseña', 'Mínimo 12 caracteres; la confirmación debe coincidir.']]),
        ('f', 'A01_registro_vacio.png', 'Formulario de registro'),
        ('f', 'G03_sepomex_colonias.png', 'Código postal con varias colonias'),
        ('f', 'A01_registro_lleno.png', 'Registro capturado; nombres normalizados al salir de cada campo'),
        ('f', 'G04_registro_validaciones.png', 'Validaciones al guardar')]),
    ('Recuperación de contraseña', [
        ('n', ['En el inicio de sesión seleccione «Recuperar contraseña».', 'Escriba su CURP y su correo y seleccione «Siguiente».',
               'Abra el enlace que recibirá por correo. Es válido durante 60 minutos y solo puede usarse una vez.',
               'Escriba y confirme la nueva contraseña y seleccione «Guardar Contraseña».', 'Inicie sesión con la nueva contraseña.']),
        ('p', 'Por seguridad, la respuesta es la misma exista o no una cuenta con esos datos, y hay un límite de solicitudes. Si el enlace venció o ya se '
              'usó, solicite uno nuevo.'),
        ('a', 'Las capturas provienen del laboratorio, donde el correo se registra en un archivo. El remitente y el envío institucional se '
              'configuran en el servidor de producción.'),
        ('f', 'G05_recuperar.png', 'Solicitud de recuperación'),
        ('f', 'G06_recuperacion_enviada.png', 'Respuesta genérica'),
        ('f', 'G07_nueva_contrasena.png', 'Captura de la nueva contraseña (enlace válido)'),
        ('f', 'G08_enlace_invalido.png', 'Enlace inválido, usado o vencido')]),
    ('Panel principal', [
        ('p', 'El panel muestra el avance de su registro y las tarjetas de cada etapa con su estado. Use «Continuar» en la etapa pendiente o «Consultar» '
              'para revisar lo registrado. El menú lateral «Proceso de certificación» marca en verde las etapas concluidas; una etapa no se habilita '
              'mientras la anterior esté pendiente.'),
        ('f', 'A04_panel.png', 'Panel principal con etapas pendientes'),
        ('f', 'A09_panel_enviada.png', 'Panel con la solicitud enviada')]),
    ('Datos personales', [
        ('p', 'Después del registro, «Mis datos» muestra la información capturada. Antes de autorizar, únicamente puede modificar el domicilio y los '
              'teléfonos con «Modificar datos»; al cambiar el domicilio debe capturar de nuevo el código postal y la colonia. Al menos un teléfono es '
              'obligatorio.'),
        ('f', 'A02_mis_datos_antes.png', 'Mis datos antes de autorizar'),
        ('f', 'A02_mis_datos_modificar.png', 'Modificación de domicilio y teléfonos')]),
    ('Autorización de datos personales', [
        ('n', ['Revise cuidadosamente sus datos.', 'Marque «Confirmo que he revisado mis datos personales y que la información proporcionada es correcta.».',
               'Seleccione «Autorizar y continuar».']),
        ('p', 'Una vez autorizados, los datos quedan bloqueados y solo pueden consultarse. Si detecta un error posterior, comuníquese con soporte.'),
        ('f', 'A02_autorizacion.png', 'Confirmación y autorización'),
        ('f', 'A05_mis_datos_autorizados.png', 'Datos autorizados en modo consulta')]),
    ('Consulta de convocatorias disponibles', [
        ('p', 'Las opciones de certificación disponibles dependen de las convocatorias registradas por la ANFECA. El sistema compara la fecha oficial del '
              'servidor (hora del centro de México) con el periodo de registro de cada convocatoria, incluidos el primer y el último día.'),
        ('t', ['Situación', 'Qué verá', 'Qué puede hacer'], [
            ['Convocatoria vigente', 'Las certificaciones, el tipo de personal académico y las modalidades habilitadas por la convocatoria.', 'Iniciar su solicitud.'],
            ['Sin convocatoria', '«Actualmente no existe una convocatoria vigente para iniciar su solicitud de certificación. Consulte los periodos de '
                                 'registro establecidos por la ANFECA.»', 'Conservar su cuenta y regresar cuando se publique la convocatoria.'],
            ['Antes del periodo', '«El periodo de registro de esta convocatoria aún no ha iniciado. Consulte las fechas establecidas para realizar su '
                                  'solicitud.»', 'Esperar la fecha de inicio.'],
            ['Después del cierre', '«El periodo de registro de esta convocatoria ha concluido. Por el momento no es posible iniciar una nueva solicitud.»',
             'No es posible iniciar. Las solicitudes ya enviadas y sus acuses se conservan.'],
            ['Borrador iniciado y periodo cerrado', 'Su información se conserva, pero el envío queda bloqueado fuera del plazo.',
             'Consultar su borrador; atender las indicaciones de la ANFECA.']]),
        ('p', 'Crear una cuenta es independiente de la convocatoria; iniciar una solicitud sí la requiere. Cuando la convocatoria se limita a una '
              'modalidad (primera vez o refrendo) o a ciertos tipos de personal académico, solo se ofrecen esas opciones.'),
        ('f', 'A03_certificacion.png', 'Pantalla Certificación con convocatoria vigente'),
        ('a', 'El catálogo de Organismo (ANFECA, CACECA, CACSLA) no depende de la convocatoria: siempre se muestra con los organismos habilitados.')]),
    ('Certificación por primera vez', [
        ('n', ['En «Certificación», sección «Organismo», seleccione el organismo al que pertenece: ANFECA, CACECA o CACSLA (solo uno).',
               'En «Personal Académico», elija el tipo de personal académico. Las opciones que no correspondan a la convocatoria vigente aparecen '
               'inhabilitadas (en gris) y no pueden elegirse.',
               'Elija el área de certificación personal.', 'Deje vacío el número de certificado anterior.', 'Seleccione «Siguiente».']),
        ('t', ['Tipo de personal académico (catálogo institucional)'], [['Profesoras y profesores de Tiempo Completo (40 horas)'],
            ['Profesoras y profesores de Medio Tiempo (20 horas)'], ['Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas']]),
        ('p', 'El organismo seleccionado se guarda en su expediente y se recupera al volver a iniciar sesión. Para usuarios nuevos no hay un organismo preseleccionado.'),
        ('p', 'El sistema crea la solicitud en borrador con su folio e identifica el trámite como primera vez. Solo puede tener una solicitud en proceso; '
              'si existe otra, deberá continuarla.'),
        ('f', 'A06_certificacion_llena.png', 'Organismo, tipo de personal académico y área (primera vez, recorrido A)')]),
    ('Refrendo ordinario', [
        ('n', ['Escriba el número de su certificado anterior y seleccione «Consultar».',
               'Verifique los antecedentes: certificación, área, primera certificación y refrendos con sus años.',
               'Seleccione su organismo y el tipo de personal académico (las opciones sin convocatoria de refrendo aparecen inhabilitadas); '
               'el área se recupera del certificado.', 'Seleccione «Siguiente».',
               'En «Datos de refrendo», responda «No» a la pregunta del artículo 13 o 14 y seleccione «Siguiente».']),
        ('l', ['El certificado debe corresponder a su CURP y su nombre (sin distinguir mayúsculas).',
               'El refrendo procede cuando se cumplió la vigencia del último periodo; si el certificado sigue vigente, el sistema lo indica.',
               'Debe existir una convocatoria vigente que admita refrendo.',
               'No se permite otro refrendo del mismo certificado en el periodo vigente.',
               'El sistema nunca inicia un refrendo automáticamente: usted decide consultar y continuar.',
               'Una persona puede tener certificados distintos; cada refrendo se tramita por separado.']),
        ('f', 'B03_certificado_encontrado.png', 'Consulta del certificado histórico (recorrido B)'),
        ('f', 'B04_certificacion_refrendo.png', 'Selección de certificación para refrendo'),
        ('f', 'B06_datos_refrendo_llenos.png', 'Datos de refrendo: refrendo ordinario')]),
    ('Refrendo por artículo 13', [
        ('p', 'Si su caso corresponde al artículo 13, responda «Sí» en «Datos de refrendo» y elija el inciso 13.1. La etapa de documentos agregará la '
              'carta solicitud y la constancia correspondientes. La procedencia del inciso la determina la ANFECA conforme a su normativa.'),
        ('p', 'Los documentos adicionales del inciso se muestran en la tabla del capítulo siguiente.')]),
    ('Refrendo por artículo 14 y sus incisos', [
        ('n', ['Consulte su certificado como en el refrendo ordinario.', 'En «Datos de refrendo», responda «Sí».', 'Elija el inciso (14.1, 14.2 o 14.3).',
               'Seleccione «Siguiente» y complete la formación académica, que es obligatoria para todos los solicitantes.']),
        ('t', ['Inciso', 'Documentos adicionales'], [
            ['13.1', 'Carta solicitud de refrendo por artículo; constancia de refrendo por artículo'],
            ['14.1', 'Carta solicitud de refrendo por Art. 14; constancia de refrendo por Art. 14'],
            ['14.2 y 14.3', 'Carta solicitud de refrendo por Art. 14; documento probatorio del inciso']]),
        ('p', 'Cuando aplica, la etapa de documentos ofrece el formato oficial de la carta solicitud (Word) para descargarlo y llenarlo.'),
        ('f', 'C03_certificado_encontrado.png', 'Consulta del certificado (recorrido C)'),
        ('f', 'C06_datos_refrendo_llenos.png', 'Artículo 14, inciso 14.1'),
        ('f', 'C08_documentos.png', 'Documentos del inciso 14.1'),
        ('f', 'C08_documentos_cargados.png', 'Documentos del inciso 14.1 registrados')]),
    ('Formación académica', [
        ('n', ['Formación de origen: elija el área (las mismas descripciones institucionales del catálogo de Área de Certificación Personal) y busque '
               'su licenciatura escribiendo al menos 3 letras; seleccione el título del catálogo de estudios profesionales.',
               'Si su título no aparece, elija «No encuentro mi título» y escríbalo completo; con «Volver al catálogo» regresa al buscador sin perder el '
               'área ni los documentos.', 'Adjunte título y cédula de licenciatura en PDF (máximo 5 MB cada uno).',
               'Si tiene posgrado concluido, marque la casilla, elija el nivel (Especialidad, Maestría o Doctorado), el título y adjunte sus documentos. '
               'El último grado no puede ser licenciatura.',
               'Escriba el número de afiliación de su institución. Escríbalo tal como aparece, incluidos los ceros iniciales; '
               'el sistema muestra la ficha de la institución.',
               'Seleccione «Guardar y autorizar»; revise, confirme y seleccione «Autorizar y continuar».']),
        ('p', 'La ficha de la institución muestra en una fila el número de afiliación con el indicador de institución encontrada, el nombre de la '
              'institución y la zona ANFECA resaltada; en la segunda fila, la escuela o facultad, el campus y la sede, solo cuando existen. Si el número '
              'no existe, el sistema lo indica.'),
        ('p', 'Los títulos capturados manualmente se ajustan a formato de título («MAESTRÍA EN ADMINISTRACIÓN» → «Maestría en Administración»). '
              'Solo se aceptan archivos PDF de hasta 5 MB; una imagen u otro formato se rechaza con un aviso y el documento guardado se conserva. '
              'Los documentos se pueden consultar y sustituir antes de autorizar; '
              'después quedan en solo consulta. Todos los solicitantes cumplen esta etapa, incluidos los refrendos por artículo 14.'),
        ('f', 'A07_formacion_vacia.png', 'Formación académica'),
        ('f', 'A07_formacion_solo_pdf.png', 'Aviso: solo se admiten archivos PDF de máximo 5 MB'),
        ('f', 'A07_formacion_institucion.png', 'Institución de procedencia (afiliación encontrada)'),
        ('f', 'A07_formacion_busqueda.png', 'Búsqueda de estudios profesionales'),
        ('f', 'A07_formacion_guardada.png', 'Formación guardada antes de autorizar')]),
    ('Documentos probatorios', [
        ('t', ['Modalidad', 'Documentos'], [
            ['Primera vez', 'Constancia de antigüedad, comprobante de pago y link (exclusivo de primera vez)'],
            ['Refrendo ordinario', 'Constancia de antigüedad y comprobante de pago'],
            ['Refrendo por artículo 13 o 14', 'Constancia de antigüedad, comprobante de pago y los documentos del inciso (capítulo 14)']]),
        ('n', ['Seleccione «Añadir» en cada documento y elija el archivo PDF (máximo 5 MB). Bajo cada documento se indica «PDF. Máximo 5 MB.».',
               'En primera vez, escriba el link solicitado (dirección web de hasta 300 caracteres).', 'Seleccione «Guardar».',
               'Revise los documentos con el visor y seleccione «Siguiente».']),
        ('p', 'La tabla anterior describe el comportamiento actual del sistema; la normativa aplicable es la que publique la ANFECA en cada convocatoria.'),
        ('f', 'A08_documentos.png', 'Documentos de primera vez'),
        ('f', 'A08_documentos_validacion.png', 'Validación de documentos obligatorios'),
        ('f', 'A08_documentos_cargados.png', 'Documentos registrados'),
        ('f', 'B08_documentos.png', 'Documentos de refrendo ordinario (sin link)')]),
    ('Aceptación y compromiso', [
        ('p', 'Lea el «Compromiso de entrega de documentación», marque la casilla de aceptación y seleccione «Aceptar y continuar». La aceptación es '
              'obligatoria y se registra una sola vez; después puede consultarse.'),
        ('a', LIT_COMPROMISO), ('a', LIT_FECHA),
        ('f', 'A14_compromiso_consulta.png', 'Compromiso aceptado en modo consulta'),
        ('f', 'A08_compromiso.png', 'Aceptación y compromiso')]),
    ('Finalización', [
        ('n', ['Revise el resumen; puede seleccionar «Revisar mi registro».', 'Seleccione «Confirmar envío de solicitud».']),
        ('a', LIT_FIN),
        ('l', ['El sistema muestra el folio, la certificación, el tipo de trámite y la fecha de registro.',
               'A partir del envío la solicitud queda bloqueada: solo puede consultarse.',
               'El envío solo procede dentro del periodo de registro de la convocatoria.',
               'Registrar una solicitud no equivale a obtener la certificación.']),
        ('f', 'A08_finalizacion_previa.png', 'Revisión previa al envío'),
        ('f', 'A08_finalizacion_enviada.png', 'Solicitud enviada con folio; al descargar el acuse aparece el aviso de cierre de sesión')]),
    ('Descarga de acuse', [
        ('p', 'Seleccione «Descargar acuse de recepción (PDF)» y guarde el archivo. El acuse contiene el folio, la fecha y hora de recepción y el resumen '
              'de su solicitud. Solo la persona titular puede descargarlo. Por seguridad, después de la descarga la sesión se cierra a los pocos segundos.'),
        ('f', 'A08_acuse-1.png', 'Primera página del acuse (datos ficticios)', 11)]),
    ('Consulta posterior al envío', [
        ('p', 'Después del envío puede iniciar sesión para consultar sus datos, su formación y sus documentos en modo de solo lectura, y volver a '
              'descargar el acuse. No es posible modificar ni sustituir información.'),
        ('f', 'A10_consulta_posterior.png', 'Documentos en modo consulta'),
        ('f', 'A11_visor.png', 'Visor de documentos'),
        ('p', 'Todas las etapas conservan su diseño: los controles muestran la información registrada y quedan bloqueados.'),
        ('f', 'A12_certificacion_consulta.png', 'Certificación de un expediente enviado (organismo, personal y área bloqueados)'),
        ('f', 'A13_formacion_consulta.png', 'Formación académica de un expediente enviado')]),
    ('Inactividad y cierre de sesión', [
        ('p', 'La sesión se cierra tras 120 minutos sin actividad. Antes aparece un aviso con cuenta regresiva y la opción «Continuar sesión». La '
              'información guardada se conserva; la no guardada se pierde. Use «Cerrar sesión» al terminar, sobre todo en equipos compartidos.'),
        ]),
    ('Preguntas frecuentes', [
        ('t', ['Pregunta', 'Respuesta'], [
            ['¿Crear la cuenta inicia mi solicitud?', 'No. La solicitud se inicia en «Certificación» y requiere una convocatoria vigente.'],
            ['No aparece ninguna certificación.', 'No hay convocatoria vigente para su caso. Consulte los periodos de registro de la ANFECA.'],
            ['Mi nombre cambió de mayúsculas.', 'El sistema aplica formato de nombre propio; no cambia el contenido ni lo mueve de campo.'],
            ['Me equivoqué en un dato ya autorizado.', 'Los datos autorizados no se modifican en línea; contacte a soporte.'],
            ['Mi número de afiliación tiene ceros al inicio.', 'Escríbalo completo, con los ceros iniciales.'],
            ['No encuentro mi título.', 'Elija «No encuentro mi título» y escríbalo completo, como aparece en su documento.'],
            ['El sistema rechaza mi archivo.', 'Solo se aceptan archivos PDF válidos de hasta 5 MB.'],
            ['¿Qué organismo debo elegir?', 'El organismo al que pertenece: ANFECA, CACECA o CACSLA.'],
            ['¿Por qué una opción de personal aparece en gris?', 'No corresponde a la convocatoria vigente para su trámite.'],
            ['¿Puedo cambiar algo después de enviar?', 'No. La solicitud enviada queda en solo consulta.'],
            ['¿El acuse significa que fui certificado?', 'No. Solo confirma la recepción de la solicitud.'],
            ['No recibí el correo de recuperación.', 'Revise la carpeta de correo no deseado y espere unos minutos antes de solicitar otro enlace.']])]),
    ('Atención y soporte', [
        ('t', ['Medio', 'Dato'], [
            ['Correo de soporte', '[CORREO DE SOPORTE — por confirmar]'], ['Teléfono', '[TELÉFONO DE SOPORTE — por confirmar]'],
            ['Horario de atención', '[HORARIO — por confirmar]'], ['Liga oficial del sistema', '[LIGA OFICIAL DE PRODUCCIÓN — por confirmar]'],
            ['Convocatorias', '[SITIO DE CONVOCATORIAS ANFECA — por confirmar]']]),
        ('p', 'Al solicitar apoyo indique su folio (si ya lo tiene) y describa el paso donde ocurrió la situación. Nunca comparta su contraseña.')]),
]

# ----------------------------------------------------------------------------------------------- DOCX + MD
d = g.Documento('Manual de Usuario', 'Módulo Solicitante', VERSION, FECHA, COMMIT[:12], 'Versión definitiva · uso institucional')
d.control([['1.0', '28/11/2026', 'Manual preliminar del candidato d45c046 (capturas de laboratorio).', 'd45c046'],
           ['2.0', FECHA, 'Actualización a OBS-025 (institución en tres columnas), OBS-026 (pantallas compactas), OBS-027 (convocatorias) y OBS-028 '
                          '(nombres propios); recorridos A, B, C y D.', 'c64cb0b'],
           ['3.0', FECHA, 'Versión definitiva: H-013 a H-027 (organismo, personal académico, áreas institucionales, compromiso con fecha límite, '
                          'documentos exclusivamente PDF, consulta de expedientes enviados). Capturas nuevas de la versión definitiva.', COMMIT[:12]]])
d.indice()
md = [f'# Sistema de Certificación ANFECA · Manual de Usuario · Módulo Solicitante', '',
      f'**Versión:** {VERSION} · **Fecha:** {FECHA} · **Commit documentado:** `{COMMIT[:12]}`', '',
      '> **Versión definitiva.** Capturas de la versión definitiva en laboratorio, con datos ficticios. Contactos y liga oficial: marcadores editables.', '',
      '| Versión | Fecha | Descripción | Commit |', '|---|---|---|---|',
      '| 1.0 | 28/11/2026 | Manual preliminar del candidato d45c046 | d45c046 |',
      f'| 2.0 | {FECHA} | OBS-025 a OBS-028; recorridos A, B, C y D | {COMMIT[:12]} |', '']
nfig = 0; faltantes = []
for num, (titulo, bloques) in enumerate(CAPS, 1):
    d.h1(f'{num}. {titulo}'); md += [f'## {num}. {titulo}', '']
    for b in bloques:
        k = b[0]
        if k == 'p':
            d.p(b[1]); md += [b[1], '']
        elif k in ('l', 'n'):
            d.lista(b[1], numerada=(k == 'n')); md += [(f'{i}. ' if k == 'n' else '- ') + x for i, x in enumerate(b[1], 1)] + ['']
        elif k == 'a':
            d.nota(b[1], 'FCE8B2' if b[1] in (LIT_COMPROMISO, LIT_FECHA, LIT_FIN) else 'EDF4FB'); md += [f'> {b[1]}', '']
        elif k == 't':
            d.tabla(b[1], b[2], None, 9)
            md += ['| ' + ' | '.join(b[1]) + ' |', '|' + '---|' * len(b[1])] + ['| ' + ' | '.join(f) + ' |' for f in b[2]] + ['']
        elif k == 'f':
            src = origen(b[1]); nfig += 1
            nombre = f'F{nfig:02d}_' + os.path.basename(b[1]).replace('_1366x768', '')
            pie = f'Figura {nfig}. {b[2]}'
            if os.path.exists(src):
                shutil.copy(src, os.path.join(CAP, nombre))
                d.figura(os.path.join(CAP, nombre), pie, b[3] if len(b) > 3 else 15.5)
                md += [f'![{pie}](capturas/{nombre})', f'*{pie}*', '']
            else:
                faltantes.append(b[1]); d.p(f'[{pie}: captura pendiente]', cursiva=True); md += [f'*{pie}: captura pendiente*', '']
            figuras.append((nfig, nombre if os.path.exists(src) else '(pendiente)', b[2], f'{num}. {titulo}', b[1]))
d.guardar(os.path.join(SAL, 'MANUAL_USUARIO_ANFECA_FINAL.docx'))
open(os.path.join(SAL, 'MANUAL_USUARIO_ANFECA_FINAL.md'), 'w').write('\n'.join(md))
g.actualizar_y_exportar(os.path.join(SAL, 'MANUAL_USUARIO_ANFECA_FINAL.docx'), os.path.join(SAL, 'MANUAL_USUARIO_ANFECA_FINAL.pdf'))

# ----------------------------------------------------------------------------------------------- Matriz y control
rutas = {i['archivo']: (i['ruta'], i['recorrido']) for i in ind['indice']}
wb = Workbook(); ws = wb.active; ws.title = 'Pantalla_captura_seccion'
ws.append(['Figura', 'Archivo en capturas/', 'Pantalla / descripción', 'Sección del manual', 'Ruta', 'Recorrido', 'Origen'])
for n, nombre, pie, sec, ref in figuras:
    r = rutas.get(os.path.basename(ref), ('', ''))
    ws.append([n, nombre, pie, sec, r[0], r[1], 'Recorrido del manual' if ':' not in ref else {'P': 'Medición OBS-026', 'E': 'Evidencias OBS-025/027', 'S': 'Batería (sesión)'}[ref[0]]])
for c in ws[1]:
    c.fill = PatternFill('solid', fgColor='163B61'); c.font = Font(color='FFFFFF', bold=True)
for col, w in zip('ABCDEFG', [8, 44, 52, 40, 32, 24, 24]):
    ws.column_dimensions[col].width = w
ws2 = wb.create_sheet('Control documental')
for f in [['Documento', 'ANFECA_MANUAL_USUARIO_SOLICITANTE'], ['Versión', VERSION], ['Fecha', FECHA], ['Commit documentado', COMMIT],
          ['Estado', 'Versión definitiva del módulo solicitante (OBS-001 a OBS-040, H-001 a H-027)'],
          ['Datos', 'Ficticios (laboratorio); sin IP, localhost ni puertos'], ['Marcadores editables', 'Correo, teléfono, horario, liga oficial, sitio de convocatorias'],
          ['Capturas', f'{nfig} figuras; faltantes: {len(faltantes)}'], ['Mensajes observados', len(ind['mensajes'])], ['Fallas del recorrido', '; '.join(ind['fallas']) or 'Ninguna']]:
    ws2.append(f)
ws2.column_dimensions['A'].width = 24; ws2.column_dimensions['B'].width = 100
ws3 = wb.create_sheet('Mensajes observados')
ws3.append(['Pantalla', 'Campo', 'Origen', 'Mensaje'])
for m in ind['mensajes']:
    ws3.append([m['pantalla'], m['campo'], m['origen'], m['mensaje']])
wb.save(os.path.join(SAL, 'ANFECA_MATRIZ_PANTALLA_CAPTURA_SECCION.xlsx'))
print(f'Manual: {len(CAPS)} capítulos, {nfig} figuras, faltantes: {faltantes}')
