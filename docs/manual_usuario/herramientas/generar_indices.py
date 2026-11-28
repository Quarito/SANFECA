#!/usr/bin/env python3
"""Genera indice_capturas.md y mensajes_validacion.md a partir de la corrida de capturas (indice_corrida.json).
Los mensajes «capturados» se leyeron de la pantalla durante la corrida; los «del código» son los textos exactos que el
candidato d45c046 devuelve en esas validaciones (se citan sin reescribirlos)."""
import json
import os

BASE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
d = json.load(open(os.path.join(BASE, 'herramientas', 'indice_corrida.json'), encoding='utf-8'))

extra = [
    {'archivo': 'S38_sesion_aviso_inactividad.png', 'pantalla': 'Sesión por inactividad · aviso previo al cierre', 'perfil': 'Solicitante', 'ruta': '/panel',
     'nota': 'Captura con la sesión del laboratorio reducida a 1 minuto solo para mostrar el aviso; en el candidato la sesión es de 120 minutos'},
    {'archivo': 'S39_sesion_finalizada.png', 'pantalla': 'Sesión finalizada por inactividad', 'perfil': 'Solicitante', 'ruta': '/sesion-finalizada', 'nota': ''},
]
indice = d['indice'] + [e for e in extra if os.path.exists(os.path.join(BASE, 'capturas', e['archivo']))]
orden = {'S': 1, 'R': 2, 'N': 3, 'Z': 4}
indice.sort(key=lambda e: (orden.get(e['archivo'][0], 9), e['archivo']))

with open(os.path.join(BASE, 'indice_capturas.md'), 'w', encoding='utf-8') as f:
    f.write('# Índice de capturas\n\n')
    f.write('Capturas reales del candidato `d45c046` (rama `integracion/anfeca-8090-cierre`) en el **laboratorio**, servido en '
            '`APP_ENV=production` y resolución 1366 × 768 (página completa). Todos los datos son **ficticios**. '
            f'Folio de primera vez: **{d["folio"]}** · folio de refrendo (artículo 14): **{d["folioRef"]}**. '
            'No corresponden a pruebas en el servidor institucional.\n\n')
    f.write('Prefijos: **S** solicitante · **R** refrendo · **N** coordinación nacional · **Z** coordinación regional.\n\n')
    f.write('| Archivo | Pantalla o paso | Perfil | Ruta | Nota |\n|---|---|---|---|---|\n')
    for e in indice:
        nota = e['nota'].replace('|', '/')
        f.write(f"| `{e['archivo']}` | {e['pantalla']} | {e['perfil']} | `{e['ruta']}` | {nota} |\n")

capturados = d['mensajes']
for m in capturados:
    if m['mensaje'].startswith('Please check this box'):
        m['mensaje'] = 'Mensaje nativo del navegador para casillas obligatorias (su texto depende del idioma del navegador)'
    m['mensaje'] = m['mensaje'].lstrip('! ').strip()

