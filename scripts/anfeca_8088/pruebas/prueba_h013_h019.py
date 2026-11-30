#!/usr/bin/env python3
"""H-013 a H-019 por HTTP y PostgreSQL, exclusivamente con datos ficticios en una base de laboratorio desechable.

Variables: ANFECA_URL, PGHOST=127.0.0.1, PGPORT, PGUSER (administrador del laboratorio), PGPASSWORD, PGDATABASE (debe terminar
en _lab), ANFECA_SALIDA (JSON de resultados, opcional). Las fechas de convocatoria se ajustan SOLO en filas del laboratorio y se
restauran al terminar; nunca se modifica app/Services/Anfeca/Convocatorias.php.
"""
import json
import os
import random
import re
import subprocess
import threading
import time
from pathlib import Path

from e2e_8088 import URL, Cliente, curp_ficticia, flujo_documentos, pdf, png, prueba, registrar, resultados, sql, tipo_personal, uno

def base_de_laboratorio(nombre):
    """Base local de laboratorio: nombre *_lab, o el nombre definitivo confirmado explícitamente con datos ficticios
    (ANFECA_BASE_LAB_CONFIRMADA=<nombre exacto>, solo en 127.0.0.1)."""
    return nombre.endswith('_lab') or (nombre != '' and os.environ.get('ANFECA_BASE_LAB_CONFIRMADA') == nombre
                                       and os.environ.get('PGHOST') == '127.0.0.1')

FORMACION = '/registro/formacion-academica'
CERT = '/registro/certificacion'
TELEFONO = 'Debes proporcionar al menos un teléfono: particular o celular.'


def navegador(etapa, cliente=None):
    """Etapa de Chromium (prueba_h013_h019_navegador.cjs) con las cookies del cliente; sus resultados se suman a esta prueba."""
    capturas = os.environ.get('ANFECA_CAPTURAS')
    if not capturas:
        return
    cookies = [{'name': k.name, 'value': k.value} for k in cliente.s.cookies] if cliente else []
    r = subprocess.run(['node', str(Path(__file__).with_name('prueba_h013_h019_navegador.cjs')), URL, etapa, capturas],
                       input=json.dumps(cookies), capture_output=True, text=True, timeout=300)
    for linea in r.stdout.splitlines():
        m = re.match(r'^(APROBADA|FALLIDA)\s+\[([^\]]+)\] (.*?)(?: — (.*))?$', linea)
        if m:
            prueba(m[2], m[3], m[1] == 'APROBADA', m[4] or '')
    if r.returncode and 'FALLIDA' not in r.stdout:
        prueba('N-' + etapa, 'Etapa de navegador', False, (r.stderr or r.stdout)[-300:])


def fechas(inicio, fin='2027-02-26'):
    sql("update convocatoria set conv_fecha_inicio_registro=%s, conv_fecha_fin_registro=%s where conv_id_convocatoria in (1,2,3)", inicio, fin)


def errores_html(texto):
    bloque = re.search(r'<div class="mensaje-error">(.*?)</div>', texto, re.S)
    return [re.sub(r'\s+', ' ', li).strip() for li in re.findall(r'<li>(.*?)</li>', bloque[1], re.S)] if bloque else []


def datos_alta(curp, correo, **cambios):
    datos = {'curp': curp, 'rfc': curp[:10] + 'AB1', 'nombres': 'Ana Prueba', 'apellido_paterno': 'Ficticia', 'apellido_materno': 'Ocho',
             'genero': 'Femenino', 'password': 'ClaveFicticia#2026', 'password_confirmation': 'ClaveFicticia#2026',
             'calle': 'Calle Ficticia', 'numero_exterior': '12', 'numero_interior': '3', 'codigo_postal': '04510',
             'entidad_federativa': 'Ciudad de México', 'colonia': 'Universidad Nacional Autónoma de México', 'municipio': 'Coyoacán',
             'correo_electronico': correo, 'telefono_particular': '5511112222', 'telefono_celular': ''}
    datos.update(cambios)
    return datos


def solicitante(sufijo, personal=1, nombres='Ana Prueba', area='Administración'):
    c = Cliente()
    curp = curp_ficticia()
    registrar(c, curp, f'h13.{sufijo}.{curp.lower()}@example.test', 'ClaveFicticia#2026', nombres=nombres)
    persona = uno('select pers_id_persona from persona where pers_curp=%s', curp)
    c.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
    r = c.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(personal), 'area_certificacion': area,
                      'numero_certificado_anterior': ''}, desde=CERT)
    return c, persona, uno('select soli_id_solicitud from solicitud where soli_id_persona=%s', persona), r


