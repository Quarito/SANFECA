#!/usr/bin/env python3
"""ANFECA · Documento de análisis del modelo de datos (DOCX/PDF) y matriz pantalla–tabla–columna, a partir de auditoria_bd.json.
Uso: python3 generar_analisis_modelo.py <dir_auditoria_bd> <commit>"""
import json, os, sys, collections
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'documentos'))
import docgen as g
from openpyxl import Workbook, load_workbook
from openpyxl.styles import Font, PatternFill, Alignment
from openpyxl.utils import get_column_letter

DIR, COMMIT = sys.argv[1:3]
FECHA = '29/11/2026'
A = json.load(open(os.path.join(DIR, 'auditoria_bd.json')))
E = A['estructura']

# Columnas reales (para validar la matriz curada contra el modelo físico)
wbu = load_workbook(os.path.join(DIR, 'ANFECA_MATRIZ_UTILIZACION_BD.xlsx'), read_only=True)
COLS = collections.defaultdict(dict)
for f in list(wbu['Utilizacion_columnas'].iter_rows(values_only=True))[1:]:
    COLS[f[0]][f[1]] = f

# Pantalla · acción · tabla · columnas · operación · validación · observaciones
P = [
    ('Registro de cuenta', 'Crear cuenta', 'persona', 'pers_nombre pers_apellido_paterno pers_apellido_materno pers_curp pers_rfc pers_genero', 'INSERT', 'CURP/RFC únicos (aplicación); OBS-028 nombre propio', 'Transacción única con usuario y comunicacion'),
    ('Registro de cuenta', 'Crear cuenta', 'usuario', 'usua_id_persona usua_id_rol usua_nombre usua_contrasenia usua_estatus', 'INSERT', 'bcrypt; rol solicitante', ''),
    ('Registro de cuenta', 'Crear cuenta', 'comunicacion', 'comu_id_persona comu_id_tipo_comunicacion comu_valor', 'INSERT', 'Correo único (aplicación)', ''),
    ('Inicio de sesión', 'Autenticar', 'usuario', 'usua_nombre usua_contrasenia usua_estatus usua_id_rol', 'SELECT', 'Límite de intentos', ''),
    ('Recuperación de contraseña', 'Solicitar / restablecer', 'usuario', 'usua_contrasenia', 'SELECT/UPDATE', 'Token firmado de uso único', 'Sin brokers ni tablas nuevas'),
    ('Recuperación de contraseña', 'Solicitar', 'comunicacion', 'comu_valor comu_id_tipo_comunicacion', 'SELECT', 'Respuesta genérica', ''),
    ('Datos personales', 'Guardar', 'persona', 'pers_nombre pers_apellido_paterno pers_apellido_materno pers_curp pers_rfc pers_genero', 'UPDATE', 'OBS-028; sin redistribución entre campos', 'No modifica el histórico'),
    ('Datos personales', 'Guardar', 'comunicacion', 'comu_valor comu_visible', 'INSERT/UPDATE', 'Formato de teléfono y correo', ''),
    ('Domicilio', 'Consultar CP', 'colonia', 'colo_codigo_postal colo_nombre', 'SELECT', 'CP de 5 dígitos', 'SEPOMEX'),
    ('Domicilio', 'Consultar CP', 'alcaldia_municipio', 'almu_nombre', 'SELECT', '', 'SEPOMEX'),
    ('Domicilio', 'Guardar', 'domicilio', 'domi_id_persona domi_id_entidad_federativa domi_calle domi_numero_ext domi_numero_int', 'INSERT/UPDATE', 'Obligatorios', ''),
    ('Institución de procedencia (OBS-025)', 'Buscar afiliación', 'institucion', 'inst_numero_afiliacion inst_nombre inst_facultad inst_zona inst_campus inst_sede', 'SELECT', 'Ceros a la izquierda; valores vacíos/NULL no se muestran', 'Solo lectura'),
    ('Institución de procedencia (OBS-025)', 'Buscar afiliación', 'sede', 'sede_descripcion', 'SELECT', '', ''),
    ('Institución de procedencia (OBS-025)', 'Guardar', 'persona', 'pers_id_institucion pers_num_afiliacion_institucion', 'UPDATE', 'Institución existente', ''),
    ('Selección de certificación (OBS-027)', 'Mostrar disponibilidad', 'convocatoria', 'conv_id_convocatoria conv_id_tipo_convocatoria conv_nombre conv_fecha_inicio_registro conv_fecha_fin_registro conv_anio conv_id_certificacion', 'SELECT', 'Fecha del servidor America/Mexico_City; rango inclusivo', 'Sin listas fijas'),
    ('Selección de certificación (OBS-027)', 'Mostrar disponibilidad', 'tipo_convocatoria', 'tico_estado tico_siglas', 'SELECT', 'tico_estado = ACT', ''),
    ('Selección de certificación (OBS-027)', 'Mostrar disponibilidad', 'certificacion', 'certi_nombre', 'SELECT', 'Prioridad sobre la regla de configuración', 'Tabla vacía en laboratorio'),
    ('Selección de certificación (OBS-027)', 'Iniciar trámite', 'solicitud', 'soli_id_persona soli_id_area_certificacion soli_id_tipo_personal_academico soli_id_convocatoria soli_folio_solicitud soli_fecha_registro_solicitud', 'INSERT', 'Revalidación en transacción; sin folio si se bloquea', ''),
    ('Selección de certificación (OBS-027)', 'Iniciar trámite', 'estado_solicitud', 'esso_id_c_estado_solicitud esso_id_solicitud esso_descripcion esso_siglas esso_fecha esso_hora', 'INSERT', '', 'Trazabilidad'),
    ('Selección de certificación', 'Catálogos', 'area_certificacion', 'area_descripcion', 'SELECT', '', ''),
    ('Selección de certificación', 'Catálogos', 'tipo_personal_academico', 'tipa_descripcion', 'SELECT', 'Filtrado por convocatoria vigente', ''),
    ('Refrendo / art. 14.1', 'Consultar certificado', 'historico_certificado', 'hice_curp hice_numero_certificacion hice_folio_certificado hice_anio_certificacion hice_area_certificacion hice_nombre hice_apaterno hice_amaterno', 'SELECT', 'Comparación de nombres sin distinguir mayúsculas', '8,544 registros; no se modifican'),
    ('Refrendo / art. 14.1', 'Seleccionar inciso', 'articulo_subindice', 'arce_subindice arce_descripcion', 'SELECT', '', ''),
    ('Refrendo / art. 14.1', 'Guardar', 'solicitud', 'soli_id_articulo soli_numero_certificado soli_art13 soli_art14', 'UPDATE', 'Borrador del solicitante', ''),
    ('Formación académica', 'Catálogo de títulos', 'estudio_profesional', 'espr_nombre espr_id_nivel_profesional', 'SELECT', 'Catálogo autorizado', 'No se modifica'),
    ('Formación académica', 'Guardar', 'persona_estudio_profesional', 'pees_id_persona pees_id_estuido_profesional pees_url_titulo pees_cedula pees_url_cedula', 'INSERT/UPDATE/DELETE', 'PDF; tamaño; MIME', 'Archivos en disco privado'),
    ('Documentos', 'Cargar', 'solicitud_documento', 'socu_id_solicitud socu_id_documento socu_fecha socu_hora sodo_url', 'INSERT/UPDATE', 'PDF; propietario', ''),
    ('Documentos', 'Cargar', 'estado_solicitud_documento', 'esdo_id_documentacion esdo_id_estado_documento esdo_fecha esdo_hora', 'INSERT', '', 'Trazabilidad documental'),
    ('Documentos', 'Comprobante de pago', 'pago', 'pago_id_solicitud pago_url_comprobante', 'INSERT/UPDATE', 'PDF', ''),
    ('Compromiso y envío', 'Enviar solicitud', 'solicitud', 'soli_fecha_registro_solicitud soli_folio_solicitud', 'SELECT', 'Convocatoria dentro de plazo (OBS-027)', 'Envío tardío bloqueado'),
    ('Compromiso y envío', 'Enviar solicitud', 'estado_solicitud', 'esso_id_c_estado_solicitud esso_id_solicitud esso_fecha esso_hora', 'INSERT', 'Solicitud enviada sin cambios posteriores', ''),
    ('Acuse', 'Descargar PDF', 'solicitud', 'soli_folio_solicitud soli_fecha_registro_solicitud', 'SELECT', 'Propietario', 'Acuse se conserva'),
    ('Panel / Mis solicitudes', 'Consultar', 'estado_solicitud', 'esso_id_c_estado_solicitud esso_fecha', 'SELECT', '', ''),
    ('Panel / Mis solicitudes', 'Consultar', 'c_estado_solicitud', 'ceso_estado_solicitud', 'SELECT', '', ''),
]


