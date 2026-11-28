#!/usr/bin/env python3
"""
LABORATORIO · Selección de certificación con los catálogos REALES de PostgreSQL (tipo_personal_academico y
area_certificacion): opciones con descripciones exactas, solo tipos activos, envío y persistencia del identificador
real, rechazo de identificadores inexistentes, inactivos o de texto, recuperación al regresar, solicitud nueva vacía,
las dos categorías PAES distintas y transición a Formación académica.

Requisitos: copia de PRUEBA servida (ANFECA_URL) y su base (PG*), con los 4 tipos de personal reales y las 5 áreas
reales. Para probar el rechazo de un tipo INACTIVO, ANFECA_TIPO_INACTIVO=<id> de una fila inactiva de la base de prueba.
"""
import html
import json
import os
import re
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_8088 import Cliente, curp_ficticia, registrar, sql, uno   # noqa: E402

TIPOS_REALES = [
    'Profesoras y profesores de Tiempo Completo (mínimo 40 horas)',
    'Profesoras y profesores de Medio Tiempo (20 horas)',
    'Profesoras y profesores de Asignatura de Educación Superior (PAES) 20 horas',
    'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas',
]
AREAS_REALES = ['Contaduría Pública', 'Administración', 'Informática Administrativa', 'Negocios Internacionales',
                'Otras Disciplinas Vinculadas al Ámbito Económico Administrativo']
resultados = []


def prueba(nombre, ok, detalle=''):
    resultados.append(bool(ok))
    print(('APROBADA ' if ok else 'FALLIDA  ') + nombre + (f' — {detalle}' if detalle else ''))


def datos_pantalla(c):
    t = c.get('/registro/certificacion').text
    leer = lambda attr: json.loads(html.unescape(re.search(attr + r'="([^"]*)"', t).group(1)))
    return leer('data-tipos-personal'), leer('data-areas-certificacion'), leer('data-seleccion')


def guardar(c, tipo, area, cert='ANFECA'):
    return c.post('/registro/certificacion', {'certificacion': cert, 'tipo_personal': str(tipo), 'area_certificacion': str(area),
                                              'numero_certificado_anterior': ''}, desde='/registro/certificacion')


