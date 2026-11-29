#!/usr/bin/env python3
"""
ANFECA · Auditoría de utilización del modelo físico (37 tablas). SOLO LECTURA.
- Estructura y conteos: PostgreSQL (transacción de solo lectura) de la base indicada (laboratorio o, por el
  administrador autorizado, 8090). No exporta filas: solo metadatos y conteos.
- Utilización: análisis estático del código Laravel/Vue/Blade (app, config, routes, resources).
Uso: PGHOST=… PGPORT=… PGDATABASE=… PGUSER=… PGPASSWORD=… python3 generar_auditoria_bd.py <repo> <salida> [etiqueta_base]
"""
import json, os, re, subprocess, sys, collections
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment
from openpyxl.utils import get_column_letter
from openpyxl.chart import BarChart, Reference
from openpyxl.worksheet.table import Table, TableStyleInfo

REPO, SALIDA = sys.argv[1], sys.argv[2]
ETIQUETA = sys.argv[3] if len(sys.argv) > 3 else 'laboratorio (datos ficticios)'
os.makedirs(SALIDA, exist_ok=True)
PSQL = os.environ.get('PSQL', 'psql')


def q(sql):
    r = subprocess.run([PSQL, '-X', '-At', '-F', '\x1f', '-c', 'BEGIN TRANSACTION READ ONLY; ' + sql + '; ROLLBACK;'], capture_output=True, text=True)
    if r.returncode:
        raise SystemExit(r.stderr)
    return [l.split('\x1f') for l in r.stdout.splitlines() if l and l not in ('BEGIN', 'ROLLBACK')]


# ------------------------------------------------------------------ estructura real
tablas = [t[0] for t in q("select tablename from pg_tables where schemaname='public' order by 1")]
columnas = q("""select c.table_name, c.column_name, c.data_type, coalesce(c.character_maximum_length::text, c.numeric_precision::text, ''),
    c.is_nullable, coalesce(c.column_default, ''), c.ordinal_position from information_schema.columns c
    where c.table_schema='public' order by c.table_name, c.ordinal_position""")
pks = collections.defaultdict(list)
for t, c in q("""select tc.table_name, kcu.column_name from information_schema.table_constraints tc join information_schema.key_column_usage kcu
    on kcu.constraint_name = tc.constraint_name and kcu.table_schema = tc.table_schema where tc.table_schema='public' and tc.constraint_type='PRIMARY KEY'"""):
    pks[t].append(c)
fks = q("""select conrelid::regclass::text, a.attname, confrelid::regclass::text, af.attname, conname from pg_constraint c
    join pg_attribute a on a.attrelid = c.conrelid and a.attnum = any(c.conkey)
    join pg_attribute af on af.attrelid = c.confrelid and af.attnum = any(c.confkey)
    where c.contype='f' and c.connamespace='public'::regnamespace order by 1,2""")
indices = collections.defaultdict(list)
for t, i, d in q("select tablename, indexname, indexdef from pg_indexes where schemaname='public' order by 1,2"):
    indices[t].append(i)
secuencias = q("select sequencename from pg_sequences where schemaname='public'")
conteos = {t: int(q(f'select count(*) from public."{t}"')[0][0]) for t in tablas}
unicos = q("""select conrelid::regclass::text, conname from pg_constraint where contype='u' and connamespace='public'::regnamespace""")
resumen_estructura = dict(tablas=len(tablas), columnas=len(columnas), pk=sum(1 for _ in pks), fk=len({f[4] for f in fks}),
                          indices=sum(len(v) for v in indices.values()), secuencias=len(secuencias), unique=len(unicos))