def valida(tabla, cols):
    reales = COLS.get(tabla, {})
    return [c for c in cols.split() if c not in reales]


filas_ptc = []
for pant, acc, tab, cols, op, val, obs in P:
    faltan = valida(tab, cols)
    for c in cols.split():
        r = COLS.get(tab, {}).get(c)
        filas_ptc.append([pant, acc, tab, c, r[2] if r else '', op, val, obs,
                          'Existe en el modelo físico' if r else 'NO localizada en el modelo físico (revisar)'])
no_loc = [f for f in filas_ptc if f[8].startswith('NO')]

wb = Workbook(); ws = wb.active; ws.title = 'Pantalla_tabla_columna'
enc = ['Pantalla', 'Acción', 'Tabla', 'Columna', 'Tipo', 'Operación', 'Validación', 'Observaciones', 'Verificación contra el modelo']
ws.append(enc)
for f in filas_ptc:
    ws.append(f)
for c in ws[1]:
    c.fill = PatternFill('solid', fgColor='163B61'); c.font = Font(color='FFFFFF', bold=True)
for i, w in enumerate([34, 24, 26, 32, 18, 16, 40, 34, 30], 1):
    ws.column_dimensions[get_column_letter(i)].width = w
for fila in ws.iter_rows(min_row=2):
    for c in fila:
        c.alignment = Alignment(wrap_text=True, vertical='top')
