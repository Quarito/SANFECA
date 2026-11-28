#!/usr/bin/env python3
"""
Prueba HTTP de Formación académica con las banderas vigentes en 8086 (catálogo de licenciaturas, catálogo de
posgrados y declaración «Cuento con estudios de posgrado concluidos»). Mismas variables que e2e_8088.py.
Escenario 2: título de licenciatura y de maestría desde el catálogo. Escenario 1: solo licenciatura (manual).
"""
import html, json, os, re, sys, time
sys.path.insert(0, os.path.dirname(__file__))
from e2e_8088 import Cliente, curp_ficticia, pdf, png, prueba, registrar, resultados, sql, uno, flujo_documentos


def tipo_id(d):
    return uno("select tipa_id_tipo_personal_academico from tipo_personal_academico where tipa_descripcion = %s and tipa_estado", d)


def area_id(d):
    return uno("select area_id_area_certificacion from area_certificacion where area_descripcion = %s", d)


def formacion_pantalla(c):
    t = c.get('/registro/formacion-academica', seguir=True).text
    m = re.search(r'data-formacion="([^"]+)"', t)
    return json.loads(html.unescape(m.group(1))) if m else {}


def preparar(c, sufijo, area):
    curp = curp_ficticia()
    registrar(c, curp, f'catalogo.{sufijo}@example.test', 'ClaveFicticia#2026')
    persona = uno('select pers_id_persona from persona where pers_curp = %s', curp)
    c.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
    c.post('/registro/certificacion', {'certificacion': 'CACECA', 'tipo_personal': tipo_id('Profesoras y profesores de Asignatura de Educación Superior (PAES) 20 horas'),
                                       'area_certificacion': area_id(area) or area}, desde='/registro/certificacion')
    return persona, uno('select soli_id_solicitud from solicitud where soli_id_persona = %s', persona)


def estudios(persona):
    return sql('select e.espr_nombre, n.nipr_nivel_profesional, e.espr_estado from persona_estudio_profesional p join estudio_profesional e '
               'on e.espr_id_estudio_profesional = p.pees_id_estuido_profesional join nivel_profesional n on n.nipr_id_nivel_profesional = '
               "e.espr_id_nivel_profesional where p.pees_id_persona = %s order by case n.nipr_nivel_profesional when 'Licenciatura' then 0 else 1 end", persona)