# ------------------------------------------------------------------ clasificación funcional (modelo institucional)
CLASE = {
    'area_certificacion': ('Catálogo', 'Áreas de certificación', 'Certificación'),
    'tipo_personal_academico': ('Catálogo', 'Tipos de personal académico', 'Certificación'),
    'convocatoria': ('Catálogo', 'Convocatorias y periodos de registro (OBS-027)', 'Certificación'),
    'tipo_convocatoria': ('Catálogo', 'Tipo de convocatoria (habilitación y siglas)', 'Certificación'),
    'certificacion': ('Catálogo', 'Certificaciones (ampliación A-01)', 'Certificación'),
    'articulo_subindice': ('Catálogo', 'Artículos e incisos 13/14', 'Refrendo'),
    'documento': ('Catálogo', 'Tipos de documento', 'Documentos'),
    'estado_documento': ('Catálogo', 'Estados documentales', 'Documentos'),
    'c_estado_solicitud': ('Catálogo', 'Estados de la solicitud', 'Seguimiento'),
    'tipo_comunicacion': ('Catálogo', 'Tipos de medio de contacto', 'Datos personales'),
    'nivel_profesional': ('Catálogo', 'Niveles de estudios', 'Formación'),
    'estudio_profesional': ('Catálogo', 'Títulos profesionales (catálogo autorizado)', 'Formación'),
    'institucion': ('Catálogo', 'Instituciones afiliadas', 'Formación'),
    'sede': ('Catálogo', 'Sedes de institución', 'Formación'),
    'entidad_federativa': ('Catálogo', 'SEPOMEX: entidades', 'Datos personales'),
    'alcaldia_municipio': ('Catálogo', 'SEPOMEX: municipios', 'Datos personales'),
    'colonia': ('Catálogo', 'SEPOMEX: colonias y CP', 'Datos personales'),
    'tipo_dictamen': ('Catálogo', 'Tipos de dictamen', 'Dictaminación (futura)'),
    'persona': ('Transaccional', 'Persona solicitante', 'Datos personales'),
    'domicilio': ('Transaccional', 'Domicilio', 'Datos personales'),
    'comunicacion': ('Transaccional', 'Correo y teléfonos', 'Datos personales'),
    'solicitud': ('Transaccional', 'Solicitud de certificación', 'Certificación'),
    'solicitud_documento': ('Transaccional', 'Documentos de la solicitud', 'Documentos'),
    'pago': ('Transaccional', 'Comprobante de pago', 'Documentos'),
    'persona_estudio_profesional': ('Relacional', 'Estudios de la persona (títulos y cédulas)', 'Formación'),
    'estado_solicitud': ('Trazabilidad', 'Eventos de la solicitud', 'Seguimiento'),
    'estado_solicitud_documento': ('Trazabilidad', 'Eventos documentales', 'Documentos'),
    'historico_certificado': ('Histórica', 'Histórico institucional de certificados', 'Refrendo'),
    'usuario': ('Seguridad', 'Cuenta de acceso', 'Acceso'),
    'rol': ('Seguridad', 'Roles', 'Acceso'),
    'privilegio': ('Seguridad', 'Privilegios', 'Acceso'),
    'rol_privilegio': ('Seguridad', 'Privilegios por rol', 'Acceso'),
    'evaluacion': ('Reservada', 'Evaluación (módulo de Coordinación)', 'Evaluación (futura)'),
    'dictamen': ('Reservada', 'Dictámenes', 'Dictaminación (futura)'),
    'acta': ('Reservada', 'Actas', 'Dictaminación (futura)'),
    'certificado': ('Reservada', 'Certificados emitidos', 'Emisión (futura)'),
    'refrendo_certificado': ('Reservada', 'Refrendos de certificados emitidos', 'Emisión (futura)'),
}

# ------------------------------------------------------------------ análisis estático del código
FUENTES = []
for base in ['app', 'config', 'routes', 'resources/views', 'resources/js']:
    for raiz, _, archivos in os.walk(os.path.join(REPO, base)):
        for a in archivos:
            if a.endswith(('.php', '.vue', '.js')) and not re.search(r'\.(bak|respaldo|antes_)', a):
                FUENTES.append(os.path.join(raiz, a))
contenido = {f: open(f, encoding='utf-8', errors='ignore').read().splitlines() for f in FUENTES}
rel = lambda f: os.path.relpath(f, REPO)
es_modelo = lambda f: '/app/Models/Pdm/' in f
# Comandos de consola (anfeca:catalogos, anfeca:laboratorio, altas de coordinación): administración o laboratorio; en
# 8090 está prohibido ejecutarlos, por lo que su escritura NO cuenta como uso del módulo solicitante.
es_consola = lambda f: '/app/Console/' in f


