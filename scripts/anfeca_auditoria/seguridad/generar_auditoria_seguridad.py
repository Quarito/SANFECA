#!/usr/bin/env python3
"""ANFECA · Genera la auditoría de seguridad (DOCX, PDF, XLSX) a partir de hallazgos.py y de las evidencias de laboratorio.
Uso: python3 generar_auditoria_seguridad.py <repo> <dir_evidencias> <salida> <commit>"""
import json, os, sys, collections
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'documentos'))
sys.path.insert(0, os.path.dirname(__file__))
import docgen as g
from hallazgos import HALLAZGOS, CONTROLES_VERIFICADOS
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.table import Table, TableStyleInfo
from openpyxl.formatting.rule import CellIsRule

REPO, EVID, SAL, COMMIT = sys.argv[1:5]
os.makedirs(SAL, exist_ok=True)
FECHA = '29/11/2026'
orden = {'Crítico': 0, 'Alto': 1, 'Medio': 2, 'Bajo': 3, 'Informativo': 4}
H = sorted(HALLAZGOS, key=lambda h: (orden[h['severidad']], h['id']))
conteo = collections.Counter(h['severidad'] for h in H)

# --------------------------------------------------------------- inventario de dependencias (SBOM simplificado)
lock = json.load(open(os.path.join(REPO, 'composer.lock')))
paquetes_php = [(p['name'], p['version'], (p.get('license') or [''])[0], 'producción') for p in lock['packages']] + \
               [(p['name'], p['version'], (p.get('license') or [''])[0], 'desarrollo') for p in lock.get('packages-dev', [])]
npm = json.load(open(os.path.join(REPO, 'package-lock.json')))
paquetes_js = [(k.replace('node_modules/', ''), v.get('version', ''), v.get('license', ''), 'desarrollo' if v.get('dev') else 'producción')
               for k, v in npm.get('packages', {}).items() if k]
sbom = {'bomFormat': 'CycloneDX', 'specVersion': '1.5', 'metadata': {'component': {'name': 'ANFECA', 'version': COMMIT}},
        'components': [{'type': 'library', 'name': n, 'version': v, 'licenses': [{'license': {'id': l}}] if l else [],
                        'purl': f'pkg:composer/{n}@{v}', 'scope': 'required' if s == 'producción' else 'optional'} for n, v, l, s in paquetes_php] +
                      [{'type': 'library', 'name': n, 'version': v, 'purl': f'pkg:npm/{n}@{v}', 'scope': 'required' if s == 'producción' else 'optional'}
                       for n, v, l, s in paquetes_js]}
json.dump(sbom, open(os.path.join(SAL, 'ANFECA_SBOM_CycloneDX.json'), 'w'), indent=1)
audit = json.load(open(os.path.join(EVID, 'composer_audit_nodev.json')))
avisos = [(pkg, a.get('cve'), a.get('title', '')[:120], a.get('reportedAt', '')[:10]) for pkg, l in audit.get('advisories', {}).items() for a in l]
npm_audit = json.load(open(os.path.join(EVID, 'npm_audit_todo.json'))).get('metadata', {}).get('vulnerabilities', {})


# --------------------------------------------------------------- Excel
def hoja(wb, titulo, enc, filas, anchos):
    ws = wb.create_sheet(titulo); ws.append(enc)
    for f in filas:
        ws.append(f)
    for c in ws[1]:
        c.fill = PatternFill('solid', fgColor='163B61'); c.font = Font(color='FFFFFF', bold=True); c.alignment = Alignment(wrap_text=True)
    for i, w in enumerate(anchos, 1):
        ws.column_dimensions[get_column_letter(i)].width = w
    for fila in ws.iter_rows(min_row=2):
        for c in fila:
            c.alignment = Alignment(wrap_text=True, vertical='top')
    ws.freeze_panes = 'A2'
    t = Table(displayName=titulo.replace(' ', '')[:30], ref=f'A1:{get_column_letter(len(enc))}{max(2, len(filas) + 1)}')
    t.tableStyleInfo = TableStyleInfo(name='TableStyleMedium2', showRowStripes=True); ws.add_table(t)
    return ws


CAMPOS = ['id', 'nombre', 'severidad', 'confirmacion', 'componente', 'archivo', 'linea', 'evidencia', 'reproduccion', 'impacto', 'probabilidad',
          'referencia', 'cvss', 'recomendacion', 'prioridad', 'esfuerzo', 'bloqueo']
ENC = ['Identificador', 'Nombre', 'Severidad', 'Confirmación', 'Componente', 'Archivo', 'Línea', 'Evidencia sanitizada', 'Reproducción controlada',
       'Impacto', 'Probabilidad', 'OWASP / ASVS / CWE', 'CVSS v3.1', 'Recomendación', 'Prioridad', 'Esfuerzo', 'Bloqueo para producción']