del_codigo = [
    ('Inicio de sesión', 'Intentos', 'Más de 5 intentos por minuto o 15 por hora para la misma cuenta: respuesta de demasiados intentos (429)'),
    ('Registro', 'CURP', 'Formato oficial de 18 caracteres; la CURP no debe estar registrada'),
    ('Registro', 'RFC', 'El RFC ya está registrado.'),
    ('Registro', 'Correo electrónico', 'El correo electrónico ya está registrado.'),
    ('Registro / Mis datos', 'Teléfonos', 'Debes proporcionar al menos un teléfono: particular o celular.'),
    ('Registro / Mis datos', 'Teléfono particular', 'El teléfono particular debe contener exactamente 10 dígitos.'),
    ('Registro / Mis datos', 'Teléfono celular', 'El teléfono celular debe contener exactamente 10 dígitos.'),
    ('Registro / Mis datos', 'Alcaldía o municipio', 'La alcaldía o municipio no corresponde al código postal <CP> (<municipios del CP>).'),
    ('Registro / Mis datos', 'Entidad federativa', 'La entidad federativa no corresponde al código postal <CP> (<entidad>).'),
    ('Registro / Mis datos', 'Colonia', 'La colonia no corresponde al código postal <CP>. Seleccione una de las colonias registradas para ese código.'),
    ('Mis datos · autorización', 'Confirmación', 'Debes aceptar la confirmación de tus datos.'),
    ('Mis datos · autorización', 'Datos obligatorios', 'Completa los datos personales obligatorios antes de autorizar.'),
    ('Mis datos', 'Modificación', 'Los datos personales ya fueron autorizados y no pueden modificarse.'),
    ('Certificación', 'Certificación', 'Ya tiene una solicitud en proceso. Debe continuarla antes de iniciar otra certificación.'),
    ('Certificación (refrendo)', 'Número de certificado', 'El número proporcionado no corresponde al certificado vinculado al refrendo.'),
    ('Certificación (refrendo)', 'Número de certificado', 'Ya existe una solicitud de refrendo de este certificado en el periodo vigente.'),
    ('Certificación', 'Consulta de antecedentes', 'Complete y autorice sus datos personales antes de consultar.'),
    ('Datos de refrendo', 'Acceso', 'No existe un refrendo activo. Primero debe guardar su selección de certificación.'),
    ('Formación académica', 'Licenciatura', 'Seleccione su licenciatura de los estudios profesionales registrados. Si no aparece, consulte a Coordinación.'),
    ('Formación académica', 'Licenciatura', 'La licenciatura seleccionada no está disponible. Seleccione un estudio activo o consulte a Coordinación.'),
    ('Formación académica', 'Licenciatura', 'El área del estudio seleccionado no permite confirmar esta certificación. Revise su selección o consulte a Coordinación.'),
    ('Formación académica', 'Posgrado', 'Indique si cuenta con estudios de posgrado concluidos.'),
    ('Formación académica', 'Posgrado', 'Seleccione un posgrado registrado. Si no aparece, consulte a Coordinación.'),
    ('Formación académica', 'Posgrado', 'El título debe estar activo y corresponder al nivel y área seleccionados.'),
    ('Formación académica', 'Último grado', 'El último grado debe ser Especialidad, Maestría o Doctorado. Si solo cuenta con licenciatura, desmarque la casilla «Cuento con estudios de posgrado concluidos».'),
    ('Formación académica', 'Archivos', 'PDF, JPG o PNG. Máximo 5 MB.'),
    ('Formación académica', 'Edición', 'La formación académica está finalizada y no puede modificarse.'),
    ('Documentos probatorios', 'Archivos', 'PDF, JPG o PNG. Máximo 5 MB por archivo; enlace de hasta 300 caracteres'),
    ('Documentos probatorios', 'Guardado', 'No fue posible guardar los documentos.'),
    ('Aceptación y compromiso', 'Solicitud', 'La solicitud ya no permite registrar la aceptación.'),
    ('Finalización', 'Envío', 'Debe completar todos los requisitos antes del envío.'),
    ('Finalización', 'Envío', 'Debe aceptar el compromiso de entrega de documentación antes de enviar su solicitud.'),
    ('Finalización', 'Envío', 'La solicitud requiere una nueva revisión antes del envío.'),
    ('Recuperación de contraseña', 'Intentos', 'Más de 3 solicitudes por minuto o 5 por hora para el mismo correo: respuesta de demasiados intentos (429)'),
    ('Coordinación regional', 'Expediente fuera de zona', 'Página «404 Not Found» (el expediente no existe dentro de su alcance)'),
]
with open(os.path.join(BASE, 'mensajes_validacion.md'), 'w', encoding='utf-8') as f:
    f.write('# Mensajes de validación\n\n')
    f.write('Textos **exactos** del candidato `d45c046`. La primera tabla reúne los mensajes que aparecieron en pantalla durante '
            'la corrida de capturas (escenarios controlados, datos ficticios). La segunda reúne los mensajes que el sistema '
            'devuelve en otras validaciones; se citan desde el código del candidato, sin reescribirlos. Los valores entre '
            '`<…>` se sustituyen por los datos capturados.\n\n')
    f.write('## Observados en pantalla\n\n| Pantalla | Campo | Origen | Mensaje |\n|---|---|---|---|\n')
    for m in capturados:
        f.write(f"| {m['pantalla']} | {m['campo']} | {m['origen']} | {m['mensaje']} |\n")
    f.write('\n## Otras validaciones del sistema\n\n| Pantalla | Campo | Mensaje o regla |\n|---|---|---|\n')
    for p, c, t in del_codigo:
        f.write(f'| {p} | {c} | {t} |\n')
print(len(indice), 'capturas;', len(capturados), '+', len(del_codigo), 'mensajes')
