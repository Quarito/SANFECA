#!/usr/bin/env python3
"""ANFECA · Fase 17.2 · Bloque G · Matriz de auditoría relacional de las 38 tablas (escaneo ESTÁTICO; solo lectura del código y del modelo físico oficial).
Uso: matriz_38_tablas.py <raiz_repo> <salida.md> [salida.json]

Por cada tabla del modelo vigente reporta: modelo Eloquent, capas que la usan (Controladores / Servicios / Comandos / Políticas-Middleware-Providers / Otros /
scripts operativos / seeders y migraciones), operaciones R/I/U/D detectadas (Query Builder, SQL en cadenas, tablas dinámicas, Eloquent por modelo), relaciones (FK del modelo
físico), presencia de transacciones en los archivos que escriben y las notas CURADAS (riesgos, correcciones de la Fase 17.2, evidencia y pendientes).
Es heurístico: lo no resoluble se informa como «dinámico». No ejecuta SQL ni modifica nada."""
import json, os, re, sys, collections

raiz, salida = sys.argv[1], sys.argv[2]
salida_json = sys.argv[3] if len(sys.argv) > 3 else None
SQL = open(os.path.join(raiz, 'database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql'), encoding='utf-8').read()
tablas = sorted({m.group(1) for m in re.finditer(r'CREATE TABLE public\.(\w+)', SQL)})
fk_sal = collections.defaultdict(set); fk_ent = collections.defaultdict(set)
for m in re.finditer(r'ALTER TABLE ONLY public\.(\w+)\s+ADD CONSTRAINT \w+ FOREIGN KEY \((\w+)\) REFERENCES public\.(\w+)\((\w+)\)', SQL):
    fk_sal[m.group(1)].add(f'{m.group(2)}→{m.group(3)}'); fk_ent[m.group(3)].add(f'{m.group(1)}.{m.group(2)}')

# Modelos Eloquent: clase → tabla
modelo_de = {}; clase_de = {}
for base, ns in (('app/Models', 'App\\Models'), ('app/Models/Pdm', 'App\\Models\\Pdm')):
    d = os.path.join(raiz, base)
    for fn in sorted(os.listdir(d)):
        if not fn.endswith('.php'):
            continue
        txt = open(os.path.join(d, fn), encoding='utf-8').read()
        m = re.search(r"protected \$table\s*=\s*'(\w+)'", txt)
        if m and m.group(1) in tablas:
            modelo_de.setdefault(m.group(1), []).append(f'{ns}\\{fn[:-4]}'); clase_de[fn[:-4]] = m.group(1)

pat_tabla = re.compile(r"""(?:DB::table|->table|->from|->join|->leftJoin|->rightJoin|->crossJoin|DB::connection\(\)->table)\(\s*['"](\w+)(?:\s+as\s+\w+)?['"]""")
pat_op = re.compile(r'->(insertGetId|insertOrIgnore|insert|updateOrInsert|upsert|update|delete|truncate|increment|decrement)\(')
pat_dinamica = re.compile(r"""(?:DB::table|->table|->from)\(\s*\$""")
pat_sql = re.compile(r"""(?i)\b(insert\s+into|update|delete\s+from)\s+(?:public\.)?(\w+)""")
pat_eloq = re.compile(r'\b(' + '|'.join(sorted(clase_de, key=len, reverse=True)) + r')::(create|insert|firstOrCreate|updateOrCreate|upsert|destroy|where|find|findOrFail|query|all|first|firstOrFail)\b')
pat_eloq_w = re.compile(r'\b(' + '|'.join(sorted(clase_de, key=len, reverse=True)) + r')::(create|insert|firstOrCreate|updateOrCreate|upsert|destroy)\b')
pat_tx = re.compile(r'DB::transaction|DB::beginTransaction|->transaction\(')

CAPAS = [('Controladores', 'app/Http/Controllers/'), ('Servicios', 'app/Services/'), ('Comandos', 'app/Console/'), ('Políticas/Middleware/Providers', ('app/Policies/', 'app/Http/Middleware/', 'app/Providers/')),
         ('Modelos', 'app/Models/'), ('Otros app', 'app/')]
def capa(rel):
    for nombre, pref in CAPAS:
        if rel.startswith(pref):
            return nombre
    return 'Otros'

uso = collections.defaultdict(lambda: collections.defaultdict(lambda: {'R': set(), 'I': set(), 'U': set(), 'D': set()}))   # tabla → capa → ops → archivos
transacciones = collections.defaultdict(lambda: [0, 0])   # tabla → [archivos que escriben, con transacción]
dinamicos = collections.defaultdict(list)
detalle_escrituras = collections.defaultdict(list)
mapa = {'insertGetId': 'I', 'insertOrIgnore': 'I', 'insert': 'I', 'updateOrInsert': 'I', 'upsert': 'I', 'update': 'U', 'delete': 'D', 'truncate': 'D', 'increment': 'U', 'decrement': 'U'}
def sqlop(s):
    s = s.lower()
    return 'I' if s.startswith('insert') else 'U' if s.startswith('update') else 'D'