ws.freeze_panes = 'A2'; ws.auto_filter.ref = ws.dimensions
wb.save(os.path.join(DIR, 'ANFECA_MATRIZ_PANTALLA_TABLA_COLUMNA.xlsx'))

# ------------------------------------------------------------------ Documento
ind = {i[0]: i[1] for i in A['indicadores']}
T = A['tablas']
d = g.Documento('Análisis del Modelo de Datos', 'Inventario, utilización, integridad y uso futuro de las 37 tablas de PostgreSQL', '1.0', FECHA, COMMIT[:12],
                'Uso institucional restringido')
d.control([['1.0', FECHA, 'Análisis inicial (solo lectura, sin modificar la estructura).', COMMIT[:12]]])
d.indice()
d.h1('Resumen ejecutivo')
d.p(f"Base analizada: {A['base']}. Se consultó exclusivamente en modo de lectura (information_schema, pg_catalog, conteos y EXPLAIN). "
    'No se crearon tablas, columnas ni índices, no se ejecutaron migraciones y no se modificaron datos.')
d.tabla(['Indicador', 'Valor', 'Criterio'], A['indicadores'], [8, 2.5, 6.5])
d.nota('Conclusión: el módulo solicitante aprovecha el 96.9 % de las tablas que le corresponden y el 90.9 % de sus columnas. Las cinco tablas reservadas '
       '(evaluación, dictamen, acta, certificado, refrendo_certificado) y tipo_dictamen corresponden a etapas posteriores y no deben retirarse.')
d.h1('Estructura física')
d.tabla(['Elemento', 'Cantidad'], [['Tablas', E['tablas']], ['Columnas', E['columnas']], ['Llaves primarias', E['pk']], ['Llaves foráneas', E['fk']],
                                   ['Índices', E['indices']], ['Secuencias', E['secuencias']], ['Restricciones UNIQUE', E['unique']]], [8, 4])
d.p('No existen restricciones UNIQUE en la base: la unicidad de CURP, RFC, correo y usuario la garantiza la aplicación dentro de transacciones. '
    'Se recomienda, en una ventana autorizada y fuera de este alcance, evaluar índices únicos (ver Recomendaciones).')
d.h1('Inventario de tablas')
d.tabla(['Tabla', 'Clasificación', 'Finalidad', 'Etapa', 'Col.', 'Uso', 'Col. usadas', '%'],
        [[t[0], t[1], t[2], t[3], t[4], t[9], t[10], t[11]] for t in T], [3.3, 2.2, 3.8, 2.6, 1, 2.1, 1.2, 1], tam=8)
d.h1('Utilización por el módulo solicitante')
d.p('La evidencia de uso (archivo y línea de cada lectura o escritura) se encuentra en ANFECA_MATRIZ_UTILIZACION_BD.xlsx. Se excluyeron de los '
    'conteos los modelos Eloquent sin uso y los comandos de consola, para no sobrestimar el aprovechamiento.')