def usos(nombre):
    lecturas, escrituras, modelos = [], [], []
    patron = re.compile(r'\b' + re.escape(nombre) + r'\b')
    for f, lineas in contenido.items():
        for i, l in enumerate(lineas, 1):
            if not patron.search(l):
                continue
            ref = f'{rel(f)}:{i}'
            if es_modelo(f) or es_consola(f):
                modelos.append(ref)
            elif re.search(r"['\"]" + re.escape(nombre) + r"['\"]\s*=>", l) and not re.search(r'(select|as |where|orderBy|pluck|value\()', l):
                escrituras.append(ref)
            else:
                lecturas.append(ref)
    return lecturas, escrituras, modelos


filas_col = []
por_tabla = collections.defaultdict(lambda: collections.Counter())
for t, c, tipo, largo, nulo, defecto, pos in columnas:
    lect, escr, mod = usos(c)
    es_pk = c in pks.get(t, [])
    fk = [f'{f[2]}.{f[3]}' for f in fks if f[0] == t and f[1] == c]
    clase_tabla = CLASE.get(t, ('Sin clasificar', '', ''))[0]
    if escr and lect:
        uso = 'Lectura y escritura'
    elif escr:
        uso = 'Escritura'
    elif lect:
        uso = 'Lectura'
    elif mod:
        uso = 'Solo en modelo Eloquent o comando de consola'
    elif clase_tabla == 'Reservada':
        uso = 'Reservada (módulo posterior)'
    else:
        uso = 'No utilizada'
    utilizada = uso in ('Lectura y escritura', 'Escritura', 'Lectura')
    por_tabla[t]['total'] += 1
    por_tabla[t]['utilizadas'] += utilizada
    por_tabla[t]['lectura'] += bool(lect)
    por_tabla[t]['escritura'] += bool(escr)
    por_tabla[t]['reservadas'] += uso.startswith('Reservada')
    filas_col.append([t, c, tipo, largo, nulo, defecto[:60], 'PK' if es_pk else '', ', '.join(fk), uso,
                      len(lect), len(escr), '; '.join((escr + lect)[:4]), '' if utilizada else
                      ('Tabla reservada para Coordinación/dictaminación/emisión' if clase_tabla == 'Reservada' else
                       'Sin referencia en el código del módulo solicitante')])

filas_tabla = []
for t in tablas:
    clase, finalidad, etapa = CLASE.get(t, ('Sin clasificar', '', ''))
    pt = por_tabla[t]
    # Uso de la TABLA: referencias de Query Builder o SQL (no la palabra suelta, que aparece en textos de pantalla).
    patron_t = re.compile(r"(table|join|leftJoin|from|exists|whereExists)\(\s*['\"]" + t + r"( as \w+)?['\"]|\b(from|join|into|update)\s+(public\.)?" + t + r"\b", re.I)
    refs_t = [f'{rel(f)}:{i}' for f, ls in contenido.items() if not es_modelo(f) and not es_consola(f) for i, l in enumerate(ls, 1) if patron_t.search(l)]
    lect_t, escr_t = refs_t, []
    if pt['escritura']:
        estado = 'Lectura y escritura'
    elif refs_t or pt['lectura']:
        estado = 'Lectura'
    else:
        estado = 'Reservada' if clase == 'Reservada' else 'No utilizada'
    filas_tabla.append([t, clase, finalidad, etapa, pt['total'], ', '.join(pks.get(t, [])),
                        len({f[4] for f in fks if f[0] == t}), len(indices.get(t, [])), conteos[t], estado,
                        pt['utilizadas'], round(100 * pt['utilizadas'] / pt['total'], 1) if pt['total'] else 0,
                        '; '.join(sorted({r.split(':')[0] for r in lect_t + escr_t})[:5])])