def recorrer(sub, etiqueta=None):
    for dp, _, fs in os.walk(os.path.join(raiz, sub)):
        for fn in fs:
            if not fn.endswith(('.php', '.sh', '.py')) or '/vendor/' in dp:
                continue
            ruta = os.path.join(dp, fn); rel = os.path.relpath(ruta, raiz)
            if rel.startswith('scripts/anfeca_verificacion/'):
                continue   # laboratorio: fixtures y pruebas (no son código operativo)
            txt = open(ruta, encoding='utf-8', errors='replace').read()
            c = etiqueta or capa(rel); tx = bool(pat_tx.search(txt)); escritos = set()
            for m in pat_tabla.finditer(txt):
                t = m.group(1).lower()
                if t not in tablas:
                    continue
                fin = txt.find(';', m.end()); fin = m.end() + 1500 if fin < 0 else min(fin, m.end() + 1500)
                op = pat_op.search(txt[m.end():fin])
                if op and not m.group(0).startswith(('->join', '->leftJoin', '->rightJoin', '->crossJoin')):
                    k = mapa[op.group(1)]; uso[t][c][k].add(rel); escritos.add(t)
                    detalle_escrituras[t].append((rel, txt.count('\n', 0, m.start()) + 1, op.group(1)))
                else:
                    uso[t][c]['R'].add(rel)
            for m in pat_sql.finditer(txt):
                t = m.group(2).lower()
                if t in tablas and re.search(r'DB::(statement|insert|update|delete|unprepared)|psql|EXECUTE|\bsql\b', txt[max(0, m.start() - 200):m.start()], re.I):
                    uso[t][c][sqlop(m.group(1))].add(rel); escritos.add(t)
                    detalle_escrituras[t].append((rel, txt.count('\n', 0, m.start()) + 1, 'SQL ' + m.group(1).lower()))
            if clase_de and rel.startswith('app/') and not rel.startswith('app/Models/'):
                for m in pat_eloq.finditer(txt):
                    t = clase_de[m.group(1)]
                    if m.group(2) in ('create', 'insert', 'firstOrCreate', 'updateOrCreate', 'upsert'):
                        uso[t][c]['I'].add(rel); escritos.add(t); detalle_escrituras[t].append((rel, txt.count('\n', 0, m.start()) + 1, 'Eloquent ' + m.group(2)))
                    elif m.group(2) == 'destroy':
                        uso[t][c]['D'].add(rel); escritos.add(t); detalle_escrituras[t].append((rel, txt.count('\n', 0, m.start()) + 1, 'Eloquent destroy'))
                    else:
                        uso[t][c]['R'].add(rel)
            for m in pat_dinamica.finditer(txt):
                dinamicos[rel].append(txt.count('\n', 0, m.start()) + 1)
            for t in escritos:
                transacciones[t][0] += 1; transacciones[t][1] += 1 if tx else 0

recorrer('app'); recorrer('database/seeders', 'Seeders'); recorrer('database/migrations', 'Migraciones'); recorrer('scripts/operacion', 'Scripts operativos')