wb = Workbook(); wb.remove(wb.active)
ws = hoja(wb, 'Vulnerabilidades', ENC, [[h[c] for c in CAMPOS] for h in H], [10, 40, 11, 18, 26, 34, 8, 60, 44, 40, 10, 26, 24, 50, 12, 18, 16])
for sev, color in [('Alto', 'F4C7C3'), ('Medio', 'FCE8B2'), ('Bajo', 'D9EAD3'), ('Informativo', 'DDE7F5')]:
    ws.conditional_formatting.add(f'C2:C{len(H) + 1}', CellIsRule(operator='equal', formula=[f'"{sev}"'], fill=PatternFill('solid', fgColor=color)))
hoja(wb, 'Resumen', ['Severidad', 'Hallazgos'], [[s, conteo.get(s, 0)] for s in orden], [16, 12])
hoja(wb, 'Controles verificados', ['Control', 'Evidencia', 'Resultado'], CONTROLES_VERIFICADOS, [36, 90, 22])
hoja(wb, 'Dependencias avisos', ['Paquete', 'CVE', 'Título', 'Publicado'], avisos, [24, 18, 90, 12])
wb.save(os.path.join(SAL, 'ANFECA_MATRIZ_VULNERABILIDADES.xlsx'))

wb = Workbook(); wb.remove(wb.active)
hoja(wb, 'Plan de remediación', ['Hallazgo', 'Severidad', 'Acción recomendada', 'Prioridad', 'Esfuerzo', 'Bloqueo para producción', 'Responsable sugerido',
                                 'Requiere autorización', 'Estado'],
     [[h['id'] + ' ' + h['nombre'], h['severidad'], h['recomendacion'], h['prioridad'], h['esfuerzo'], h['bloqueo'],
       'Infraestructura' if 'Infra' in h['componente'] or 'VirtualHost' in h['componente'] else 'Desarrollo', 'Sí', 'Pendiente'] for h in H],
     [46, 11, 70, 14, 20, 18, 18, 12, 12])
hoja(wb, 'Inventario PHP', ['Paquete', 'Versión', 'Licencia', 'Ámbito'], paquetes_php, [42, 14, 14, 12])
hoja(wb, 'Inventario JavaScript', ['Paquete', 'Versión', 'Licencia', 'Ámbito'], paquetes_js, [48, 14, 14, 12])
wb.save(os.path.join(SAL, 'ANFECA_PLAN_REMEDIACION.xlsx'))

# --------------------------------------------------------------- Informe Word/PDF
d = g.Documento('Auditoría de Seguridad', 'Módulo solicitante · Diagnóstico y recomendaciones (sin correcciones aplicadas)', '1.0', FECHA, COMMIT[:12],
                'Uso institucional restringido')
d.control([['1.0', FECHA, 'Auditoría inicial previa a producción (diagnóstico).', COMMIT[:12]]])
d.indice()
d.h1('Resumen ejecutivo')
d.p(f'Se revisó el módulo solicitante del Sistema de Certificación ANFECA en el commit {COMMIT[:12]} (OBS-001 a OBS-028), en un laboratorio aislado con '
    'datos ficticios. No se realizaron pruebas activas contra el servidor institucional ni se corrigió ningún hallazgo.')
d.tabla(['Severidad', 'Hallazgos'], [[s, conteo.get(s, 0)] for s in orden], [6, 4])
d.nota('Hallazgos críticos: 0. Hallazgo alto: SEC-001 (HTTP sin TLS), configuración institucional pendiente que BLOQUEA la liberación a producción '
       'mientras se procesen datos personales reales. Los hallazgos medios (SEC-002, SEC-003, SEC-004, SEC-008) deben atenderse antes o '
       'inmediatamente después de la liberación según la decisión institucional.', 'FCE8B2')
d.h1('Alcance, metodología y referencias')
d.lista(['Referencias: OWASP Top 10:2021, OWASP ASVS 4.0.3, CWE 4.x, CVSS v3.1; documentación de Laravel 13, PostgreSQL 18, Apache 2.4 y PHP 8.4.',
         'Revisión de código (rutas, middleware, controladores, servicios, vistas Blade, componentes Vue, configuración).',
         'Pruebas funcionales y de seguridad automatizadas de laboratorio (batería integral y pruebas OBS-027/028).',
         'Análisis de dependencias: composer audit (base de datos de avisos de Packagist, consultada el 29/11/2026) y npm audit (registro de npm).',
         'Clasificación: Confirmada, Riesgo potencial, Configuración pendiente, Control no verificable, Falso positivo.',
         'Limitaciones: sin acceso al servidor institucional (Apache, SELinux, firewall, TLS) ni a SMTP institucional; PHP 8.4.27 no disponible en el laboratorio.'])