# ------------------------------------------------------------------ integridad (solo lectura)
INTEGRIDAD = [
    ('Personas sin usuario', "select count(*) from persona p where not exists (select 1 from usuario u where u.usua_id_persona = p.pers_id_persona)"),
    ('Usuarios sin persona', "select count(*) from usuario u where not exists (select 1 from persona p where p.pers_id_persona = u.usua_id_persona)"),
    ('Personas con más de un usuario', "select count(*) from (select usua_id_persona from usuario group by 1 having count(*) > 1) x"),
    ('CURP duplicadas en persona', "select count(*) from (select upper(btrim(pers_curp)) from persona group by 1 having count(*) > 1) x"),
    ('Solicitudes sin convocatoria', "select count(*) from solicitud where soli_id_convocatoria is null"),
    ('Solicitudes con folio distinto del id', "select count(*) from solicitud where soli_folio_solicitud <> soli_id_solicitud"),
    ('Solicitudes sin evento «Borrador»', "select count(*) from solicitud s where not exists (select 1 from estado_solicitud e where e.esso_id_solicitud = s.soli_id_solicitud and e.esso_siglas = 'BO')"),
    ('Solicitudes enviadas sin compromiso', "select count(*) from solicitud s where exists (select 1 from estado_solicitud e where e.esso_id_solicitud = s.soli_id_solicitud and e.esso_siglas='EN') and not exists (select 1 from estado_solicitud e where e.esso_id_solicitud = s.soli_id_solicitud and e.esso_siglas='CA')"),
    ('Solicitudes enviadas sin documentos', "select count(*) from solicitud s where exists (select 1 from estado_solicitud e where e.esso_id_solicitud = s.soli_id_solicitud and e.esso_siglas='EN') and not exists (select 1 from solicitud_documento d where d.socu_id_solicitud = s.soli_id_solicitud)"),
    ('Personas con más de un borrador', "select count(*) from (select soli_id_persona from solicitud s where not exists (select 1 from estado_solicitud e where e.esso_id_solicitud = s.soli_id_solicitud and e.esso_siglas='EN') group by 1 having count(*) > 1) x"),
    ('Refrendos con certificado inexistente en el histórico', "select count(*) from solicitud s where coalesce(btrim(s.soli_numero_certificado),'') <> '' and not exists (select 1 from historico_certificado h where h.hice_folio_certificado = s.soli_numero_certificado)"),
    ('Refrendos duplicados del mismo certificado', "select count(*) from (select soli_numero_certificado from solicitud where coalesce(btrim(soli_numero_certificado),'') <> '' group by 1 having count(*) > 1) x"),
    ('Artículo 13/14 marcado sin inciso', "select count(*) from solicitud where (soli_art13 or soli_art14) and soli_id_articulo is null"),
    ('Link (sodo_url) en documentos de refrendo', "select count(*) from solicitud_documento d join solicitud s on s.soli_id_solicitud = d.socu_id_solicitud where coalesce(btrim(s.soli_numero_certificado),'') <> '' and d.sodo_url is not null"),
    ('Documentos sin estado inicial', "select count(*) from solicitud_documento d where not exists (select 1 from estado_solicitud_documento e where e.esdo_id_documentacion = d.socu_id_documentacion)"),
    ('Documentos repetidos por tipo en una solicitud', "select count(*) from (select socu_id_solicitud, socu_id_documento from solicitud_documento group by 1,2 having count(*) > 1) x"),
    ('Pagos sin solicitud', "select count(*) from pago p where not exists (select 1 from solicitud s where s.soli_id_solicitud = p.pago_id_solicitud)"),
    ('Estudios de persona sin archivo de título', "select count(*) from persona_estudio_profesional where coalesce(btrim(pees_url_titulo),'') = ''"),
    ('Domicilios por persona > 1', "select count(*) from (select domi_id_persona from domicilio group by 1 having count(*) > 1) x"),
    ('Histórico: filas', "select count(*) from historico_certificado"),
    ('Histórico: CURP nulas', "select count(*) from historico_certificado where hice_curp is null"),
    ('Histórico: hice_tipo fuera de Certificación/Refrendo', "select count(*) from historico_certificado where hice_tipo not in ('Certificación','Refrendo')"),
    ('Convocatorias con inicio posterior al cierre', "select count(*) from convocatoria where conv_fecha_inicio_registro > conv_fecha_fin_registro"),
    ('Instituciones con afiliación duplicada', "select count(*) from (select inst_numero_afiliacion from institucion where inst_numero_afiliacion is not null group by 1 having count(*) > 1) x"),
]
integridad = []
for nombre, consulta in INTEGRIDAD:
    try:
        valor = q(consulta)[0][0]
    except SystemExit as e:
        valor = 'error: ' + str(e)[:80]
    integridad.append([nombre, valor, consulta])