# Notas curadas (riesgos / correcciones 17.2 / evidencia / pendientes). Las tablas sin nota usan la genérica.
CAT = {'rol', 'privilegio', 'rol_privilegio', 'organismo_accede_certificacion', 'c_estado_solicitud', 'documento', 'estado_documento', 'nivel_profesional', 'area_certificacion', 'articulo_subindice', 'tipo_convocatoria', 'tipo_comunicacion', 'tipo_dictamen', 'tipo_personal_academico', 'convocatoria'}
NOTAS = {
 'rol': ('Catálogo institucional protegido: 1 solicitante, 2 coordinador, 3 superusuario y **4 admin** (autorizado por el responsable técnico exclusivamente para Administración técnica). Riesgo histórico: altas insertaban roles (admin dev, coordinador_zona_N).', 'Sin inserciones desde la aplicación (el rol admin lo crea la institución; si falta, la activación se niega); lectura únicamente; el control de liberación falla ante cualquier rol NO autorizado (id 5+, duplicados, coordinador_zona_N); alta de regional usa el rol «coordinador».', 'pruebas_f172_rol_admin, pruebas_f17_regionales, pruebas_f172_proteccion_catalogos (P2/P4), anfeca:verificar-liberacion', 'Rol 4 de 8097: conforme a la referencia; conciliar solo roles no autorizados (si existen).'),
 'privilegio': ('Catálogo protegido: privilegios 1 consultar_solicitudes, 2 consultar_expedientes, 3 alcance_nacional y 4 admin_tecnico confirmados; admin_usuarios (5, observado en 8097) pendiente de definición.', 'Solo lectura: Cuenta::tienePrivilegio alimenta la autorización efectiva (denegado por defecto); sin dependencia de admin_usuarios; sin escrituras.', 'pruebas_f172_privilegios (F172P-01…13); anfeca:auditar-catalogos', 'Definir admin_usuarios (propuesta independiente 04).'),
 'rol_privilegio': ('Catálogo protegido: asignaciones confirmadas superusuario→1,2,3, coordinador→1,2, admin→4; la del participante (solicitante) pendiente de definición.', 'Solo lectura (Cuenta::privilegios); sin asignación el acceso administrativo se deniega; el solicitante no depende de ella.', 'pruebas_f172_privilegios; anfeca:verificar-liberacion (FALTANTE / PENDIENTE_DE_DEFINICION)', 'Definir la asignación del solicitante; confirmar asignaciones en 8097 (solo lectura).'),
 'organismo_accede_certificacion': ('Catálogo protegido. 8097 tiene organismos duplicados 4–6 (investigar, no eliminar).', 'Sin escritura; diagnóstico solo lectura de duplicados en la auditoría de catálogos.', 'anfeca:auditar-catalogos', 'Propuesta separada de conciliación de organismos duplicados.'),
 'c_estado_solicitud': ('Catálogo protegido con estados históricos 1–6 en el modelo; H-20 los consolida en JSON.', 'Lectura compatible de estados históricos; no se crean estados; sin escritura.', 'anfeca:catalogos (solo lectura), pruebas H-20', 'Confirmar institucionalmente la equivalencia de estados históricos.'),
 'convocatoria': ('Catálogo protegido; convocatorias ficticias de laboratorio no deben formar parte del código operativo.', 'Excluidas del código operativo (solo laboratorio); sin escritura.', 'escaneo estático (matriz) y verificación de liberación', '—'),
 'usuario': ('Tabla crítica: sin unicidad física en persona/usua_nombre → ambigüedad de acceso; perfiles coexistentes; cuentas admin/coordinador_zona_N históricas.', 'ResolucionIdentificador (identificador local/completo sin ambigüedad ni revelar cuentas), CuentasAdmin::identificadorLibre, coexistencia por persona sin conversión destructiva; cuentas técnicas no gestionables desde la UI.', 'pruebas_f17_acceso, pruebas_f17_admin, pruebas_f17_inicializacion, pruebas_f17_regionales', 'Validar con el caso real del superusuario en 8097 (sin reproducir aquí).'),
 'persona': ('Sin unicidad física de CURP/RFC: riesgo de duplicidad.', 'Altas administrativas reutilizan la persona (CURP+RFC) y rechazan CURP/RFC en conflicto; nunca modifican persona existente.', 'pruebas_f17_inicializacion F17I-29..31b', '—'),
 'comunicacion': ('Correo del titular; se usa para recuperación y diagnóstico.', 'Se inserta solo si el correo no existe para la persona.', 'pruebas_f17_recuperacion', '—'),
 'solicitud': ('Núcleo del trámite; estados administrativos y etapas en JSON (H-20).', 'Sin cambios de esquema; lectura compatible.', 'pruebas_c5_*, pruebas_h20_*', '—'),
 'estado_solicitud': ('Historial de estados BO/EN/CO.', 'Sin cambios; escritura solo desde el flujo del solicitante/coordinación.', 'pruebas_h20_*', '—'),
 'evaluacion': ('Evaluaciones 0–5000; aprobado ≥ 2000; refrendo sin puntuación.', 'Sin cambios.', 'pruebas_f14_evaluaciones', '4 certificados históricos sin evaluación: ver tabla `certificado`.'),
 'certificado': ('CERT_ID_EVALUACION es nulable en el modelo; existen 4 certificados históricos sin evaluación (anonimizados en el informe).', 'No se toca la nulabilidad ni se inventan evaluaciones; el sistema tolera la ausencia de evaluación en lectura.', 'pruebas_f14_*, pruebas_c5_*', 'Documentado como hallazgo histórico; decisión institucional pendiente.'),
 'estudio_profesional': ('Escritura autorizada (registro de títulos profesionales).', 'Conservada tal cual (operación autorizada).', 'pruebas_cedula_profesional', '—'),
 'colonia': ('Escritura autorizada (carga SEPOMEX).', 'Conservada tal cual (operación autorizada).', 'comando de carga SEPOMEX', '—'),
}
GENERICA = ('Sin hallazgos específicos en la Fase 17.2.', 'Sin cambios en la Fase 17.2.', 'Regresión integral (suites 1–7)', '—')

def lista(d, n=4):
    xs = sorted(d)
    if not xs:
        return '—'
    corto = [x.split('/')[-1].replace('.php', '') for x in xs[:n]]
    return ', '.join(corto) + (f' (+{len(xs) - n})' if len(xs) > n else '')

