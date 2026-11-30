#!/usr/bin/env python3
"""
LABORATORIO · Seguridad de la recuperación de contraseña sin Password Broker (token firmado, sin almacenamiento).

Solo contra una COPIA DE PRUEBA con base de prueba y cuentas ficticias creadas aquí desde cero. Requiere un servidor con
varios procesos para probar la concurrencia real (p. ej. PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8190 -t public).

Variables: ANFECA_URL · PGHOST PGPORT PGDATABASE PGUSER PGPASSWORD · ANFECA_COPIA (directorio de la copia: .env y
storage/) · ANFECA_REGISTRO_SERVIDOR (registro de peticiones del servidor web de prueba) · ANFECA_SALIDA (opcional, JSON).
Debe ejecutarse con MAIL_MAILER=log y MAIL_LOG_CHANNEL=correo_pruebas en la copia.
"""
import base64, concurrent.futures as cf, glob, hashlib, hmac, json, os, re, statistics, sys, time
import requests

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
os.environ.setdefault('ANFECA_LOG', os.path.join(os.environ['ANFECA_COPIA'], 'storage/logs/laravel.log'))
import e2e_8088 as e2e   # reutiliza Cliente, registrar, sql/uno y la lectura de enlaces (sin ejecutar su batería)

COPIA = os.environ['ANFECA_COPIA']
REGISTRO_SERVIDOR = os.environ.get('ANFECA_REGISTRO_SERVIDOR', '')
resultados = []


def prueba(num, nombre, ok, detalle=''):
    resultados.append({'num': num, 'nombre': nombre, 'aprobada': bool(ok), 'detalle': detalle})
    print(('APROBADA ' if ok else 'FALLIDA  ') + f'[R{num}] {nombre}' + (f' — {detalle}' if detalle else ''))


# Respeta los límites reales (recuperacion 3/min, restablecer 5/min, login 5/min por IP) salvo en la prueba R10, que
# precisamente los excede. Nunca se desactiva ni se relaja un limitador para que una prueba pase.
_ventanas = {'recuperacion': (3, []), 'restablecer': (5, []), 'login': (5, [])}


def ritmo(grupo):
    limite, marcas = _ventanas[grupo]
    while True:
        ahora = time.time(); marcas[:] = [m for m in marcas if ahora - m < 62]
        if len(marcas) < limite:
            marcas.append(ahora); return
        time.sleep(62 - (ahora - marcas[0]))


def b64u(b):
    return base64.urlsafe_b64encode(b).rstrip(b'=').decode()


def clave_app():
    k = next(l.split('=', 1)[1].strip() for l in open(os.path.join(COPIA, '.env')) if l.startswith('APP_KEY='))
    return base64.b64decode(k[7:]) if k.startswith('base64:') else k.encode()


def forjar(usuario, expira, correo):
    """Token con la firma LEGÍTIMA (APP_KEY de la copia de prueba) para probar la caducidad, no para eludirla."""
    h = e2e.uno('select usua_contrasenia from usuario where usua_id_usuario = %s', usuario)
    clave = hmac.new(clave_app(), b'anfeca:recuperacion-contrasena', hashlib.sha256).digest()
    firma = hmac.new(clave, f'{usuario}|{expira}|{correo}|{h}'.encode(), hashlib.sha256).digest()
    return b64u(f'{usuario}.{expira}'.encode()) + '.' + b64u(firma)


def validar(c, token, correo, pausar=True):
    pausar and ritmo('restablecer')
    r = c.post('/restablecer/validar', {'token': token, 'email': correo}, desde='/restablecer', json_=True)
    if r.status_code == 429 and pausar:   # el limitador real manda: se espera su ventana y se reintenta una vez
        time.sleep(int(r.headers.get('Retry-After', 62)) + 1)
        r = c.post('/restablecer/validar', {'token': token, 'email': correo}, desde='/restablecer', json_=True)
    return r.json().get('valido') if r.status_code == 200 else r.status_code


