// H-016 · Paridad entre resources/js/utilidades/nombrePropio.js (Vue, al salir del campo) y
// App\Services\Anfeca\NombrePropio (Laravel, antes de guardar). Sin base de datos ni red.
// Uso: PHP_CMD="php" node prueba_h016_normalizacion.mjs <raíz de la aplicación>
import { execFileSync } from 'node:child_process';
import { pathToFileURL } from 'node:url';
import path from 'node:path';

const raiz = path.resolve(process.argv[2] ?? '.');
const { normalizarCaptura, normalizarNombrePropio, PATRON_CAPTURA } = await import(pathToFileURL(path.join(raiz, 'resources/js/utilidades/nombrePropio.js')));

const esperados = [
    ['IngeNIERía En Computación', 'Ingeniería en Computación'],
    ['MAESTRÍA EN ADMINISTRACIÓN', 'Maestría en Administración'],
    ['AVENIDA UNIVERSIDAD', 'Avenida Universidad'],
    ['  licenciatura   en  contaduría  ', 'Licenciatura en Contaduría'],
    ['maestría en administración de las organizaciones', 'Maestría en Administración de las Organizaciones'],
    ['CALLE LA PAZ', 'Calle La Paz'],
    ['CERRADA A', 'Cerrada A'],
    ['calle 5 de mayo', 'Calle 5 de Mayo'],
    ['AV. DE LOS INSURGENTES SUR', 'Av. de los Insurgentes Sur'],
    ['maestría en tic para la educación', 'Maestría en TIC para la Educación'],
    ['DOCTORADO EN CIENCIAS (UNAM)', 'Doctorado en Ciencias (UNAM)'],
    ['especialidad en finanzas ipn', 'Especialidad en Finanzas IPN'],
    ['certificación anfeca', 'Certificación ANFECA'],
    ['SECCIÓN III', 'Sección III'],
    ['ingeniería en sistemas computacionales y electrónica', 'Ingeniería en Sistemas Computacionales y Electrónica'],
    ['NIÑOS HÉROES 123-B', 'Niños Héroes 123-B'],
    ['LINGÜÍSTICA APLICADA', 'Lingüística Aplicada'],
    ['contaduría/administración', 'Contaduría/Administración'],
    ['s.a. de c.v.', 'S.A. de C.V.'],
    ['ingenieria en computacion', 'Ingenieria en Computacion'],   // no inventa acentos
    ["calle o'higgins", "Calle O'Higgins"],
    ['1a. CERRADA DE JUÁREZ', '1a. Cerrada de Juárez'],
    ['maestría en administración de negocios mba', 'Maestría en Administración de Negocios MBA'],
    ['  ', ''],
];
const extra = ['éxito EMPRESARIAL', 'PRIVADA B NÚM. 4', 'De La Cruz y Asociados', 'licenciatura en derecho y ciencias sociales del estado de méxico',
    'calle juárez', 'TI E IA', 'PYMES y emprendimiento', 'Ñandú', 'ÑUÑOA', 'administración de empresas turísticas',
    'colonia el rosario', 'hacia el futuro', 'Ingeniería Industrial — Calidad', 'Calle #12 Int. 4°'];

const corpus = [...esperados.map(([e]) => e), ...extra];
const js = corpus.map(normalizarCaptura);
const php = JSON.parse(execFileSync(process.env.PHP_CMD ?? 'php', ['-r', `
    require $argv[1].'/vendor/autoload.php';
    $c = json_decode(stream_get_contents(STDIN), true);
    echo json_encode(['n' => array_map([App\\Services\\Anfeca\\NombrePropio::class, 'normalizarCaptura'], $c),
        'p' => array_map(fn ($t) => preg_match(App\\Services\\Anfeca\\NombrePropio::PATRON_CAPTURA, $t) === 1, $c),
        'np' => array_map([App\\Services\\Anfeca\\NombrePropio::class, 'normalizar'], ['MARÍA FERNANDA', 'DE LA CRUZ', 'PÉREZ-GARCÍA'])], JSON_UNESCAPED_UNICODE);
`, raiz], { input: JSON.stringify(corpus), encoding: 'utf8' }));

let fallas = 0, total = 0;
const prueba = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log(`${ok ? 'APROBADA' : 'FALLIDA '} ${nombre}${ok ? '' : ' — ' + detalle}`); };
esperados.forEach(([entrada, salida], i) => prueba(`JS «${entrada}» → «${salida}»`, js[i] === salida, js[i]));
esperados.forEach(([entrada, salida], i) => prueba(`PHP «${entrada}» → «${salida}»`, php.n[i] === salida, php.n[i]));
prueba(`PHP y JS producen lo mismo en ${corpus.length} textos`, corpus.every((_, i) => js[i] === php.n[i]),
    corpus.map((t, i) => js[i] !== php.n[i] ? `${t}: JS=${js[i]} PHP=${php.n[i]}` : '').filter(Boolean).join(' | '));
prueba('PATRON_CAPTURA idéntico en PHP y JS', corpus.every((t, i) => PATRON_CAPTURA.test(t) === php.p[i]));
prueba('La normalización es idempotente', js.every(t => normalizarCaptura(t) === t));
prueba('Conserva acentos, diéresis y Ñ', js.join(' ').includes('Lingüística') && js.join(' ').includes('Niños') && js.join(' ').includes('ÑUÑOA') === false && js.includes('Ñuñoa'));
prueba('Rechaza texto sin letras o con símbolos ajenos', !PATRON_CAPTURA.test('12345') && !PATRON_CAPTURA.test('Título <script>') && !PATRON_CAPTURA.test('Maestría @ casa'));
prueba('Nombres propios (OBS-028) sin cambios: «MARÍA FERNANDA» → «María Fernanda»', normalizarNombrePropio('MARÍA FERNANDA') === 'María Fernanda'
    && php.np[0] === 'María Fernanda' && php.np[1] === 'De la Cruz' && php.np[2] === 'Pérez-García');
console.log(`Resultado: ${total - fallas}/${total} verificaciones aprobadas.`);
process.exit(fallas ? 1 : 0);
