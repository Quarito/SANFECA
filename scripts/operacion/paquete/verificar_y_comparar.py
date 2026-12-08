#!/usr/bin/env python3
"""Verifica un paquete ANFECA (exclusiones y contenido prohibido) y lo COMPARA con el TAR institucional 1.0.7.
Solo lectura. Uso: verificar_y_comparar.py <paquete.tar.gz> <tar_institucional_1.0.7.tar.gz> <directorio_informes>
Salida: INFORME_EXCLUSIONES.md y COMPARACION_CONTRA_1_0_7.md/.tsv; código 0 solo si no hay violaciones."""
import sys, tarfile, hashlib, re, os, json

PROHIBIDO_RUTA = [
    (r'(^|/)\.git(/|$)', 'repositorio .git'), (r'(^|/)node_modules(/|$)', 'node_modules'), (r'(^|/)vendor(/|$)', 'vendor (el TAR institucional 1.0.7 no lo incluye)'),
    (r'^scripts/', 'scripts heredados o de operación (no viajan en el TAR institucional)'), (r'^docs/', 'documentación (se entrega aparte)'), (r'^tests?/', 'pruebas'),
    (r'(^|/)\.env($|\.)', 'archivo .env'), (r'\.sql(\.sha256)?$', 'SQL de referencia'), (r'\.(dump|bak|backup|orig|rej)$', 'volcado/respaldo'), (r'\.log$', 'log'),
    (r'^storage/', 'storage (datos operativos, sesiones, cachés, acuses, JSON)'), (r'(^|/)(etapas|procedencia|auditoria-certificados|transferencias-pendientes|incidencias|confirmaciones|acuses)/', 'evidencia/acuses operativos'),
    (r'^database/(?!\.gitignore$)', 'database distinto de .gitignore (SQL/modelos de referencia)'), (r'^bootstrap/cache/', 'caché de arranque'),
    (r'(^|/)\.DS_Store$|\.swp$|~$', 'residuos de editor'), (r'(^|/)SembrarLaboratorioAnfeca\.php$', 'datos sintéticos de laboratorio'),
    (r'\.(zip|tar|gz|tgz|7z|rar)$', 'archivo comprimido anidado'),
]
SECRETOS = [(re.compile(rb'^\s*APP_KEY\s*=\s*base64:[A-Za-z0-9+/=]{20,}', re.M), 'APP_KEY real'), (re.compile(rb'^\s*(DB|MAIL|REDIS)_PASSWORD\s*=\s*[^\s#]+', re.M), 'contraseña asignada'),
            (re.compile(rb'-----BEGIN (RSA |EC |OPENSSH |)PRIVATE KEY-----'), 'llave privada'), (re.compile(rb'AKIA[0-9A-Z]{16}'), 'clave de acceso AWS')]
EXT_TEXTO = ('.php', '.js', '.json', '.css', '.md', '.txt', '.env', '.yml', '.yaml', '.xml', '.vue', '.blade.php', '.lock', '.htaccess')

def miembros(ruta):
    t = tarfile.open(ruta, 'r:gz'); r = {}
    for m in t.getmembers():
        if m.isfile():
            n = m.name[2:] if m.name.startswith('./') else m.name
            r[n] = (m, t)
    return r

def huella(par):
    m, t = par; h = hashlib.sha256(); f = t.extractfile(m)
    for b in iter(lambda: f.read(1 << 20), b''): h.update(b)
    return h.hexdigest()

def main():
    paq, inst, out = sys.argv[1:4]; os.makedirs(out, exist_ok=True)
    P = miembros(paq); I = miembros(inst); viol = []
    for n in sorted(P):
        for rx, motivo in PROHIBIDO_RUTA:
            if re.search(rx, n): viol.append((n, motivo))
        if n.endswith(EXT_TEXTO) or '.' not in os.path.basename(n):
            m, t = P[n]
            if m.size < 5_000_000:
                datos = t.extractfile(m).read()
                for rx, motivo in SECRETOS:
                    if rx.search(datos): viol.append((n, 'contenido sensible: ' + motivo))
    # comparación
    hp = {n: huella(P[n]) for n in P}; hi = {n: huella(I[n]) for n in I}
    sin_build = lambda d: {k: v for k, v in d.items() if not k.startswith('public/build/')}
    a, b = sin_build(hp), sin_build(hi)
    ident = sorted(k for k in a if k in b and a[k] == b[k]); dist = sorted(k for k in a if k in b and a[k] != b[k])
    nuevos = sorted(k for k in a if k not in b); falta = sorted(k for k in b if k not in a)
    with open(os.path.join(out, 'COMPARACION_CONTRA_1_0_7.tsv'), 'w') as f:
        f.write('estado\truta\n')
        for e, l in (('identico', ident), ('distinto', dist), ('nuevo_en_candidato', nuevos), ('solo_en_1.0.7', falta)): [f.write(f'{e}\t{k}\n') for k in l]
    with open(os.path.join(out, 'COMPARACION_CONTRA_1_0_7.md'), 'w') as f:
        f.write(f"# Comparación del candidato QA contra el TAR institucional 1.0.7\n\nPaquete: `{os.path.basename(paq)}` ({len(P)} archivos) · TAR 1.0.7: `{os.path.basename(inst)}` ({len(I)} archivos). `public/build` se compara aparte (se regenera con Vite).\n\n"
                f"| Resultado | Archivos |\n|---|---:|\n| Idénticos | {len(ident)} |\n| Distintos | {len(dist)} |\n| Nuevos en el candidato | {len(nuevos)} |\n| Solo en el 1.0.7 (no incluidos) | {len(falta)} |\n\n")
        for t, l in (('Distintos', dist), ('Nuevos en el candidato', nuevos), ('Solo en el TAR 1.0.7 (no incluidos en el candidato)', falta)):
            f.write(f"## {t}\n" + ''.join(f'- `{k}`\n' for k in l) + '\n')
        bp = sorted(k for k in hp if k.startswith('public/build/')); bi = sorted(k for k in hi if k.startswith('public/build/'))
        f.write(f"## public/build\nCandidato: {len(bp)} archivos; 1.0.7: {len(bi)} archivos (compilados distintos por construcción; verificar con `verificar_recursos_vite.sh`).\n")
    with open(os.path.join(out, 'INFORME_EXCLUSIONES.md'), 'w') as f:
        f.write("# Informe de exclusiones y verificación de contenido\n\nPatrones prohibidos comprobados sobre cada archivo del paquete y búsqueda de secretos en archivos de texto.\n\n")
        f.write('| Categoría prohibida | Regla |\n|---|---|\n' + ''.join(f'| {m} | `{r}` |\n' for r, m in PROHIBIDO_RUTA))
        f.write(f"\n## Resultado\n- Archivos revisados: {len(P)}\n- Violaciones: **{len(viol)}**\n" + ''.join(f'  - `{n}`: {m}\n' for n, m in viol))
    print(f'archivos={len(P)} idénticos={len(ident)} distintos={len(dist)} nuevos={len(nuevos)} solo_1.0.7={len(falta)} violaciones={len(viol)}')
    for n, m in viol[:20]: print('VIOLACIÓN', n, '·', m)
    return 1 if viol else 0

sys.exit(main())
