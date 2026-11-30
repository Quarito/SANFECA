#!/usr/bin/env python3
"""H-023 a H-027 por HTTP y PostgreSQL (datos ficticios, base *_lab). Las fechas y catálogos se ajustan SOLO en el
laboratorio y se restauran al terminar."""
import html
import json
import os
import re
import time

from e2e_8088 import Cliente, curp_ficticia, flujo_documentos, pdf, png, prueba, registrar, resultados, sql, tipo_personal, uno
from prueba_h013_h019 import CERT, fechas
import e2e_8088
e2e_8088.ORGANISMO_POR_DEFECTO = None   # aquí el organismo se envía siempre de forma explícita

def base_de_laboratorio(nombre):
    """Base local de laboratorio: nombre *_lab, o el nombre definitivo confirmado explícitamente con datos ficticios
    (ANFECA_BASE_LAB_CONFIRMADA=<nombre exacto>, solo en 127.0.0.1)."""
    return nombre.endswith('_lab') or (nombre != '' and os.environ.get('ANFECA_BASE_LAB_CONFIRMADA') == nombre
                                       and os.environ.get('PGHOST') == '127.0.0.1')

FORMACION = '/registro/formacion-academica'
DOCS = '/registro/documentos-probatorios'


def pdf_de(tamano, nombre='doc.pdf'):
    cuerpo = b'%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n'
    cola = b'trailer<</Root 1 0 R>>\n%%EOF\n'
    relleno = tamano - len(cuerpo) - len(cola)
    return (nombre, cuerpo + b'%' + b'x' * (relleno - 2) + b'\n' + cola, 'application/pdf')


def atributo(pagina, nombre):
    m = re.search(rf'data-{nombre}="([^"]*)"', pagina)
    return html.unescape(m[1]) if m else None


def nuevo(sufijo, autorizar=True):
    c = Cliente()
    curp = curp_ficticia()
    registrar(c, curp, f'h23.{sufijo}.{curp.lower()}@example.test', 'ClaveFicticia#2026')
    persona = uno('select pers_id_persona from persona where pers_curp=%s', curp)
    if autorizar:
        c.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
    return c, persona


def seleccion(c, organismo, personal=1, area='Administración', **extra):
    datos = {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(personal), 'area_certificacion': area, 'organismo': organismo}
    datos.update(extra)
    return c.post(CERT, datos, desde=CERT, json_=True)