def principal():
    ids_tipo = {d: uno('select tipa_id_tipo_personal_academico from tipo_personal_academico where tipa_descripcion = %s and tipa_estado', d) for d in TIPOS_REALES}
    ids_area = {d: uno('select area_id_area_certificacion from area_certificacion where area_descripcion = %s', d) for d in AREAS_REALES}
    if None in ids_tipo.values() or None in ids_area.values():
        print('DETENIDO: la base de prueba no tiene los catálogos reales.', ids_tipo, ids_area); return 1
    antes = sql('select * from tipo_personal_academico order by 1') + sql('select * from area_certificacion order by 1')

    c = Cliente()
    curp = curp_ficticia()
    registrar(c, curp, f'seleccion.{int(time.time())}@example.test', 'ClaveFicticia#2026')
    c.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
    persona = uno('select pers_id_persona from persona where pers_curp = %s', curp)

    tipos, areas, seleccion = datos_pantalla(c)
    activos = [d for d, in sql('select tipa_descripcion from tipo_personal_academico where tipa_estado order by tipa_id_tipo_personal_academico')]
    prueba('La pantalla ofrece exactamente los tipos de personal ACTIVOS de PostgreSQL, con su id y descripción exactos',
           [t['descripcion'] for t in tipos] == activos and {t['descripcion']: str(t['id']) for t in tipos if t['descripcion'] in ids_tipo} == ids_tipo,
           f'{len(tipos)} opciones')
    prueba('La pantalla ofrece las 5 áreas de PostgreSQL con su id y descripción exactos (incluida «Otras Disciplinas…»)',
           {a['descripcion']: str(a['id']) for a in areas} == ids_area)
    prueba('Solicitud nueva: tipo de personal y área sin selección', not seleccion.get('tipo_personal') and not seleccion.get('area_certificacion'))
    prueba('Las dos categorías PAES son opciones e identificadores distintos (sin equivalencias)',
           len({ids_tipo[TIPOS_REALES[2]], ids_tipo[TIPOS_REALES[3]]}) == 2)

    r = guardar(c, ids_tipo[TIPOS_REALES[0]], ids_area[AREAS_REALES[1]])
    folio = uno('select soli_id_solicitud from solicitud where soli_id_persona = %s', persona)
    prueba('Primera vez: guarda y continúa a Formación académica', r.status_code == 302 and '/registro/formacion-academica' in r.headers.get('Location', '') and folio)

    combinaciones_ok = []
    for d_tipo in TIPOS_REALES:
        for d_area in AREAS_REALES:
            r = guardar(c, ids_tipo[d_tipo], ids_area[d_area])
            fila = sql('select soli_id_tipo_personal_academico, soli_id_area_certificacion from solicitud where soli_id_solicitud = %s', folio)
            _, _, sel = datos_pantalla(c)
            combinaciones_ok.append(r.status_code == 302 and fila == [[ids_tipo[d_tipo], ids_area[d_area]]]
                                    and str(sel.get('tipo_personal')) == ids_tipo[d_tipo] and str(sel.get('area_certificacion')) == ids_area[d_area])
    prueba('Las 20 combinaciones (4 tipos × 5 áreas): se persisten los ids reales y la pantalla los recupera al regresar',
           all(combinaciones_ok), f'{sum(combinaciones_ok)}/20')

    paes = guardar(c, ids_tipo[TIPOS_REALES[3]], ids_area[AREAS_REALES[4]])
    fila = sql('select tp.tipa_descripcion, a.area_descripcion from solicitud s join tipo_personal_academico tp on tp.tipa_id_tipo_personal_academico = s.soli_id_tipo_personal_academico '
               'join area_certificacion a on a.area_id_area_certificacion = s.soli_id_area_certificacion where s.soli_id_solicitud = %s', folio)
    prueba('PAES de 8 a 19 horas con «Otras Disciplinas…»: se guarda exactamente esa categoría', paes.status_code == 302 and fila == [[TIPOS_REALES[3], AREAS_REALES[4]]], str(fila))

    previo = sql('select soli_id_tipo_personal_academico, soli_id_area_certificacion from solicitud where soli_id_solicitud = %s', folio)
    rechazos = {
        'tipo inexistente': guardar(c, 999999, ids_area[AREAS_REALES[0]]),
        'área inexistente': guardar(c, ids_tipo[TIPOS_REALES[0]], 999999),
        'tipo como texto (descripción anterior)': guardar(c, 'Profesoras y profesores de Tiempo Completo', ids_area[AREAS_REALES[0]]),
        'área como texto': guardar(c, ids_tipo[TIPOS_REALES[0]], 'Administración'),
    }
    inactivo = os.environ.get('ANFECA_TIPO_INACTIVO')
    if inactivo:
        rechazos['tipo inactivo'] = guardar(c, inactivo, ids_area[AREAS_REALES[0]])
    sin_cambio = sql('select soli_id_tipo_personal_academico, soli_id_area_certificacion from solicitud where soli_id_solicitud = %s', folio) == previo
    pagina = c.get('/registro/certificacion').text
    prueba('Rechaza identificadores inexistentes, inactivos o enviados como texto, sin modificar la solicitud',
           all(r.status_code == 302 and '/registro/certificacion' in r.headers.get('Location', '') for r in rechazos.values()) and sin_cambio,
           ', '.join(rechazos))
    prueba('Mensaje de validación visible', 'Seleccione un tipo de personal académico válido.' in html.unescape(pagina)
           or 'Seleccione un área de certificación válida.' in html.unescape(pagina))
    if inactivo:
        _tipos, _, _ = datos_pantalla(c)
        prueba('El tipo inactivo no se ofrece en la pantalla', inactivo not in [str(t['id']) for t in _tipos])

    despues = sql('select * from tipo_personal_academico order by 1') + sql('select * from area_certificacion order by 1')
    prueba('Los catálogos tipo_personal_academico y area_certificacion no se modificaron', antes == despues)

    print(f'\nResultado: {sum(resultados)}/{len(resultados)} verificaciones aprobadas.')
    return 0 if all(resultados) else 1


if __name__ == '__main__':
    sys.exit(principal())