# ------------------------------------------------------------------ rendimiento (EXPLAIN sin ANALYZE en la base indicada)
EXPLAINS = [
    ('Convocatorias (OBS-027)', "select * from convocatoria c left join tipo_convocatoria t on t.tico_id_tipo_convocatoria = c.conv_id_tipo_convocatoria left join certificacion ce on ce.certi_id_certificacion = c.conv_id_certificacion"),
    ('Histórico por folio', "select * from historico_certificado where hice_folio_certificado = '0001834'"),
    ('Histórico por CURP (vinculación)', "select hice_folio_certificado from historico_certificado where upper(btrim(hice_curp)) = 'XXXX000000HXXXXX00'"),
    ('Institución por afiliación', "select * from institucion where inst_numero_afiliacion = '0704058'"),
    ('Colonias por código postal', "select * from colonia where colo_codigo_postal = '04510'"),
    ('Estudios profesionales por nivel', "select * from estudio_profesional where espr_id_nivel_profesional = 1 and espr_estado = 'ACT'"),
    ('Eventos de una solicitud', "select * from estado_solicitud where esso_id_solicitud = 1"),
]
rendimiento = []
for nombre, consulta in EXPLAINS:
    try:
        plan = ' | '.join(x[0] for x in q('explain ' + consulta))
    except SystemExit as e:
        plan = 'no aplicable: ' + str(e).strip().splitlines()[-1][:120]
    rendimiento.append([nombre, consulta, plan[:900], 'Seq Scan' in plan])

# ------------------------------------------------------------------ indicadores
total_t = len(tablas)
usadas_t = [f for f in filas_tabla if f[9] not in ('No utilizada', 'Reservada')]
usadas_t_sol = [f for f in usadas_t if f[1] != 'Reservada']
total_c = len(filas_col)
usadas_c = [f for f in filas_col if f[8] in ('Lectura y escritura', 'Escritura', 'Lectura')]
reservadas_t = [f for f in filas_tabla if f[1] == 'Reservada']
cols_solicitante = [f for f in filas_col if CLASE.get(f[0], ('',))[0] != 'Reservada']
usadas_sol = [f for f in cols_solicitante if f[8] in ('Lectura y escritura', 'Escritura', 'Lectura')]
indicadores = [
    ['Tablas del modelo físico', total_t, 'Número real en pg_tables (esquema public)'],
    ['Tablas utilizadas directamente (lectura o escritura)', len(usadas_t), ''],
    ['Tablas con escritura', sum(1 for f in filas_tabla if 'escritura' in f[9].lower()), ''],
    ['Tablas solo lectura', sum(1 for f in filas_tabla if f[9] == 'Lectura'), ''],
    ['Tablas reservadas para módulos posteriores', len(reservadas_t), 'evaluación, dictamen, acta, certificado, refrendo_certificado'],
    ['Tablas sin utilizar (no reservadas)', sum(1 for f in filas_tabla if f[9] == 'No utilizada'), ''],
    ['A. Aprovechamiento del modelo completo (tablas)', f'{100 * len(usadas_t) / total_t:.1f} %', 'tablas utilizadas / 37'],
    ['Tablas reservadas con alguna referencia (Coordinación existente, sin activar)', len(usadas_t) - len(usadas_t_sol), 'no forman parte del módulo solicitante'],
    ['B. Aprovechamiento del módulo solicitante (tablas)', f'{100 * len(usadas_t_sol) / (total_t - len(reservadas_t)):.1f} %', 'tablas no reservadas utilizadas / (37 − reservadas)'],
    ['C. Previsto para etapas futuras (tablas)', f'{100 * len(reservadas_t) / total_t:.1f} %', 'reservadas / 37'],
    ['Columnas del modelo', total_c, 'information_schema.columns'],
    ['Columnas utilizadas', len(usadas_c), 'referenciadas en lectura o escritura (no solo en modelos Eloquent)'],
    ['Aprovechamiento global de columnas', f'{100 * len(usadas_c) / total_c:.1f} %', 'utilizadas / total'],
    ['Aprovechamiento de columnas del módulo solicitante', f'{100 * len(usadas_sol) / len(cols_solicitante):.1f} %', 'utilizadas / columnas de tablas no reservadas'],
]

# ------------------------------------------------------------------ Excel
AZUL = PatternFill('solid', fgColor='163B61'); BLANCO = Font(color='FFFFFF', bold=True)