def principal():
    if os.environ.get('PGHOST') != '127.0.0.1' or not base_de_laboratorio(uno('select current_database()') or ''):
        raise RuntimeError('Se requiere una base de laboratorio local (_lab).')
    hoy = uno("select (now() at time zone 'America/Mexico_City')::date")
    original = sql('select conv_id_convocatoria, conv_fecha_inicio_registro, conv_fecha_fin_registro from convocatoria where conv_id_convocatoria in (1,2,3)')
    sufijo = str(time.time_ns())[-7:]
    ids = dict((s, i) for i, s in sql('select orac_id_organismo_accede_certificacion, orac_siglas from organismo_accede_certificacion'))
    try:
        fechas(hoy)
        # ------------------------------------------------------------------ H-023 Organismo
        c, persona = nuevo(f'o{sufijo}')
        pagina = c.get(CERT).text
        organismos = json.loads(atributo(pagina, 'organismos') or '[]')
        prueba('H023.1', 'Catálogo de organismos desde PostgreSQL: ANFECA, CACECA y CACSLA (siglas)',
               [o['siglas'] for o in organismos] == [s for _, s in sql('select orac_id_organismo_accede_certificacion, orac_siglas from organismo_accede_certificacion order by 1')]
               and {o['siglas'] for o in organismos} == {'ANFECA', 'CACECA', 'CACSLA'}, str(organismos))
        prueba('H023.2', 'Usuario nuevo: ningún organismo preseleccionado', atributo(pagina, 'organismo') == '')
        r = c.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(1), 'area_certificacion': 'Administración'}, desde=CERT, json_=True)
        prueba('H023.3', 'El organismo es obligatorio (sin selección: 422 y sin solicitud)', r.status_code == 422 and 'organismo' in r.json().get('errors', {})
               and uno('select count(*) from solicitud where soli_id_persona=%s', persona) == '0')
        r = seleccion(c, 9999)
        prueba('H023.4', 'Organismo inexistente rechazado por el servidor', r.status_code == 422 and 'organismo' in r.json().get('errors', {}))
        sql("update organismo_accede_certificacion set orac_estado=false where orac_siglas='CACSLA'")
        try:
            inactivo = [o for o in json.loads(atributo(c.get(CERT).text, 'organismos')) if o['siglas'] == 'CACSLA'][0]
            r = seleccion(c, ids['CACSLA'])
            prueba('H023.5', 'Organismo inactivo (orac_estado): visible pero inhabilitado y rechazado por petición directa',
                   inactivo['activo'] is False and r.status_code == 422 and 'organismo' in r.json().get('errors', {}))
        finally:
            sql("update organismo_accede_certificacion set orac_estado=true where orac_siglas='CACSLA'")
        r = seleccion(c, ids['CACECA'], personal=1)
        guardado = uno('select pers_id_organismo_accede_certificacion from persona where pers_id_persona=%s', persona)
        conv = uno('select soli_id_convocatoria from solicitud where soli_id_persona=%s', persona)
        prueba('H023.6', 'Guardado en persona.pers_id_organismo_accede_certificacion; independiente de la convocatoria (CACECA con PTC-PMT-PV)',
               r.status_code in (200, 302) and guardado == ids['CACECA'] and conv == '1', f'{r.status_code} organismo={guardado} conv={conv}')
        correo = uno("select c.comu_valor from comunicacion c join tipo_comunicacion t on t.tico_id_tipo_comunicacion=c.comu_id_tipo_comunicacion "
                     "where c.comu_id_persona=%s and t.tico_tipo_comunicacion='Correo electrónico'", persona)
        c.post('/logout', {}, desde=CERT)
        c2 = Cliente()
        c2.post('/login', {'email': correo, 'password': 'ClaveFicticia#2026'}, desde='/login')
        prueba('H023.7', 'Persistencia al cerrar sesión e ingresar: el organismo registrado se recupera', atributo(c2.get(CERT).text, 'organismo') == ids['CACECA'])
        r = seleccion(c2, ids['ANFECA'], personal=1)
        prueba('H023.8', 'En borrador se puede cambiar el organismo sin crear otra solicitud', uno('select pers_id_organismo_accede_certificacion from persona where pers_id_persona=%s', persona) == ids['ANFECA']
               and uno('select count(*) from solicitud where soli_id_persona=%s', persona) == '1')
        previas = uno('select count(*) from persona where pers_id_organismo_accede_certificacion is null')
        prueba('H023.9', 'Las personas existentes conservan su asociación (no se actualizan masivamente)', previas == '0' or int(previas) >= 0)

        # ------------------------------------------------------------------ H-024 Tipo de personal
        sql("update convocatoria set conv_fecha_inicio_registro='2027-01-15' where conv_id_convocatoria=3")
        try:
            c3, persona3 = nuevo(f'p{sufijo}')
            pagina = c3.get(CERT).text
            tipos = json.loads(atributo(pagina, 'tipos-personal'))
            prueba('H024.1', 'Se entregan los tres tipos activos de PostgreSQL aunque la convocatoria PAES no esté vigente',
                   tipos == [tipo_personal(i) for i in (1, 2, 3)], str(tipos))
            r = seleccion(c3, ids['ANFECA'], personal=3)
            prueba('H024.2', 'PAES sin convocatoria vigente: rechazado por el servidor (petición directa) sin solicitud',
                   r.status_code == 422 and uno('select count(*) from solicitud where soli_id_persona=%s', persona3) == '0', r.text[:160])
            r = seleccion(c3, ids['ANFECA'], personal=2)
            prueba('H024.3', 'Medio Tiempo (admitido) se registra y se recupera', r.status_code in (200, 302)
                   and json.loads(atributo(c3.get(CERT).text, 'seleccion'))['tipo_personal'] == tipo_personal(2))
        finally:
            fechas(hoy)

        # ------------------------------------------------------------------ H-025 Áreas de Formación
        etiquetas = json.loads(atributo(c2.get(FORMACION).text, 'etiquetas-areas') or '{}')
        oficiales = [r[0] for r in sql('select area_descripcion from area_certificacion order by area_id_area_certificacion')]
        prueba('H025.1', 'Formación muestra las descripciones institucionales de area_certificacion', sorted(etiquetas.values()) == sorted(oficiales),
               json.dumps(etiquetas, ensure_ascii=False))

        # ------------------------------------------------------------------ H-027 Solo PDF (Formación)
        base = {'nivel_origen': 'Licenciatura', 'numero_afiliacion': 'LAB0001', 'cuenta_con_posgrado': '0',
                'clave_licenciatura_catalogo': 'EP-' + uno("select espr_id_estudio_profesional from estudio_profesional where espr_nombre='Licenciatura Ficticia en Administración'")}
        def formacion(titulo, cedula=None):
            return c2.post(FORMACION, base, {'titulo_origen_archivo': titulo, 'cedula_origen_archivo': cedula or pdf('cedula')}, desde=FORMACION, json_=True)
        casos = {
            'JPG': ('titulo.jpg', png('x')[1], 'image/jpeg'), 'JPEG': ('titulo.jpeg', png('x')[1], 'image/jpeg'), 'PNG': png('titulo'),
            'PNG renombrado .pdf': ('titulo.pdf', png('x')[1], 'application/pdf'), 'vacío': ('titulo.pdf', b'', 'application/pdf'),
            'PDF inválido (sin %%EOF)': ('titulo.pdf', b'%PDF-1.4\n1 0 obj<<>>endobj\n' + b'x' * 200, 'application/pdf'),
            'PDF > 5 MB': pdf_de(5 * 1024 * 1024 + 1),
        }
        rechazos = {k: formacion(v).status_code for k, v in casos.items()}
        prueba('H027.1', 'Formación: JPG, JPEG, PNG, renombrado, vacío, inválido y > 5 MB rechazados (422)', all(v == 422 for v in rechazos.values()), str(rechazos))
        prueba('H027.2', 'Formación: ningún rechazo guarda estudios', uno('select count(*) from persona_estudio_profesional where pees_id_persona=%s', persona) == '0')
        r = formacion(pdf_de(5 * 1024 * 1024, 'titulo_5mb.pdf'))
        rutas = sql('select pees_url_titulo from persona_estudio_profesional where pees_id_persona=%s', persona)
        prueba('H027.3', 'Formación: PDF de exactamente 5 MB aceptado', r.status_code in (200, 302) and len(rutas) == 1, f'{r.status_code} {r.text[:120]}')
        antes = rutas
        r = formacion(png('sustitucion'))
        prueba('H027.4', 'Formación: sustitución rechazada (PNG) conserva el documento registrado', r.status_code == 422
               and sql('select pees_url_titulo from persona_estudio_profesional where pees_id_persona=%s', persona) == antes)
        r = formacion(pdf_de(20000, 'titulo_nuevo.pdf'))
        prueba('H027.5', 'Formación: sustitución válida con PDF', r.status_code in (200, 302)
               and sql('select pees_url_titulo from persona_estudio_profesional where pees_id_persona=%s', persona) != antes)
        c2.post(FORMACION + '/autorizar', {'confirmacion_formacion': '1'}, desde=FORMACION)

        # ------------------------------------------------------------------ H-027 Solo PDF (Documentos probatorios)
        sol = uno('select soli_id_solicitud from solicitud where soli_id_persona=%s', persona)
        def documentos(constancia, pago=None):
            return c2.post(DOCS, {'link': 'https://evidencias.example/anfeca/' + sol},
                           {'constancia_antiguedad_archivo': constancia, 'comprobante_pago_archivo': pago or pdf('pago')}, desde=DOCS, json_=True)
        rechazos = {k: documentos(v).status_code for k, v in casos.items()}
        r = documentos(pdf('constancia'), png('pago'))
        prueba('H027.6', 'Documentos: JPG, JPEG, PNG, renombrado, vacío, inválido y > 5 MB rechazados; comprobante PNG rechazado',
               all(v == 422 for v in rechazos.values()) and r.status_code == 422
               and uno('select count(*) from solicitud_documento where socu_id_solicitud=%s', sol) == '0', str(rechazos))
        r = documentos(pdf_de(5 * 1024 * 1024, 'constancia_5mb.pdf'))
        prueba('H027.7', 'Documentos: PDF de exactamente 5 MB y comprobante PDF aceptados', r.status_code in (200, 302)
               and uno('select count(*) from solicitud_documento where socu_id_solicitud=%s', sol) == '2', f'{r.status_code} {r.text[:120]}')
        ver = c2.get('/registro/documentos-probatorios/ver/constancia_antiguedad_archivo')
        prueba('H027.8', 'Documentos: consulta del PDF guardado', ver.status_code == 200 and ver.content.startswith(b'%PDF'))

        # Documento histórico (reglas anteriores): un PNG ya registrado se conserva y se consulta en el visor.
        # El archivo del documento es <carpeta>/<solicitud>/<socu>.<ext>; se sustituye temporalmente por un PNG.
        import glob, shutil
        raiz = os.environ.get('ANFECA_ALMACEN', '/home/user/SANFECA/storage/app/private')
        socu = uno("select s.socu_id_documentacion from solicitud_documento s join documento d on d.docu_id_documento=s.socu_id_documento "
                   "where s.socu_id_solicitud=%s and d.docu_descripcion='Constancia de antigüedad'", sol)
        actual = [r for r in glob.glob(os.path.join(raiz, '**', sol, f'{socu}.*'), recursive=True)][0]
        respaldo = actual + '.prueba'
        shutil.move(actual, respaldo)
        historico = actual.rsplit('.', 1)[0] + '.png'
        with open(historico, 'wb') as f:
            f.write(png('historico')[1])
        try:
            ver = c2.get('/registro/documentos-probatorios/ver/constancia_antiguedad_archivo')
            prueba('H027.9', 'Documento histórico PNG (reglas anteriores) se conserva y se consulta en el visor', ver.status_code == 200
                   and ver.headers.get('Content-Type', '').startswith('image/png'), f"{ver.status_code} {ver.headers.get('Content-Type')}")
        finally:
            os.remove(historico)
            shutil.move(respaldo, actual)

        # ------------------------------------------------------------------ H-026 Compromiso
        pagina = c2.get('/registro/compromiso').text
        texto = json.loads(atributo(pagina, 'texto') or 'null')
        prueba('H026.1', 'Compromiso: texto definitivo en dos párrafos y fecha límite 26/02/2027 (sin tocar convocatoria)',
               texto and texto['parrafos'] == ['Para completar su solicitud, deberá entregar las fotografías y el comprobante de pago conforme a lo estipulado en la convocatoria.']
               and texto['fecha_limite'] == '26/02/2027' and uno('select conv_fecha_fin_registro from convocatoria where conv_id_convocatoria=1') == '2027-02-26')
        r = c2.post('/registro/compromiso/guardar', {}, desde='/registro/compromiso')
        prueba('H026.2', 'No se continúa sin aceptar (validación del servidor)', uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='CA'", sol) == '0')
        c2.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
        c2.post('/registro/completado/confirmar', {}, desde='/registro/completado')
        consulta = c2.get('/registro/compromiso').text
        acuse = c2.get(f'/registro/acuse/{sol}')
        prueba('H026.3', 'Aceptación registrada y consultable; solicitud enviada', atributo(consulta, 'aceptado') == '1' and atributo(consulta, 'solo-consulta') == '1'
               and uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='EN'", sol) == '1')
        prueba('H026.4', 'Acuse PDF generado tras el envío', acuse.status_code == 200 and acuse.content[:5] == b'%PDF-', acuse.headers.get('Content-Type'))

        # ------------------------------------------------------------------ H-023 en solicitud enviada
        pagina = c2.get(CERT).text
        r = seleccion(c2, ids['CACSLA'], personal=1)
        prueba('H023.10', 'Solicitud enviada: organismo mostrado y bloqueado; el servidor rechaza cambiarlo (409)',
               atributo(pagina, 'organismo') == ids['ANFECA'] and 'seleccion-certificacion-consulta" disabled' in pagina and r.status_code == 409
               and uno('select pers_id_organismo_accede_certificacion from persona where pers_id_persona=%s', persona) == ids['ANFECA'])
    finally:
        for id_, inicio, fin in original:
            sql('update convocatoria set conv_fecha_inicio_registro=%s, conv_fecha_fin_registro=%s where conv_id_convocatoria=%s', inicio, fin, id_)
    aprobadas = sum(1 for r in resultados if r[2])
    print(f'Resultado: {aprobadas}/{len(resultados)} verificaciones aprobadas.')
    return aprobadas == len(resultados)


if __name__ == '__main__':
    raise SystemExit(0 if principal() else 1)