def principal():
    reparar_fixture = os.environ.get('ANFECA_PROBAR_DOCUMENTO_FALTANTE') == '1'
    if reparar_fixture and (
        os.environ.get('APP_ENV') != 'testing'
        or os.environ.get('PGHOST') != '127.0.0.1'
        or os.environ.get('PGDATABASE') != 'anfeca_formacion_lab'
        or os.environ.get('DB_DATABASE') != 'anfeca_formacion_lab'
        or os.environ.get('DB_CONNECTION') != 'pgsql'
        or os.environ.get('DB_HOST') != '127.0.0.1'
        or os.environ.get('DB_PORT') != os.environ.get('PGPORT')
        or os.environ.get('DB_URL')
        or uno('select current_database()') != 'anfeca_formacion_lab'
    ):
        raise RuntimeError('La prueba de reparación exige el laboratorio temporal anfeca_formacion_lab.')
    sufijo = str(int(time.time()))[-6:]
    inst = uno("select inst_id_institucion from institucion where inst_numero_afiliacion = 'LAB0001'")

    # Fuente única: ESTUDIO_PROFESIONAL (programas sintéticos de estudios_sinteticos.sql en la base de prueba).
    def ep(nombre, nivel):
        return 'EP-' + uno("select e.espr_id_estudio_profesional from estudio_profesional e join nivel_profesional n on "
                           "n.nipr_id_nivel_profesional = e.espr_id_nivel_profesional where e.espr_nombre = %s and n.nipr_nivel_profesional = %s "
                           "and e.espr_estado = 'ACT'", nombre, nivel)
    lic, mae = 'Licenciatura Ficticia en Administración', 'Maestría Ficticia en Dirección de Empresas'
    clave_lic, clave_mae = ep(lic, 'Licenciatura'), ep(mae, 'Maestría')
    programas_antes = uno("select count(*) || '/' || md5(string_agg(t::text, ',' order by t::text)) from estudio_profesional t")

    c = Cliente()
    persona, sol = preparar(c, 'e2' + sufijo, 'Administración')
    b1 = c.get('/registro/catalogos/licenciaturas?q=ficticia&area=Administraci%C3%B3n', headers={'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}).json()
    nombres = [t['titulo'] for t in b1.get('titulos', [])]
    prueba(9, 'Búsqueda de licenciaturas en ESTUDIO_PROFESIONAL filtrada por área (incluye programas sin área, excluye otras áreas)',
           lic in nombres and 'Licenciatura Ficticia sin Área Asignada' in nombres and 'Licenciatura Ficticia en Contaduría Pública' not in nombres
           and all(t['clave'].startswith('EP-') for t in b1.get('titulos', [])), str(nombres))
    b2 = c.get('/registro/catalogos/posgrados?nivel=Maestr%C3%ADa&area=Administraci%C3%B3n', headers={'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}).json()
    nombres2 = [t['titulo'] for t in b2.get('titulos', [])]
    prueba(9, 'Posgrados por nivel y área desde ESTUDIO_PROFESIONAL', mae in nombres2 and 'Maestría Ficticia en Auditoría y Tributación' not in nombres2
           and 'Maestría Ficticia sin Área Asignada' in nombres2, str(nombres2))
    captura = {
        'nivel_origen': 'Licenciatura', 'modo_titulo_origen': 'catalogo', 'clave_licenciatura_catalogo': clave_lic,
        'cuenta_con_posgrado': '1', 'nivel_ultimo_grado': 'Maestría', 'titulo_ultimo_grado': 'Administración',
        'modo_titulo_ultimo_grado': 'catalogo', 'clave_posgrado_catalogo': clave_mae, 'institucion_afiliada_id': inst,
    }
    archivos = {'titulo_origen_archivo': pdf('t1'), 'cedula_origen_archivo': pdf('c1'), 'titulo_ultimo_grado_archivo': pdf('t2'),
                'cedula_ultimo_grado_archivo': png('c2')}
    malo = c.post('/registro/formacion-academica', dict(captura, clave_licenciatura_catalogo='EP-999999999'), archivos, desde='/registro/formacion-academica')
    cruzado = c.post('/registro/formacion-academica', dict(captura, clave_posgrado_catalogo=clave_lic), archivos, desde='/registro/formacion-academica')
    prueba(9, 'Validación del servidor: clave inexistente o de otro nivel rechazadas sin guardar', estudios(persona) == [], f'{malo.status_code} {cruzado.status_code}')
    r = c.post('/registro/formacion-academica', captura, archivos, desde='/registro/formacion-academica')
    est = estudios(persona)
    f = formacion_pantalla(c)
    prueba(9, 'Programas del catálogo guardados por su ID (ACT) y recuperados con su clave',
           r.status_code == 302 and est == [[lic, 'Licenciatura', 'ACT'], [mae, 'Maestría', 'ACT']]
           and f.get('clave_licenciatura_catalogo') == clave_lic and f.get('clave_posgrado_catalogo') == clave_mae
           and f.get('origen_titulo_origen') == 'catalogo' and f.get('cuenta_con_posgrado') == '1', f'{est} {r.headers.get("Location")}')
    a = c.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'}, desde='/registro/formacion-academica')
    prueba(9, 'Formación autorizada (4 documentos académicos)', '/registro/documentos-probatorios' in a.headers.get('Location', '')
           and uno("select count(*) from estado_solicitud where esso_id_solicitud = %s and esso_siglas = 'FA'", sol) == '1')
    prueba(9, 'ESTUDIO_PROFESIONAL intacto: ningún programa creado ni modificado al seleccionar del catálogo',
           uno("select count(*) || '/' || md5(string_agg(t::text, ',' order by t::text)) from estudio_profesional t") == programas_antes)
    r = flujo_documentos(c, sol)
    prueba(10, 'Documentos probatorios registrados', r.status_code == 302
           and uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='DP'", sol) == '1')
    c.post('/registro/completado/confirmar', {}, desde='/registro/compromiso')
    prueba(11, 'Envío requiere compromiso', uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='EN'", sol) == '0')
    c.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
    c.post('/registro/completado/confirmar', {}, desde='/registro/completado')
    acuse = c.get('/registro/acuse/' + str(sol))
    prueba(12, 'Envío y acuse PDF', acuse.status_code == 200 and acuse.content.startswith(b'%PDF')
           and uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='EN'", sol) == '1')

    for nivel, nombre in (
        ('Especialidad', 'Especialidad Ficticia en Gestión Organizacional'),
        ('Doctorado', 'Doctorado Ficticio en Administración Estratégica'),
    ):
        cliente_nivel = Cliente()
        persona_nivel, solicitud_nivel = preparar(cliente_nivel, nivel.lower() + sufijo, 'Administración')
        datos_nivel = dict(captura, nivel_ultimo_grado=nivel, clave_posgrado_catalogo=ep(nombre, nivel))
        cliente_nivel.post('/registro/formacion-academica', datos_nivel, archivos, desde='/registro/formacion-academica')
        autorizacion = cliente_nivel.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'},
                                          desde='/registro/formacion-academica')
        prueba(9, f'{nivel}: selección por ID, recuperación y autorización con documentos',
               estudios(persona_nivel) == [[lic, 'Licenciatura', 'ACT'], [nombre, nivel, 'ACT']]
               and formacion_pantalla(cliente_nivel).get('clave_posgrado_catalogo') == datos_nivel['clave_posgrado_catalogo']
               and '/registro/documentos-probatorios' in autorizacion.headers.get('Location', '')
               and uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='FA'", solicitud_nivel) == '1')

    c1 = Cliente()
    persona1, sol1 = preparar(c1, 'e1' + sufijo, 'Contaduría Pública')
    solo_licenciatura = {'nivel_origen': 'Licenciatura', 'cuenta_con_posgrado': '0', 'institucion_afiliada_id': inst}
    archivos_origen = {'titulo_origen_archivo': pdf('t1'), 'cedula_origen_archivo': pdf('c1')}
    r = c1.post('/registro/formacion-academica', dict(solo_licenciatura, modo_titulo_origen='manual',
                titulo_origen_manual='Licenciatura Ficticia en Contaduría y Finanzas'), archivos_origen,
                desde='/registro/formacion-academica', json_=True)
    prueba(9, 'La captura manual no puede crear programas ni asociar estudios', r.status_code == 422
           and estudios(persona1) == [] and 'titulo_origen_manual' in r.json().get('errors', {}))
    r = c1.post('/registro/formacion-academica', dict(solo_licenciatura,
                clave_licenciatura_catalogo=ep('Licenciatura Ficticia sin Área Asignada', 'Licenciatura')),
                archivos_origen, desde='/registro/formacion-academica')
    a = c1.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'}, desde='/registro/formacion-academica')
    est1 = estudios(persona1)
    f1 = formacion_pantalla(c1)
    prueba(9, 'Solo licenciatura sin área asignada: conserva el ID, autoriza con dos documentos y no cambia la clasificación',
           est1 == [['Licenciatura Ficticia sin Área Asignada', 'Licenciatura', 'ACT']] and f1.get('cuenta_con_posgrado') == '0'
           and f1.get('origen_titulo_origen') == 'catalogo' and '/registro/documentos-probatorios' in a.headers.get('Location', ''),
           f'{est1} {a.headers.get("Location")}')

    c3 = Cliente()
    persona3, sol3 = preparar(c3, 'e3' + sufijo, 'Otras Disciplinas Vinculadas al Ámbito Económico Administrativo')
    r = c3.post('/registro/formacion-academica', {
        'nivel_origen': 'Licenciatura', 'clave_licenciatura_catalogo': ep('Licenciatura Ficticia en Economía Aplicada', 'Licenciatura'),
        'cuenta_con_posgrado': '0', 'institucion_afiliada_id': inst,
    }, {'titulo_origen_archivo': pdf('t1'), 'cedula_origen_archivo': pdf('c1')}, desde='/registro/formacion-academica')
    prueba(9, 'Área que exige posgrado: se rechaza «solo licenciatura» y no se guarda nada', r.status_code == 302 and estudios(persona3) == []
           and uno('select count(*) from solicitud_documento where socu_id_solicitud = %s', sol3) == '0')

    prueba(9, 'El catálogo permanece idéntico después de solicitudes válidas y manipuladas',
           uno("select count(*) || '/' || md5(string_agg(t::text, ',' order by t::text)) from estudio_profesional t") == programas_antes)

    ok = all(x[2] for x in resultados)
    print(f'\nResultado: {sum(1 for x in resultados if x[2])}/{len(resultados)} verificaciones aprobadas.')
    return 0 if ok else 1


if __name__ == '__main__':
    sys.exit(principal())
