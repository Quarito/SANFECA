#!/usr/bin/env python3
"""ANFECA · F17-04 · Inventario ESTÁTICO de operaciones de lectura y escritura sobre las tablas del modelo (solo lectura del código).
Uso: escanear_persistencia.py <raiz_repo> <salida.md> [salida.json]
Detecta DB::table('t') / ->join('t …') / ->from('t …') / SQL en cadenas y clasifica cada sitio (INSERT/UPDATE/DELETE/LECTURA) con las columnas
escritas cuando son literales. Es una herramienta de auditoría (heurística): lo que no se pueda resolver se informa como «dinámico»."""
import json, re, sys, os, collections

raiz, salida = sys.argv[1], sys.argv[2]
salida_json = sys.argv[3] if len(sys.argv) > 3 else None
tablas = set()
with open(os.path.join(raiz, 'database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql'), encoding='utf-8') as f:
    for m in re.finditer(r'CREATE TABLE public\.(\w+)', f.read()):
        tablas.add(m.group(1))
columnas = collections.defaultdict(set)
sql = open(os.path.join(raiz, 'database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql'), encoding='utf-8').read()
for m in re.finditer(r'CREATE TABLE public\.(\w+) \((.*?)\n\);', sql, re.S):
    for l in m.group(2).splitlines():
        l = l.strip().rstrip(',')
        mm = re.match(r'(\w+) ', l)
        if mm:
            columnas[m.group(1)].add(mm.group(1))

pat_tabla = re.compile(r"""(?:DB::table|->table|->from|->join|->leftJoin|->rightJoin|DB::connection\(\)->table)\(\s*['"](\w+)(?:\s+as\s+\w+)?['"]""")
pat_op = re.compile(r'->(insertGetId|insertOrIgnore|insert|updateOrInsert|upsert|update|delete|truncate|increment|decrement)\(')
escrituras = collections.defaultdict(list); lecturas = collections.defaultdict(list)
for dp, _, fs in os.walk(os.path.join(raiz, 'app')):
    for fn in fs:
        if not fn.endswith('.php'):
            continue
        ruta = os.path.join(dp, fn); rel = os.path.relpath(ruta, raiz)
        txt = open(ruta, encoding='utf-8').read()
        for m in pat_tabla.finditer(txt):
            t = m.group(1).lower()
            if t not in tablas:
                continue
            linea = txt.count('\n', 0, m.start()) + 1
            # cadena de la sentencia hasta el primer «;» (máx. 1500 caracteres)
            fin = txt.find(';', m.end()); fin = m.end() + 1500 if fin < 0 else min(fin, m.end() + 1500)
            cadena = txt[m.end():fin]
            op = pat_op.search(cadena)
            if op and not m.group(0).startswith('->join') and not m.group(0).startswith('->leftJoin'):
                cols = sorted(set(re.findall(r"""['"]([a-z]{3,5}_[a-z0-9_]+)['"]\s*=>""", cadena)) & columnas[t]) if op.group(1) != 'delete' else []
                escrituras[t].append({'archivo': rel, 'linea': linea, 'operacion': op.group(1), 'columnas': cols})
            else:
                lecturas[t].append({'archivo': rel, 'linea': linea})
        # SQL en cadenas (DB::statement/DB::insert/DB::update/DB::delete con texto)
        for m in re.finditer(r"""(?i)\b(insert\s+into|update|delete\s+from)\s+(?:public\.)?(\w+)""", txt):
            t = m.group(2).lower()
            if t in tablas and re.search(r"DB::(statement|insert|update|delete|unprepared)", txt[max(0, m.start() - 160):m.start()]):
                escrituras[t].append({'archivo': rel, 'linea': txt.count('\n', 0, m.start()) + 1, 'operacion': 'SQL ' + m.group(1).lower(), 'columnas': []})

modelos = {}
for fn in os.listdir(os.path.join(raiz, 'app/Models/Pdm')):
    if fn.endswith('.php'):
        txt = open(os.path.join(raiz, 'app/Models/Pdm', fn), encoding='utf-8').read()
        m = re.search(r"protected \$table\s*=\s*'(\w+)'", txt)
        if m:
            modelos[m.group(1)] = fn

filas = []
for t in sorted(tablas):
    esc = escrituras.get(t, []); lec = lecturas.get(t, [])
    filas.append({'tabla': t, 'columnas_modelo': len(columnas[t]), 'modelo_eloquent': modelos.get(t), 'escrituras': esc, 'lecturas_n': len(lec), 'archivos_lectura': sorted({x['archivo'] for x in lec})})

with open(salida, 'w', encoding='utf-8') as o:
    o.write('# F17-04 · Inventario de operaciones de lectura y escritura por tabla (escaneo estático de `app/`)\n\n')
    o.write('Generado por `scripts/operacion/auditoria/escanear_persistencia.py` (heurístico, solo lectura del código). Referencia de tablas: modelo físico de 38 tablas. «Columnas» = literales detectados en el sitio de escritura.\n\n')
    o.write('| Tabla | Cols. modelo | Escrituras (sitios) | Operaciones | Archivos que escriben | Lecturas (sitios) | Archivos que leen |\n|---|---|---|---|---|---|---|\n')
    for f in filas:
        ops = sorted({e['operacion'] for e in f['escrituras']}); arch = sorted({e['archivo'].replace('app/', '') for e in f['escrituras']})
        o.write(f"| `{f['tabla']}` | {f['columnas_modelo']} | {len(f['escrituras'])} | {', '.join(ops) or '—'} | {', '.join(arch) or '—'} | {f['lecturas_n']} | {len(f['archivos_lectura'])} |\n")
    o.write('\n## Detalle de escrituras\n\n')
    for f in filas:
        if not f['escrituras']:
            continue
        o.write(f"### `{f['tabla']}`\n\n| Archivo:línea | Operación | Columnas literales |\n|---|---|---|\n")
        for e in sorted(f['escrituras'], key=lambda x: (x['archivo'], x['linea'])):
            o.write(f"| `{e['archivo'].replace('app/', '')}:{e['linea']}` | {e['operacion']} | {', '.join(e['columnas']) or '—'} |\n")
        o.write('\n')
    sin = [f['tabla'] for f in filas if not f['escrituras']]
    o.write('## Tablas sin escritura desde `app/`\n\n' + ', '.join(f'`{t}`' for t in sin) + '\n')
if salida_json:
    json.dump(filas, open(salida_json, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('tablas', len(filas), 'con escritura', sum(1 for f in filas if f['escrituras']))