filas = []
for t in tablas:
    u = uso[t]; ops = {k: set().union(*[u[c][k] for c in u]) if u else set() for k in 'RIUD'}
    tx = transacciones[t]
    fila = {
        'tabla': t, 'protegida': t in CAT, 'modelos': modelo_de.get(t, []), 'columnas_clave_fk_salientes': sorted(fk_sal[t]), 'referenciada_por': sorted(fk_ent[t]),
        'capas': {c: {k: sorted(v) for k, v in u[c].items() if v} for c in u},
        'operaciones': {k: len(v) for k, v in ops.items()}, 'archivos_escritura': tx[0], 'archivos_escritura_con_transaccion': tx[1],
        'escrituras': [{'archivo': a, 'linea': l, 'operacion': o} for a, l, o in sorted(set(detalle_escrituras[t]))],
    }
    n = NOTAS.get(t, GENERICA); fila.update({'riesgos': n[0], 'correcciones_17_2': n[1], 'evidencia': n[2], 'pendientes': n[3]})
    filas.append(fila)

with open(salida, 'w', encoding='utf-8') as o:
    o.write('# Fase 17.2 · G · Matriz de auditoría relacional de las 38 tablas\n\n')
    o.write('Generada por `scripts/operacion/auditoria/matriz_38_tablas.py` (escaneo estático de `app/`, `database/seeders`, `database/migrations` y `scripts/operacion`; excluye el laboratorio). '
            'Referencia: modelo físico oficial de 38 tablas. «Protegida» = catálogo institucional de solo lectura para la aplicación. Las operaciones cuentan **archivos** con el uso detectado (Query Builder, SQL en cadenas y Eloquent por modelo).\n\n')
    o.write('| Tabla | Prot. | Modelo(s) | Controladores | Servicios | Comandos | Otros (pol./mw/prov./modelos/app) | R | I | U | D | Escr. con transacción |\n|---|---|---|---|---|---|---|---|---|---|---|---|\n')
    for f in filas:
        c = f['capas']; g = lambda n: lista({a for k in c.get(n, {}).values() for a in k})
        otros = {a for n in ('Políticas/Middleware/Providers', 'Modelos', 'Otros app', 'Otros') for k in c.get(n, {}).values() for a in k}
        o.write(f"| `{f['tabla']}` | {'sí' if f['protegida'] else ''} | {', '.join(m.split(chr(92))[-1] for m in f['modelos']) or '—'} | {g('Controladores')} | {g('Servicios')} | {g('Comandos')} | {lista(otros)} | "
                f"{f['operaciones']['R']} | {f['operaciones']['I']} | {f['operaciones']['U']} | {f['operaciones']['D']} | {f['archivos_escritura_con_transaccion']}/{f['archivos_escritura']} |\n")
    o.write('\n## Relaciones, riesgos, correcciones, evidencia y pendientes\n\n')
    for f in filas:
        o.write(f"### `{f['tabla']}`{' · catálogo protegido' if f['protegida'] else ''}\n\n")
        o.write(f"- **FK salientes:** {', '.join(f['columnas_clave_fk_salientes']) or '—'}\n- **Referenciada por:** {', '.join(f['referenciada_por']) or '—'}\n")
        o.write(f"- **Riesgos:** {f['riesgos']}\n- **Correcciones 17.2:** {f['correcciones_17_2']}\n- **Evidencia:** {f['evidencia']}\n- **Pendientes:** {f['pendientes']}\n")
        if f['escrituras']:
            o.write('- **Sitios de escritura:** ' + '; '.join(f"`{e['archivo']}:{e['linea']}` ({e['operacion']})" for e in f['escrituras'][:12]) + (f" … (+{len(f['escrituras']) - 12})" if len(f['escrituras']) > 12 else '') + '\n')
        o.write('\n')
    prot_esc = [f['tabla'] for f in filas if f['protegida'] and f['escrituras']]
    o.write('## Escrituras a catálogos protegidos detectadas en el código\n\n' + (', '.join(f'`{t}`' for t in prot_esc) if prot_esc else '**Ninguna** en `app/`, seeders, migraciones ni scripts operativos.') + '\n\n')
    o.write('## Consultas con tabla dinámica (no resolubles estáticamente)\n\n')
    if dinamicos:
        for r, ls in sorted(dinamicos.items()):
            o.write(f"- `{r}` líneas {', '.join(map(str, ls[:8]))}\n")
    else:
        o.write('Ninguna.\n')
if salida_json:
    json.dump({'tablas': filas, 'dinamicos': dinamicos}, open(salida_json, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('tablas', len(filas), 'protegidas con escritura:', [f['tabla'] for f in filas if f['protegida'] and f['escrituras']])
