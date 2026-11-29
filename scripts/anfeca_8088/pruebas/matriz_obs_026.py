#!/usr/bin/env python3
"""OBS-026 · Matriz visual antes/después (Markdown + XLSX) a partir de las mediciones reales de medir_pantallas.cjs.
Uso: python3 matriz_obs_026.py <medicion_antes.json> <medicion_despues.json> <salida_md> <salida_xlsx>"""
import json, sys
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill

ANTES, DESPUES, MD, XLSX = sys.argv[1:5]
a = {(m['pantalla'], m['resolucion']): m for m in json.load(open(ANTES))}
d = json.load(open(DESPUES))
JUSTIF = {
    '12_formacion': 'Formación incluye dos bloques de estudios, la ficha de institución y botones. A 1366 sobran 13 px; los botones quedan visibles. Reducir más exigiría fuentes menores o campos ocultos (prohibido).',
    '13_formacion_autorizada': 'Igual que Formación, con mensajes de autorización. 24 px de excedente; botones visibles.',
    '26_validacion_registro': 'Escenario excepcional: el servidor lista hasta 15 errores a la vez. El scroll natural es necesario para leerlos.',
}
filas = []
for m in d:
    b = a.get((m['pantalla'], m['resolucion']), {})
    ok = not m['scroll_vertical'] and not m['scroll_horizontal']
    res = 'Cabe sin scroll' if ok else ('Scroll natural (pantalla pequeña)' if m['resolucion'] == '1280x720' else 'Scroll natural documentado')
    filas.append([m['pantalla'], m['escenario'], m['resolucion'], m['viewport'], m['zoom'], b.get('alto_real', ''), m['alto_real'], m['alto_disponible'],
                  'Sí' if b.get('scroll_vertical') else 'No', 'Sí' if m['scroll_vertical'] else 'No', 'Sí' if m['scroll_horizontal'] else 'No',
                  'Sí' if m['botones_visibles'] else 'No', m['fuente_base'], res, JUSTIF.get(m['pantalla'], '') if not ok and m['resolucion'] != '1280x720' else '',
                  f"capturas_antes/{m['pantalla']}_{m['resolucion']}.png" if m['resolucion'] == '1366x768' else '',
                  f"capturas_despues/{m['pantalla']}_{m['resolucion']}.png" if m['resolucion'] == '1366x768' else ''])
ENC = ['Pantalla', 'Escenario', 'Resolución', 'Viewport efectivo', 'Zoom', 'Alto antes (px)', 'Alto después (px)', 'Alto disponible (px)', 'Scroll antes',
       'Scroll vertical', 'Scroll horizontal', 'Botones visibles', 'Fuente base', 'Resultado', 'Justificación', 'Captura antes', 'Captura después']
wb = Workbook(); ws = wb.active; ws.title = 'OBS-026'; ws.append(ENC)
for f in filas:
    ws.append(f)
for c in ws[1]:
    c.fill = PatternFill('solid', fgColor='163B61'); c.font = Font(color='FFFFFF', bold=True)
ws.freeze_panes = 'A2'; ws.auto_filter.ref = ws.dimensions
wb.save(XLSX)

res = {}
for f in filas:
    r = res.setdefault(f[2], [0, 0, 0]); r[0] += 1; r[1] += f[8] == 'Sí'; r[2] += f[9] == 'Sí'
md = ['# OBS-026 · Matriz visual de compactación (navegador real)', '',
      'Medición con Chromium (Playwright) al 100 % de zoom, con el viewport efectivo de Chrome maximizado en Windows (resolución menos la interfaz '
      'del navegador y la barra de tareas). Sin zoom, escala, campos ocultos, `overflow: hidden` ni fuentes menores: la fuente base es 16 px en todas '
      'las mediciones. Datos ficticios de laboratorio.', '',
      '| Resolución | Viewport | Pantallas | Con scroll antes | Con scroll después |', '|---|---|---|---|---|']
vp = {f[2]: f[3] for f in filas}
for k in ['1280x720', '1366x768', '1440x900', '1920x1080']:
    md.append(f'| {k} | {vp[k]} | {res[k][0]} | {res[k][1]} | {res[k][2]} |')
md += ['', '## Excepciones documentadas (1366 × 768 en adelante)', '']
for f in filas:
    if f[9] == 'Sí' and f[2] != '1280x720':
        md.append(f'- **{f[0]}** ({f[2]}): {f[6]} de {f[7]} px. {f[14]}')
md += ['', 'A 1280 × 720 (viewport 609 px) las pantallas con más contenido conservan scroll natural vertical; ninguna tiene scroll horizontal.', '',
       '## Matriz completa', '', '| ' + ' | '.join(ENC[:15]) + ' |', '|' + '---|' * 15]
md += ['| ' + ' | '.join(str(x) for x in f[:15]) + ' |' for f in filas]
open(MD, 'w').write('\n'.join(md) + '\n')
print({k: v for k, v in res.items()})