def hoja(wb, titulo, encabezados, filas, anchos=None):
    ws = wb.create_sheet(titulo[:31])
    ws.append(encabezados)
    for f in filas:
        ws.append(f)
    for c in ws[1]:
        c.fill = AZUL; c.font = BLANCO; c.alignment = Alignment(wrap_text=True, vertical='center')
    ws.freeze_panes = 'A2'
    for i, w in enumerate(anchos or [22] * len(encabezados), 1):
        ws.column_dimensions[get_column_letter(i)].width = w
    if filas:
        ref = f'A1:{get_column_letter(len(encabezados))}{len(filas) + 1}'
        t = Table(displayName=re.sub(r'\W', '', titulo)[:30] or 'Tabla', ref=ref)
        t.tableStyleInfo = TableStyleInfo(name='TableStyleMedium2', showRowStripes=True)
        ws.add_table(t)
    return ws


wb = Workbook(); wb.remove(wb.active)
ws = hoja(wb, 'Dashboard', ['Indicador', 'Valor', 'Criterio'], indicadores, [52, 16, 70])
ws.cell(row=len(indicadores) + 3, column=1, value=f'Base analizada: {ETIQUETA}. Conteos de filas ilustrativos; ejecute las consultas incluidas en 8090 para cifras institucionales.')
graf = BarChart(); graf.title = 'Columnas utilizadas por tabla (%)'; graf.y_axis.title = '%'
datos_ws = hoja(wb, 'Utilizacion_tablas', ['Tabla', 'Clasificación', 'Finalidad', 'Etapa', 'Columnas', 'PK', 'FK', 'Índices', 'Filas',
               'Estado de utilización', 'Columnas utilizadas', '% columnas', 'Componentes (muestra)'], filas_tabla,
               [28, 14, 38, 20, 10, 30, 6, 8, 9, 20, 12, 10, 70])
graf.add_data(Reference(datos_ws, min_col=12, min_row=1, max_row=len(filas_tabla) + 1), titles_from_data=True)
graf.set_categories(Reference(datos_ws, min_col=1, min_row=2, max_row=len(filas_tabla) + 1))
graf.height, graf.width = 10, 28
ws.add_chart(graf, 'E2')
hoja(wb, 'Utilizacion_columnas', ['Tabla', 'Columna', 'Tipo', 'Longitud', 'NULL', 'Predeterminado', 'PK', 'FK', 'Clasificación de uso',
     'Lecturas', 'Escrituras', 'Evidencia (archivo:línea)', 'Justificación de no utilización'], filas_col,
     [26, 32, 18, 9, 6, 22, 5, 30, 26, 9, 10, 70, 44])
hoja(wb, 'Criterios', ['Criterio', 'Definición'], [
    ['Lectura', 'La columna aparece en consultas, proyecciones, condiciones o vistas del código del módulo.'],
    ['Escritura', "La columna aparece como clave de un arreglo de inserción o actualización ('columna' =>)."],
    ['Solo en modelo Eloquent o comando de consola', 'Solo aparece en app/Models/Pdm (fillable/casts) o en app/Console (comandos de laboratorio/administración que no se ejecutan en 8090): no cuenta como uso del módulo solicitante.'],
    ['Reservada', 'Tabla prevista para Coordinación, dictaminación o emisión de certificados; no forma parte del módulo solicitante.'],
    ['No utilizada', 'Sin referencia en app, config, routes ni resources.'],
    ['SELECT *', 'No se considera uso funcional de una columna (no hay consultas SELECT * en los servicios del solicitante).'],
    ['Limitación', 'Análisis estático por nombre de columna: una referencia indirecta (p. ej. por alias) se revisó manualmente en el informe.'],
], [34, 110])
wb.save(os.path.join(SALIDA, 'ANFECA_MATRIZ_UTILIZACION_BD.xlsx'))

wb = Workbook(); wb.remove(wb.active)
hoja(wb, 'Diccionario', ['Tabla', 'Columna', 'Tipo', 'Longitud/precisión', 'NULL', 'Predeterminado', 'PK', 'FK (destino)', 'Posición'],
     [[t, c, tipo, l, n, d[:80], 'PK' if c in pks.get(t, []) else '', ', '.join(f'{f[2]}.{f[3]}' for f in fks if f[0] == t and f[1] == c), p]
      for t, c, tipo, l, n, d, p in columnas], [26, 32, 22, 12, 6, 40, 5, 34, 8])