d.h1('Hallazgos')
for h in H:
    d.h2(f"{h['id']} · {h['nombre']}")
    d.tabla(['Campo', 'Detalle'], [['Severidad', h['severidad']], ['Confirmación', h['confirmacion']], ['Componente', h['componente']],
                                   ['Archivo / línea', f"{h['archivo']} {h['linea']}".strip()], ['Evidencia sanitizada', h['evidencia']],
                                   ['Reproducción controlada', h['reproduccion']], ['Impacto', h['impacto']], ['Probabilidad', h['probabilidad']],
                                   ['Referencia', h['referencia']], ['CVSS', h['cvss']], ['Recomendación', h['recomendacion']],
                                   ['Prioridad / esfuerzo', f"{h['prioridad']} · {h['esfuerzo']}"], ['Bloqueo para producción', h['bloqueo']]], [4.5, 12.5])
d.h1('Controles verificados')
d.tabla(['Control', 'Evidencia', 'Resultado'], CONTROLES_VERIFICADOS, [4.5, 9.5, 3])
d.h1('Autenticación, sesiones y recuperación de contraseña')
d.p('El acceso usa bcrypt, mensaje genérico, límite de intentos, regeneración de sesión y cierre con invalidación. La recuperación de contraseña '
    'no usa brokers: genera un token firmado con APP_KEY, con caducidad de 60 minutos y uso único; responde igual exista o no la cuenta; '
    'limita intentos y no registra el token. Estas propiedades se verificaron en laboratorio (grupo 6: 10/10). El envío por SMTP institucional '
    'NO se verificó: en pruebas los correos se escriben en un archivo de registro.')
d.h1('Autorización, validación de entradas y seguridad documental')
d.p('Todas las rutas del solicitante exigen autenticación, el rol solicitante y datos autorizados. Coordinación responde 403 a un solicitante. '
    'Los documentos se guardan en un disco privado con nombre derivado del identificador, se sirven por controlador tras verificar la propiedad, '
    'con MIME comprobado, nosniff y sin caché. Las solicitudes enviadas no admiten cambios. OBS-027 revalida la convocatoria en el servidor dentro '
    'de la transacción y no consume folios si rechaza el inicio.')
d.h1('Protección de datos personales')
d.lista(['El histórico institucional (8,544 registros) no se copió, exportó ni incluyó en este informe; las evidencias son ficticias.',
         'Riesgos: transmisión por HTTP (SEC-001), enumeración en el registro (SEC-003) y datos en registros de excepciones (SEC-008).',
         'Los respaldos generados por los scripts usan directorios 700 y archivos 600; deben excluirse de repositorios y medios compartidos.',
         'No se encontraron secretos en GitHub (búsqueda de APP_KEY, contraseñas y llaves privadas al construir el paquete).'])
d.h1('Infraestructura')
d.p('Se entrega verificar_seguridad_servidor.sh (solo lectura) para que el administrador autorizado compruebe en el servidor: DocumentRoot en '
    'public, protección de .env, vendor y storage, cabeceras, APP_DEBUG/APP_ENV, permisos, SELinux, puertos y privilegios del rol PostgreSQL '
    '(sin superusuario y con mínimo privilegio). HTTPS es requisito previo a producción.')
d.h1('Dependencias y cadena de suministro')
d.tabla(['Paquete', 'CVE', 'Aviso', 'Publicado'], avisos, [3.5, 3.2, 8.3, 2])
d.p(f'npm audit: {npm_audit}. Inventario completo en ANFECA_PLAN_REMEDIACION.xlsx y ANFECA_SBOM_CycloneDX.json '
    f'({len(paquetes_php)} paquetes PHP y {len(paquetes_js)} de JavaScript). No se ejecutó composer update ni npm audit fix.')
d.h1('Recomendaciones y prioridades')
d.tabla(['Prioridad', 'Hallazgo', 'Acción'], [[h['prioridad'], h['id'], h['recomendacion']] for h in H], [3, 2.5, 11.5])
d.guardar(os.path.join(SAL, 'ANFECA_AUDITORIA_SEGURIDAD.docx'))
g.actualizar_y_exportar(os.path.join(SAL, 'ANFECA_AUDITORIA_SEGURIDAD.docx'), os.path.join(SAL, 'ANFECA_AUDITORIA_SEGURIDAD.pdf'))
print('Seguridad:', dict(conteo))