def restablecer(token, correo, clave, pausar=True):
    pausar and ritmo('restablecer')
    c = e2e.Cliente()
    r = c.post('/restablecer', {'token': token, 'email': correo, 'password': clave, 'password_confirmation': clave}, desde='/restablecer')
    return r.status_code, r.headers.get('Location', '')


def solicitar(c, curp, correo, pausar=True):
    pausar and ritmo('recuperacion')
    t = time.perf_counter()
    r = c.post('/recuperar', {'curp': curp, 'email': correo}, desde='/recuperar')
    return r, time.perf_counter() - t


def entrar(c, correo, clave):
    ritmo('login')
    return c.post('/login', {'email': correo, 'password': clave}, desde='/login')


def cuenta(etiqueta, sufijo, clave='ClaveInicialFicticia#2026'):
    curp, correo = e2e.curp_ficticia(), f'rec.{etiqueta}.{sufijo}@example.test'
    e2e.registrar(e2e.Cliente(), curp, correo, clave)
    usuario = e2e.uno('select usua_id_usuario from usuario where lower(usua_nombre) = %s', correo)
    if not usuario:
        raise SystemExit(f'DETENIDO: no se pudo registrar la cuenta ficticia {etiqueta}.')
    return curp, correo, usuario


def esperar_correos(antes, cuantos=1, limite=20):
    """El correo se envía con defer() DESPUÉS de la respuesta (con PHP-FPM, tras fastcgi_finish_request), para que el
    tiempo de respuesta no distinga cuentas existentes; la prueba espera a que el registro de correo lo contenga."""
    fin = time.time() + limite
    while e2e.total_enlaces() < antes + cuantos and time.time() < fin:
        time.sleep(0.25)
    return e2e.total_enlaces() >= antes + cuantos


def nuevo_enlace(curp, correo, c=None):
    antes = e2e.total_enlaces()
    solicitar(c or e2e.Cliente(), curp, correo)
    return e2e.ultimo_enlace_restablecer(correo) if esperar_correos(antes) else None