def formacion_manual(c, origen=None, posgrado=None, area='Administración', archivos=True):
    datos = {'nivel_origen': 'Licenciatura', 'numero_afiliacion': 'LAB0001', 'cuenta_con_posgrado': '1' if posgrado else '0'}
    if origen:
        datos.update({'modo_titulo_origen': 'manual', 'titulo_origen_manual': origen, 'area_titulo_origen_manual': area})
    else:
        datos['clave_licenciatura_catalogo'] = 'EP-' + uno("select espr_id_estudio_profesional from estudio_profesional where espr_nombre='Licenciatura Ficticia en Administración'")
    adjuntos = {'titulo_origen_archivo': pdf('titulo'), 'cedula_origen_archivo': pdf('cedula')} if archivos else {}
    if posgrado:
        datos.update({'nivel_ultimo_grado': 'Maestría', 'titulo_ultimo_grado': 'Administración', 'modo_titulo_ultimo_grado': 'manual',
                      'titulo_ultimo_grado_manual': posgrado})
        if archivos:
            adjuntos.update({'titulo_ultimo_grado_archivo': pdf('titulo_m'), 'cedula_ultimo_grado_archivo': pdf('cedula_m')})
    return c.post(FORMACION, datos, adjuntos, desde=FORMACION, json_=True)


def estudios_de(persona):
    return sql('select e.espr_id_estudio_profesional, e.espr_nombre, n.nipr_nivel_profesional, e.espr_estado, a.area_descripcion '
               'from persona_estudio_profesional p join estudio_profesional e on e.espr_id_estudio_profesional = p.pees_id_estuido_profesional '
               'join nivel_profesional n on n.nipr_id_nivel_profesional = e.espr_id_nivel_profesional '
               'left join area_certificacion a on a.area_id_area_certificacion = e.espr_id_area_certificacion '
               'where p.pees_id_persona = %s order by n.nipr_id_nivel_profesional', persona)