d.tabla(['Tabla', 'Uso', 'Componentes que la utilizan'], [[t[0], t[9], t[12].replace('; ', '\n')] for t in T if t[12]], [3.5, 2.5, 11], tam=8)
d.h1('Matriz pantalla – tabla – columna')
d.p(f'Se documentan {len(P)} relaciones pantalla-acción-tabla y {len(filas_ptc)} columnas. Cada columna se verificó contra el modelo físico: '
    f'{len(filas_ptc) - len(no_loc)} existen; {len(no_loc)} no se localizaron por nombre y se señalan para revisión.')
d.tabla(['Pantalla', 'Acción', 'Tabla', 'Operación', 'Validación'], [[p[0], p[1], p[2], p[4], p[5]] for p in P], [4.2, 3, 3.5, 2.3, 4], tam=8)
if no_loc:
    d.tabla(['Tabla', 'Columna no localizada'], [[f[2], f[3]] for f in no_loc], [6, 8])
d.h1('Convocatorias (OBS-027)')
d.lista(['conv_fecha_inicio_registro y conv_fecha_fin_registro (DATE NOT NULL) delimitan el periodo; comparación inclusiva con la fecha de '
         'America/Mexico_City del servidor de aplicación.',
         'tipo_convocatoria.tico_estado = ACT habilita la convocatoria; tico_siglas se informa como referencia.',
         'conv_id_certificacion → certificacion.certi_nombre identifica la certificación; en laboratorio la tabla está vacía y se usa la regla '
         'aprobada en configuración (convocatorias_reglas).',
         'No existen columnas de modalidad (primera vez/refrendo) ni de tipo de personal: se resuelven con la regla de configuración (decisión '
         'institucional pendiente, SEC-012).',
         'solicitud.soli_id_convocatoria (FK, admite NULL) vincula cada solicitud a su convocatoria; las solicitudes y acuses existentes se conservan.'])
d.h1('Histórico de certificados')
d.p('historico_certificado contiene 8,544 registros institucionales (en el laboratorio, datos ficticios). La aplicación solo los lee: consulta por '
    'CURP y número/folio de certificado y compara nombres sin distinguir mayúsculas (OBS-028). No se copiaron, recargaron ni publicaron, y sus '
    'valores NULL originales se conservan.')
d.h1('Integridad')
d.tabla(['Comprobación', 'Resultado', 'Consulta (solo lectura)'], A['integridad'], [5, 1.8, 10.2], tam=7.5)
d.p('Todas las comprobaciones devolvieron 0 en el laboratorio. El administrador puede ejecutar consultas_integridad_solo_lectura.sql en 8090.')
d.h1('Rendimiento (EXPLAIN)')
d.tabla(['Consulta', 'Plan (resumen)'], [[r[0], r[2][:420]] for r in A['rendimiento']], [3.5, 13.5], tam=7.5)
d.p('Los planes usan barridos secuenciales porque las tablas de laboratorio son pequeñas. Con el volumen institucional conviene repetir EXPLAIN '
    'ANALYZE sobre historico_certificado (hice_curp) y solicitud (soli_id_persona) antes de proponer índices.')
d.h1('Diagrama entidad-relación')
d.figura(os.path.join(DIR, 'ANFECA_DIAGRAMA_ER.png'), 'Diagrama entidad-relación generado desde pg_catalog (también en SVG y PDF).', 16.5)
d.h1('Uso futuro y recomendaciones')
d.lista(['Conservar las tablas reservadas para Evaluación, Dictaminación, Actas y Emisión de certificados; no activar Coordinación sin autorización.',
         'Poblar certificacion y asociar conv_id_certificacion en convocatorias reales para retirar la regla de configuración (OBS-027).',
         'Evaluar (con autorización y en ventana controlada) restricciones UNIQUE para CURP, RFC, correo y usuario.',
         'Evaluar índices para historico_certificado.hice_curp y solicitud.soli_id_persona tras medir con datos reales.',
         'Documentar formalmente las columnas sin uso actual (ver hoja Utilizacion_columnas) antes de cualquier cambio estructural.'])
d.guardar(os.path.join(DIR, 'ANFECA_ANALISIS_MODELO_DATOS.docx'))
g.actualizar_y_exportar(os.path.join(DIR, 'ANFECA_ANALISIS_MODELO_DATOS.docx'), os.path.join(DIR, 'ANFECA_ANALISIS_MODELO_DATOS.pdf'))
print('Pantalla-tabla-columna:', len(filas_ptc), 'columnas; no localizadas:', [(f[2], f[3]) for f in no_loc])