hoja(wb, 'Llaves_foraneas', ['Tabla', 'Columna', 'Tabla destino', 'Columna destino', 'Restricción'], fks, [26, 30, 26, 30, 40])
hoja(wb, 'Indices', ['Tabla', 'Índice'], [[t, i] for t in sorted(indices) for i in indices[t]], [28, 50])
hoja(wb, 'Resumen', ['Elemento', 'Cantidad'], [[k, v] for k, v in resumen_estructura.items()], [20, 12])
wb.save(os.path.join(SALIDA, 'ANFECA_DICCIONARIO_DATOS.xlsx'))

wb = Workbook(); wb.remove(wb.active)
hoja(wb, 'Integridad', ['Verificación', 'Resultado', 'Consulta SQL (solo lectura)'], integridad, [52, 12, 120])
hoja(wb, 'Rendimiento', ['Consulta', 'SQL', 'Plan (EXPLAIN)', 'Escaneo secuencial'], rendimiento, [32, 70, 100, 12])
wb.save(os.path.join(SALIDA, 'ANFECA_MATRIZ_INTEGRIDAD.xlsx'))

with open(os.path.join(SALIDA, 'consultas_integridad_solo_lectura.sql'), 'w', encoding='utf-8') as f:
    f.write('-- ANFECA · Consultas de integridad de SOLO LECTURA (sin datos personales: solo conteos).\nBEGIN TRANSACTION READ ONLY;\n')
    for n, c in INTEGRIDAD:
        f.write(f"\\echo '{n}'\n{c};\n")
    f.write('ROLLBACK;\n')

# ------------------------------------------------------------------ diagrama entidad-relación (Graphviz)
colores = {'Catálogo': '#e8f0fa', 'Transaccional': '#fdf0f2', 'Relacional': '#fff7e6', 'Trazabilidad': '#eef7ee',
           'Histórica': '#f3eefa', 'Seguridad': '#f2f2f2', 'Reservada': '#ffffff'}
dot = ['digraph ER {', 'graph [rankdir=LR, fontname="Helvetica", splines=true, nodesep=0.35, ranksep=0.9, label="ANFECA · Modelo físico real (37 tablas)", labelloc=t, fontsize=20];',
       'node [shape=plaintext, fontname="Helvetica", fontsize=9];', 'edge [arrowhead=crow, arrowtail=none, color="#5a6b7c"];']
for t in tablas:
    clase = CLASE.get(t, ('', '', ''))[0]
    cols = [c for c in columnas if c[0] == t]
    filas = ''.join(f'<tr><td align="left" port="{c[1]}">{"🔑 " if c[1] in pks.get(t, []) else ""}{c[1]}</td><td align="left"><font color="#666666">{c[2][:16]}</font></td></tr>' for c in cols)
    dot.append(f'"{t}" [label=<<table border="1" cellborder="0" cellspacing="0" bgcolor="{colores.get(clase, "#ffffff")}"><tr><td colspan="2" bgcolor="#163b61"><font color="white"><b>{t}</b></font></td></tr><tr><td colspan="2"><i>{clase}</i></td></tr>{filas}</table>>];')
for t, c, dt, dc, n in fks:
    dot.append(f'"{dt}":"{dc}" -> "{t}":"{c}";')
dot.append('}')
ruta_dot = os.path.join(SALIDA, 'ANFECA_DIAGRAMA_ER.dot')
open(ruta_dot, 'w', encoding='utf-8').write('\n'.join(dot))
for fmt in ['svg', 'png', 'pdf']:
    subprocess.run(['dot', f'-T{fmt}', ruta_dot, '-o', os.path.join(SALIDA, f'ANFECA_DIAGRAMA_ER.{fmt}')], check=False)

json.dump(dict(base=ETIQUETA, estructura=resumen_estructura, indicadores=indicadores, tablas=filas_tabla, integridad=integridad,
               rendimiento=rendimiento, conteos=conteos), open(os.path.join(SALIDA, 'auditoria_bd.json'), 'w', encoding='utf-8'),
          ensure_ascii=False, indent=1)
print(json.dumps(resumen_estructura), '\n'.join(f'{a}: {b}' for a, b, _ in indicadores), sep='\n')