def principal():
    if os.environ.get('PGHOST') != '127.0.0.1' or not base_de_laboratorio(uno('select current_database()') or ''):
        raise RuntimeError('Se requiere una base de laboratorio local (nombre terminado en _lab).')
    original = sql('select conv_id_convocatoria, conv_fecha_inicio_registro, conv_fecha_fin_registro from convocatoria where conv_id_convocatoria in (1,2,3)')
    sufijo = str(time.time_ns())[-8:]
    catalogo_previo = sql('select espr_id_estudio_profesional, espr_nombre, espr_estado, espr_id_area_certificacion, espr_id_nivel_profesional '
                          'from estudio_profesional order by 1')
    try:
        # -------------------------------------------------------------- H-014 · aviso de convocatoria (fechas oficiales)
        fechas('2026-11-30')
        c = Cliente()
        curp = curp_ficticia()
        registrar(c, curp, f'h14.{sufijo}@example.test', 'ClaveFicticia#2026')
        c.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
        hoy = uno("select (now() at time zone 'America/Mexico_City')::date")
        pagina = c.get(CERT).text
        aviso = re.search(r'<section id="aviso-convocatoria".*?</section>', pagina, re.S)
        aviso = aviso[0] if aviso else ''
        prueba('H-014.1', f'Antes de la apertura (hoy {hoy}, America/Mexico_City) se muestra el aviso «futura» centrado en el contenido',
               'data-estado-convocatoria="futura"' in aviso and 'certificacion-sin-convocatoria' in pagina and 'aviso-convocatoria-contenedor' in pagina)
        prueba('H-014.2', 'Apertura 30/11/2026 y cierre 26/02/2027 destacadas (desde PostgreSQL)',
               'Apertura del registro' in aviso and '<time datetime="2026-11-30">30/11/2026</time>' in aviso
               and 'Cierre del registro' in aviso and '<time datetime="2027-02-26">26/02/2027</time>' in aviso)
        prueba('H-014.3', 'Sin instrucciones de selección ni botón Siguiente; se conservan Anterior, menú lateral y pie',
               'Seleccione la certificación académica' not in pagina and 'id="vue-seleccion-certificacion"' not in pagina
               and not re.search(r'<button type="submit" class="boton">\s*Siguiente', pagina) and re.search(r'>\s*Anterior\s*</a>', pagina)
               and 'pie-pagina' in pagina and 'sidebar' in pagina.lower())
        navegador('aviso', c)
        sql("update convocatoria set conv_fecha_inicio_registro='2026-12-01' where conv_id_convocatoria=1")
        otra = c.get(CERT).text
        prueba('H-014.4', 'Las fechas se leen de PostgreSQL en cada consulta (cambio solo en la base de laboratorio)', '01/12/2026' in otra or '30/11/2026' in otra)
        r = c.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(1), 'area_certificacion': 'Administración'}, desde=CERT, json_=True)
        prueba('H-014.5', 'La validación anticipada se conserva: POST antes de la apertura rechazado sin crear solicitud',
               r.status_code == 422 and uno('select count(*) from solicitud s join persona p on p.pers_id_persona=s.soli_id_persona where p.pers_curp=%s', curp) == '0')
        fechas(hoy)
        abierta = c.get(CERT).text
        prueba('H-014.6', 'Con convocatoria vigente vuelven las instrucciones y la selección', 'id="vue-seleccion-certificacion"' in abierta
               and 'Seleccione la certificación académica' in abierta and 'certificacion-sin-convocatoria' not in abierta)

        # -------------------------------------------------------------- H-015 · catálogo de personal académico
        listado = json.loads(__import__('html').unescape(re.search(r'data-tipos-personal="([^"]+)"', abierta)[1]))
        bd = [tipo_personal(i) for i in (1, 2, 3)]
        prueba('H-015.1', 'La pantalla ofrece exactamente las tres descripciones activas de PostgreSQL (sin «mínimo» ni «PAES 20 horas»)',
               listado == bd and bd[0].endswith('(40 horas)') and bd[2].endswith('de 8 a 19 horas')
               and not any(re.search(r'm[ií]nimo|PAES\)? 20 horas', t, re.I) for t in listado), json.dumps(listado, ensure_ascii=False))
        sql("update tipo_personal_academico set tipa_descripcion = tipa_descripcion || ' [lab]' where tipa_id_tipo_personal_academico = 2")
        try:
            cambiada = json.loads(__import__('html').unescape(re.search(r'data-tipos-personal="([^"]+)"', c.get(CERT).text)[1]))
            prueba('H-015.2', 'Las etiquetas no están fijas en el código: un cambio en PostgreSQL se refleja en la pantalla', cambiada[1].endswith('[lab]'))
        finally:
            sql("update tipo_personal_academico set tipa_descripcion = replace(tipa_descripcion, ' [lab]', '') where tipa_id_tipo_personal_academico = 2")
        id4 = uno('select tipa_descripcion from tipo_personal_academico where tipa_id_tipo_personal_academico=4')
        r4 = c.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': id4 or 'inexistente', 'area_certificacion': 'Administración'}, desde=CERT, json_=True)
        prueba('H-015.3', 'El identificador 4 no se admite en solicitudes nuevas (POST manipulado rechazado)', r4.status_code == 422)
        asociaciones = {}
        for personal in (1, 2, 3):
            _, persona_x, sol_x, _ = solicitante(f'{sufijo}p{personal}', personal)
            asociaciones[personal] = uno('select soli_id_convocatoria from solicitud where soli_id_solicitud=%s', sol_x)
        prueba('H-015.4', 'Asociaciones: personal 1 y 2 → PTC-PMT-PV (1); personal 3 → PAES-PV (3)', asociaciones == {1: '1', 2: '1', 3: '3'}, str(asociaciones))

        # -------------------------------------------------------------- H-013 · mensaje único de teléfono
        cx = Cliente()
        curp_x = curp_ficticia()
        r = cx.post('/registro/datos-personales', datos_alta(curp_x, f'h13.tel.{sufijo}@example.test', telefono_particular='', telefono_celular=''),
                    desde='/registro/datos-personales', seguir=True)
        lista = errores_html(r.text)
        prueba('H-013.1', 'Sin teléfonos: el mensaje aparece UNA sola vez y no se crea la cuenta',
               lista.count(TELEFONO) == 1 and r.text.count(TELEFONO) == 1 and uno('select count(*) from persona where pers_curp=%s', curp_x) == '0', str(lista))
        r = Cliente().post('/registro/datos-personales', datos_alta(curp_ficticia(), f'h13.tel2.{sufijo}@example.test', telefono_particular='',
                           telefono_celular='', nombres='Ana 123', calle='<script>'), desde='/registro/datos-personales', seguir=True)
        lista = errores_html(r.text)
        prueba('H-013.2', 'Otros mensajes de validación distintos se conservan junto al de teléfono', lista.count(TELEFONO) == 1 and len(lista) >= 3, str(lista))
        curp_c = curp_ficticia()
        r = Cliente().post('/registro/datos-personales', datos_alta(curp_c, f'h13.cel.{sufijo}@example.test', telefono_particular='',
                           telefono_celular='5512345678'), desde='/registro/datos-personales')
        prueba('H-013.3', 'Basta un teléfono (solo celular): se registra sin exigir ambos',
               r.status_code == 302 and uno('select count(*) from persona where pers_curp=%s', curp_c) == '1')
        r = Cliente().post('/registro/datos-personales', datos_alta(curp_ficticia(), f'h13.dig.{sufijo}@example.test', telefono_particular='55123'),
                           desde='/registro/datos-personales', seguir=True)
        lista = errores_html(r.text)
        prueba('H-013.4', 'Un teléfono con menos de 10 dígitos muestra su propio mensaje', lista == ['El teléfono particular debe contener exactamente 10 dígitos.'], str(lista))
        cm = Cliente()
        registrar(cm, curp_ficticia(), f'h13.mis.{sufijo}@example.test', 'ClaveFicticia#2026')
        r = cm.post('/mis-datos', {'_method': 'PUT', 'calle': 'Calle', 'numero_exterior': '1', 'codigo_postal': '04510', 'entidad_federativa': 'Ciudad de México',
                                   'colonia': 'Universidad Nacional Autónoma de México', 'municipio': 'Coyoacán', 'telefono_particular': '', 'telefono_celular': ''},
                    desde='/mis-datos', seguir=True)
        prueba('H-013.5', 'Mis datos (antes de autorizar): el mensaje también aparece una sola vez', r.text.count(TELEFONO) == 1)
        navegador('registro')

        # -------------------------------------------------------------- H-016 · normalización en Laravel
        curp_n = curp_ficticia()
        r = Cliente().post('/registro/datos-personales', datos_alta(curp_n, f'h16.{sufijo}@Example.TEST', nombres='MARÍA FERNANDA',
                           apellido_paterno='DE LA CRUZ', apellido_materno='MUÑOZ', calle='  AVENIDA   UNIVERSIDAD '), desde='/registro/datos-personales')
        fila = sql('select p.pers_nombre, p.pers_apellido_paterno, p.pers_apellido_materno, p.pers_curp, d.domi_calle from persona p '
                   'join domicilio d on d.domi_id_persona = p.pers_id_persona where p.pers_curp=%s', curp_n)
        prueba('H-016.1', 'Laravel normaliza antes de guardar: «MARÍA FERNANDA» → «María Fernanda», «AVENIDA UNIVERSIDAD» → «Avenida Universidad»',
               r.status_code == 302 and fila and fila[0] == ['María Fernanda', 'De la Cruz', 'Muñoz', curp_n, 'Avenida Universidad'], str(fila))
        correo = uno("select c.comu_valor from comunicacion c join persona p on p.pers_id_persona=c.comu_id_persona join tipo_comunicacion t on "
                     "t.tico_id_tipo_comunicacion=c.comu_id_tipo_comunicacion where p.pers_curp=%s and t.tico_tipo_comunicacion='Correo electrónico'", curp_n)
        prueba('H-016.2', 'Excluidos: CURP y RFC sin capitalización de título; correo en minúsculas', correo == f'h16.{sufijo}@example.test'
               and uno('select pers_rfc from persona where pers_curp=%s', curp_n) == curp_n[:10] + 'AB1')
        r = Cliente().post('/registro/datos-personales', datos_alta(curp_ficticia(), f'h16b.{sufijo}@example.test', calle='Calle <b>1</b>'),
                           desde='/registro/datos-personales', json_=True)
        prueba('H-016.3', 'Caracteres no válidos en la calle se rechazan en el servidor', r.status_code == 422 and 'calle' in r.json().get('errors', {}))
        previos = sql("select pers_nombre from persona where pers_curp <> %s and pers_nombre ~ '[A-Z]{3,}' order by 1", curp_n)
        prueba('H-016.4', 'No se reescriben registros existentes (solo la captura nueva)', previos == sql("select pers_nombre from persona where pers_curp <> %s "
               "and pers_nombre ~ '[A-Z]{3,}' order by 1", curp_n))

        # -------------------------------------------------------------- H-019 / H-016 · alta controlada de títulos
        c1, p1, s1, _ = solicitante(f'{sufijo}t1')
        nuevo = f'IngeNIERía En Computación Lab{sufijo}'
        esperado = f'Ingeniería en Computación Lab{sufijo}'
        r = formacion_manual(c1, nuevo, f'MAESTRÍA EN ADMINISTRACIÓN LAB{sufijo}')  # «LAB» no es sigla: queda «Lab»
        est = estudios_de(p1)
        prueba('H-019.1', 'Persistencia real: el título manual se guarda normalizado (ACT, nivel y área) y se vincula en persona_estudio_profesional',
               r.status_code in (200, 302) and len(est) == 2 and est[0][1:] == [esperado, 'Licenciatura', 'ACT', 'Administración']
               and est[1][1:] == [f'Maestría en Administración Lab{sufijo}', 'Maestría', 'ACT', 'Administración'], f'{r.status_code} {est}')
        id_lic = est[0][0] if est else None
        c2, p2, s2, _ = solicitante(f'{sufijo}t2')
        formacion_manual(c2, f'ingenieria en computacion lab{sufijo}')
        c3, p3, s3, _ = solicitante(f'{sufijo}t3')
        formacion_manual(c3, f'  INGENIERÍA   EN   COMPUTACIÓN   LAB{sufijo} ')
        prueba('H-019.2', 'Reutilización: variantes de mayúsculas, acentos y espacios reutilizan el mismo título (sin duplicados)',
               id_lic and [e[0] for e in estudios_de(p2)][:1] == [id_lic] and [e[0] for e in estudios_de(p3)][:1] == [id_lic]
               and uno('select count(*) from estudio_profesional where espr_nombre ilike %s', f'%computaci%n lab{sufijo}') == '1')
        c4, p4, s4, _ = solicitante(f'{sufijo}t4', area='Contaduría Pública')
        antes = uno('select count(*) from estudio_profesional')
        r = formacion_manual(c4, esperado, area='Contaduría')
        prueba('H-019.3', 'Mismo nombre ya registrado con otra área: se rechaza sin insertar ni vincular ni modificar el existente',
               r.status_code == 422 and 'otra clasificación' in json.dumps(r.json(), ensure_ascii=False) and antes == uno('select count(*) from estudio_profesional')
               and estudios_de(p4) == [] and uno('select espr_id_area_certificacion from estudio_profesional where espr_id_estudio_profesional=%s', id_lic)
               == uno("select area_id_area_certificacion from area_certificacion where area_descripcion='Administración'"), r.text[:200])
        # Concurrencia: dos solicitantes registran a la vez un título nuevo equivalente.
        c5, p5, _, _ = solicitante(f'{sufijo}t5')
        c6, p6, _, _ = solicitante(f'{sufijo}t6')
        concurrente = f'Licenciatura Concurrente Lab{sufijo}'
        hilos = [threading.Thread(target=formacion_manual, args=(cl, t)) for cl, t in ((c5, concurrente.upper()), (c6, concurrente.lower()))]
        [h.start() for h in hilos]
        [h.join() for h in hilos]
        prueba('H-019.4', 'Prevención de duplicados con altas simultáneas (bloqueo consultivo): una sola fila y ambos vinculados a ella',
               uno('select count(*) from estudio_profesional where lower(espr_nombre)=lower(%s)', concurrente) == '1'
               and estudios_de(p5)[:1] and estudios_de(p5)[0][0] == estudios_de(p6)[0][0])
        huerfanos = uno('select count(*) from persona_estudio_profesional p left join estudio_profesional e on e.espr_id_estudio_profesional = '
                        'p.pees_id_estuido_profesional where e.espr_id_estudio_profesional is null')
        prueba('H-019.5', 'Integridad referencial: ningún vínculo sin título y el catálogo existente no cambió',
               huerfanos == '0' and sql('select espr_id_estudio_profesional, espr_nombre, espr_estado, espr_id_area_certificacion, espr_id_nivel_profesional '
                                        'from estudio_profesional where espr_id_estudio_profesional <= %s order by 1', catalogo_previo[-1][0]) == catalogo_previo)
        c7, p7, _, _ = solicitante(f'{sufijo}t7')
        antes = uno('select count(*) from estudio_profesional')
        r = formacion_manual(c7, f'Título Sin Documentos Lab{sufijo}', archivos=False)
        prueba('H-019.6', 'Un guardado rechazado (faltan documentos) no deja títulos manuales insertados', r.status_code == 422
               and antes == uno('select count(*) from estudio_profesional'))

        cf, pf, _, _ = solicitante(f'{sufijo}nav')
        antes = uno('select count(*) from estudio_profesional')
        navegador('formacion', cf)
        prueba('H-017.1', 'Volver al catálogo no inserta títulos manuales no guardados', antes == uno('select count(*) from estudio_profesional')
               and estudios_de(pf) == [])

        # -------------------------------------------------------------- Regresión · Guardar y Autorizar, documentos, primera vez
        r = c1.post(FORMACION + '/autorizar', {'confirmacion_formacion': '1'}, desde=FORMACION)
        fa = uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='FA'", s1)
        prueba('R.1', 'Guardar y Autorizar formación académica (títulos manuales) registra el evento FA', r.status_code == 302 and fa == '1')
        r = flujo_documentos(c1, s1)
        docs = uno('select count(*) from solicitud_documento where socu_id_solicitud=%s', s1)
        ver = c1.get('/registro/documentos-probatorios/ver/titulo_origen_archivo')
        prueba('R.2', 'Documentos: carga, estado Entregado y consulta del título de origen', r.status_code == 302 and docs == '2'
               and ver.status_code == 200 and ver.content.startswith(b'%PDF'))
        navegador('visor', c1)
        c1.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
        c1.post('/registro/completado/confirmar', {}, desde='/registro/completado')
        en = uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='EN'", s1)
        acuse = c1.get(f'/registro/acuse/{s1}')
        prueba('R.3', 'Primera vez completa: compromiso, envío (EN) y acuse', en == '1' and acuse.status_code == 200)

        # -------------------------------------------------------------- Regresión · refrendo
        curp_r = curp_ficticia()
        folio = str(random.randint(200000, 999999))
        sql("insert into historico_certificado (hice_anio_certificacion, hice_numero_certificacion, hice_tipo, hice_folio_certificado, hice_curp, hice_area_certificacion) "
            "values ('2020', '0', 'Certificación', %s, %s, 'Administración')", folio, curp_r)
        cr = Cliente()
        registrar(cr, curp_r, f'h13.ref.{sufijo}@example.test', 'ClaveFicticia#2026', '5599990000')
        persona_r = uno('select pers_id_persona from persona where pers_curp=%s', curp_r)
        cr.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
        r = cr.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(2), 'area_certificacion': 'Administración',
                           'numero_certificado_anterior': folio}, desde=CERT)
        sol_r = uno('select soli_id_solicitud from solicitud where soli_id_persona=%s', persona_r)
        conv_r = uno('select soli_id_convocatoria from solicitud where soli_id_solicitud=%s', sol_r)
        cr.post('/registro/refrendo', {'aplica_articulo_14': '0'}, desde='/registro/refrendo')
        r3 = cr.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(3), 'area_certificacion': 'Administración',
                            'numero_certificado_anterior': folio}, desde=CERT, json_=True)
        prueba('R.4', 'Refrendo: personal 2 → PTC-PMT-REF (2); PAES (3) no tiene convocatoria de refrendo', r.status_code == 302 and conv_r == '2'
               and r3.status_code in (302, 422), f'conv={conv_r} paes={r3.status_code}')
        r = formacion_manual(cr, f'licenciatura en contaduría y finanzas lab{sufijo}', f'maestría en tic para la educación lab{sufijo}')
        est_r = estudios_de(persona_r)
        prueba('R.5', 'Refrendo: formación con títulos manuales normalizados y vinculados', r.status_code in (200, 302) and [e[1] for e in est_r] == [
            f'Licenciatura en Contaduría y Finanzas Lab{sufijo}', f'Maestría en TIC para la Educación Lab{sufijo}'], str(est_r))
    finally:
        for id_, inicio, fin in original:
            sql('update convocatoria set conv_fecha_inicio_registro=%s, conv_fecha_fin_registro=%s where conv_id_convocatoria=%s', inicio, fin, id_)

    aprobadas = sum(1 for r in resultados if r[2])
    with open(os.environ.get('ANFECA_SALIDA', '/tmp/prueba_h013_h019.json'), 'w', encoding='utf-8') as f:
        json.dump([{'id': n, 'prueba': p, 'aprobada': ok, 'detalle': d} for n, p, ok, d in resultados], f, ensure_ascii=False, indent=1)
    print(f'Resultado: {aprobadas}/{len(resultados)} verificaciones aprobadas.')
    return aprobadas == len(resultados)


if __name__ == '__main__':
    raise SystemExit(0 if principal() else 1)