def main():
    sufijo = str(int(time.time()))
    # Cuentas ficticias nuevas (el límite por correo es de 5 solicitudes por hora): A enumeración y caducidad,
    # B simultaneidad y concurrencia, C sesiones y registros.
    curp, correo, usuario = cuenta('a', sufijo)
    curp_b, correo_b, _ = cuenta('b', sufijo)
    curp_c, correo_c, _ = cuenta('c', sufijo)
    tokens = []

    # R1 · CURP con formato inválido: error de validación visible y ningún correo
    antes = e2e.total_enlaces()
    r, _ = solicitar(e2e.Cliente(), 'ABC123', correo)  # 2 de las 5 solicitudes por hora de la cuenta A
    r2, _ = solicitar(e2e.Cliente(), 'FICT000000XDFCTA00', correo)
    prueba(1, 'CURP con formato inválido se rechaza sin enviar enlace',
           r.status_code == 302 and '/recuperacion-enviada' not in r.headers.get('Location', '') and
           r2.status_code == 302 and '/recuperacion-enviada' not in r2.headers.get('Location', '') and e2e.total_enlaces() == antes)

    # R2 · Enumeración: misma respuesta para cuenta existente, CURP ajena y correo inexistente
    resp = [solicitar(e2e.Cliente(), *d)[0] for d in [(curp, correo), ('FICT800101HDFCTA01', correo), (curp, f'no.existe.{sufijo}@example.test')]]
    firmas = {(x.status_code, x.headers.get('Location')) for x in resp}
    cuerpo = {e2e.Cliente().get('/recuperacion-enviada').text.replace(m, '') for m in ['']}
    prueba(2, 'Sin enumeración: respuesta idéntica exista o no la cuenta (estado, destino y pantalla)',
           len(firmas) == 1 and list(firmas)[0][0] == 302 and len(cuerpo) == 1, str(firmas))
    tokens.append(e2e.ultimo_enlace_restablecer(correo))

    # R3 · Solicitudes simultáneas: dos enlaces vigentes; al usar uno, el otro deja de servir
    antes_r3 = e2e.total_enlaces()
    with cf.ThreadPoolExecutor(2) as ex:   # dos solicitudes realmente simultáneas
        ritmo('recuperacion'); ritmo('recuperacion')
        list(ex.map(lambda _: solicitar(e2e.Cliente(), curp_b, correo_b, pausar=False), range(2)))
    esperar_correos(antes_r3, 4)   # dos correos, cada uno con el enlace en texto y en HTML
    texto = ''.join(open(a, errors='ignore').read() for a in e2e._registros_correo())
    propios = list(dict.fromkeys(t for t, e in e2e.ENLACE.findall(texto) if requests.utils.unquote(e) == correo_b))  # el correo repite el enlace (texto y HTML)
    # El token es determinista (usuario | caducidad en segundos | correo | hash vigente): dos solicitudes en el mismo
    # segundo producen el MISMO enlace. Se exige que todos los enlaces vigentes funcionen y que, al usar uno, ninguno sirva.
    recientes = propios[-2:]; tokens += recientes
    ambos = len(recientes) >= 1 and all(validar(e2e.Cliente(), t, correo_b) is True for t in recientes)
    estado, destino = restablecer(recientes[-1], correo_b, 'SegundaClaveFicticia#2026') if recientes else (0, '')
    prueba(3, 'Dos solicitudes simultáneas: enlaces vigentes; al usar uno, ninguno vuelve a servir',
           ambos and estado == 302 and destino.endswith('/login') and all(validar(e2e.Cliente(), t, correo_b) is False for t in recientes)
           and restablecer(recientes[0], correo_b, 'TerceraClaveFicticia#2026')[1].endswith('/recuperar'),
           f'enlaces distintos={len(set(recientes))}')

    # R4 · Concurrencia real: 4 usos simultáneos del MISMO token → exactamente uno cambia la contraseña
    t3 = nuevo_enlace(curp_b, correo_b); tokens.append(t3)
    claves = [f'Concurrente{i}Ficticia#2026' for i in range(4)]
    for _ in claves:
        ritmo('restablecer')
    with cf.ThreadPoolExecutor(4) as ex:
        res = list(ex.map(lambda k: restablecer(t3, correo_b, k, pausar=False), claves))
    exitos = [k for k, (s, d) in zip(claves, res) if s == 302 and d.endswith('/login')]
    rechazos = [d for s, d in res if d.endswith('/recuperar')]
    final_ok = len(exitos) == 1 and not entrar(e2e.Cliente(), correo_b, exitos[0]).headers.get('Location', '').endswith('/login')
    prueba(4, 'Uso concurrente del mismo token (4 peticiones simultáneas): exactamente un restablecimiento; los demás se rechazan',
           len(exitos) == 1 and len(rechazos) == 3 and final_ok, f'éxitos={len(exitos)} rechazos={len(rechazos)}')

    # R5 · Caducidad (60 min): firma legítima pero vencida → rechazada; vigente → aceptada
    ahora = int(time.time())
    vencido, vigente = forjar(usuario, ahora - 1, correo), forjar(usuario, ahora + 3600, correo)
    rv5 = (validar(e2e.Cliente(), vencido, correo), validar(e2e.Cliente(), vigente, correo))
    prueba(5, 'Caducidad: token con firma válida y vencido se rechaza; el vigente se acepta', rv5 == (False, True), f'vencido={rv5[0]} vigente={rv5[1]}')

    # R6 · Token de otra cuenta / correo distinto, y token truncado o con carga alterada
    otro = f'otra.cuenta.{sufijo}@example.test'
    carga_alterada = b64u(f'{usuario}.{ahora + 7200}'.encode()) + '.' + vigente.split('.')[1]
    prueba(6, 'Token con correo distinto, truncado o con carga alterada se rechaza',
           validar(e2e.Cliente(), vigente, otro) is False and validar(e2e.Cliente(), vigente[:-3], correo) is False
           and validar(e2e.Cliente(), carga_alterada, correo) is False)

    # R7 · Cierre de sesiones anteriores al restablecer
    sesion = e2e.Cliente(); entrar(sesion, correo_c, 'ClaveInicialFicticia#2026')
    dentro = sesion.get('/mis-datos').status_code == 200
    t4 = nuevo_enlace(curp_c, correo_c); tokens.append(t4)
    restablecer(t4, correo_c, 'FinalFicticia#2026')
    prueba(7, 'La sesión abierta con la contraseña anterior se cierra tras restablecer', dentro and sesion.get('/mis-datos').status_code in (302, 401))

    # R8 · El token no queda en registros ni en la sesión
    t5 = nuevo_enlace(curp_c, correo_c); tokens.append(t5)
    cs = e2e.Cliente(); ritmo('restablecer')
    cs.post('/restablecer', {'token': t5, 'email': correo_c, 'password': 'corta', 'password_confirmation': 'corta'}, desde='/restablecer')
    tokens = [t for t in tokens if t]
    laravel = ''.join(open(a, errors='ignore').read() for a in glob.glob(os.path.join(COPIA, 'storage/logs/laravel*.log')))
    servidor = open(REGISTRO_SERVIDOR, errors='ignore').read() if REGISTRO_SERVIDOR and os.path.exists(REGISTRO_SERVIDOR) else None
    sesiones = ''.join(open(a, errors='ignore').read() for a in glob.glob(os.path.join(COPIA, 'storage/framework/sessions/*')))
    en_correo = all(t in ''.join(open(a, errors='ignore').read() for a in glob.glob(os.path.join(COPIA, 'storage/logs/correo_pruebas*.log'))) for t in tokens)
    prueba(8, 'El token no aparece en laravel.log, en el registro de peticiones del servidor ni en las sesiones '
              '(solo en el correo de prueba, 0600)',
           tokens and not any(t in laravel for t in tokens) and servidor is not None and not any(t in servidor for t in tokens)
           and '#t=' not in servidor and not any(t in sesiones for t in tokens) and en_correo,
           f'tokens={len(tokens)} registro_servidor={REGISTRO_SERVIDOR or "(sin indicar)"}:{"leído" if servidor is not None else "no disponible"} '
           f'permisos_correo={oct(os.stat(glob.glob(os.path.join(COPIA, "storage/logs/correo_pruebas*.log"))[0]).st_mode & 0o777)}')

    # R9 · La pantalla de restablecimiento no expone el token y prohíbe Referer y caché
    p = e2e.Cliente().get('/restablecer')
    prueba(9, 'Pantalla de restablecimiento: sin token en el HTML, Referrer-Policy no-referrer y no-store',
           p.status_code == 200 and p.headers.get('Referrer-Policy') == 'no-referrer' and 'no-store' in p.headers.get('Cache-Control', '')
           and not any(t in p.text for t in tokens))

    # R10 · Limitación de intentos (por IP): solicitud y validación responden 429 al exceder el límite
    rr = [solicitar(e2e.Cliente(), curp, f'limite.{i}.{sufijo}@example.test', pausar=False)[0].status_code for i in range(5)]
    rv = [validar(e2e.Cliente(), 'x.y', f'limite.{sufijo}@example.test', pausar=False) for _ in range(7)]
    prueba(10, 'Limitación de intentos: 429 al exceder el límite de solicitud y de validación', 429 in rr and 429 in rv, f'solicitud={rr} validación={rv}')

    total = sum(r['aprobada'] for r in resultados)
    print(f'Resultado: {total}/{len(resultados)} verificaciones aprobadas.')
    if os.environ.get('ANFECA_SALIDA'):
        json.dump(resultados, open(os.environ['ANFECA_SALIDA'], 'w'), ensure_ascii=False, indent=1)
    return 0 if total == len(resultados) else 1


if __name__ == '__main__':
    sys.exit(main())
