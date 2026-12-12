<?php

/*
| Incorpora, FUERA de Git y en el árbol de staging del paquete, la llave pública institucional y el documento de autorización firmado
| dentro de config/anfeca_institucional.php (Fase 18 · INC-01). Nunca acepta ni escribe la llave privada.
|
| Uso: php incorporar_autorizacion.php --llave=<llave_publica.pem> --autorizacion=<autorizacion.json> --destino=<raiz_del_staging> [--sin-autorizacion]
|
| Verifica ANTES de escribir: la llave es PÚBLICA (rechaza PEM privados), la firma RSA-SHA256 del payload es válida con esa llave y el payload
| trae las facultades `tecnico` y `usuarios`, ambiente/origen y ventana ≤ 24 h. Imprime solo huellas (SHA-256), nunca el contenido.
*/
require_once __DIR__.'/../../../app/Services/Admin/AutorizacionInicialAdmin.php';

require_once __DIR__.'/../../../app/Services/Admin/PoliticaAltaAdmin.php';

require_once __DIR__.'/../../../app/Services/Admin/AutorizacionAltaIndependiente.php';

require_once __DIR__.'/../../../app/Services/Admin/AutorizacionRecuperacionCuenta.php';

use App\Services\Admin\AutorizacionInicialAdmin;
use App\Services\Admin\AutorizacionRecuperacionCuenta;
use App\Services\Admin\PoliticaAltaAdmin;

require_once __DIR__.'/../../../app/Services/Admin/MandatoAdmin.php';
use App\Services\Admin\MandatoAdmin;

$o = getopt('', ['llave:', 'autorizacion:', 'destino:', 'sin-autorizacion', 'produccion', 'politica:', 'recuperacion:', 'mandato:']);
$falla = function (string $m): never {
    fwrite(STDERR, "ERROR: $m\n");
    exit(1);
};
$destino = isset($o['destino']) ? rtrim((string) $o['destino'], '/') : $falla('Indique --destino (raíz del staging).');
$archivo = $destino.'/config/anfeca_institucional.php';
is_file($archivo) || $falla('No existe config/anfeca_institucional.php en el destino.');
$llave = isset($o['llave']) ? (string) @file_get_contents((string) $o['llave']) : $falla('Indique --llave (PEM público).');
if (str_contains($llave, 'PRIVATE KEY')) {
    $falla('El archivo de la llave contiene una llave PRIVADA: no se incorpora. Entregue solo la llave pública.');
}
$res = @openssl_pkey_get_public($llave);
$res !== false || $falla('La llave pública no es válida.');
$esProduccion = isset($o['produccion']);
$archivosRecuperacion = array_values(array_filter((array) ($o['recuperacion'] ?? []), 'is_string'));
if ($esProduccion && isset($o['sin-autorizacion']) && $archivosRecuperacion === [] && !isset($o['mandato'])) {
    $falla('Producción requiere una autorización firmada.');
}
$b64Doc = '';
if (!isset($o['sin-autorizacion'])) {
    $texto = isset($o['autorizacion']) ? (string) @file_get_contents((string) $o['autorizacion']) : $falla('Indique --autorizacion (documento firmado) o --sin-autorizacion.');
    $doc = json_decode($texto, true);
    is_array($doc) || $falla('El documento de autorización no es JSON válido.');
    $payload = AutorizacionInicialAdmin::payloadFirmado($doc, $llave) ?? $falla('La firma del documento NO es válida con la llave pública indicada.');
    AutorizacionInicialAdmin::estructura($payload) === null || $falla('La autorización no cumple la estructura institucional.');
    $hostProduccion = 'certificacion.anfeca.unam.mx';
    $hosts = array_map('strtolower', (array) ($payload['origen']['hosts'] ?? []));
    $pareceProduccion = ($payload['ambiente'] ?? null) === 'produccion' || in_array($hostProduccion, $hosts, true);
    if ($pareceProduccion || $esProduccion) {
        $publica = openssl_pkey_get_details($res)['key'] ?? '';
        $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $publica), true);
        if (!$esProduccion || ($payload['ambiente'] ?? null) !== 'produccion' || $hosts !== [$hostProduccion]
            || ($payload['origen']['puertos'] ?? null) !== [443] || $der === false
            || !hash_equals('8df24ad93273cf5b59830e46d90a194bdb80e1d119dd46a3b5d5fd1239b819ba', hash('sha256', $der))) {
            $falla('La autorización de producción no coincide con el origen, llave o modo de empaquetado institucional.');
        }
    }
    $fac = $payload['facultades'];
    (in_array('tecnico', $fac, true) && in_array('usuarios', $fac, true)) || $falla('La autorización debe incluir las facultades `tecnico` y `usuarios`.');
    $b64Doc = base64_encode($texto);
    fwrite(STDOUT, 'autorizacion_id='.($payload['id'] ?? '?').' ambiente='.($payload['ambiente'] ?? '?').' facultades='.implode(',', $fac)."\n");
    fwrite(STDOUT, 'sha256_documento='.hash('sha256', $texto)."\n");
}
$b64Politica = '';
if (isset($o['politica'])) {
    $texto = @file_get_contents((string) $o['politica'], false, null, 0, 16384);
    $doc = is_string($texto) ? json_decode($texto, true, 16) : null;
    $politica = $esProduccion && is_array($doc)
        ? PoliticaAltaAdmin::verificarPolitica($doc, $llave, PoliticaAltaAdmin::RAIZ, time()) : null;
    $politica !== null || $falla('La política no es válida para el paquete institucional de producción.');
    $b64Politica = base64_encode(json_encode($doc, JSON_THROW_ON_ERROR));
    fwrite(STDOUT, 'sha256_politica='.PoliticaAltaAdmin::huella($politica)."\n");
}
$b64Recuperaciones = '';
if ($archivosRecuperacion !== []) {
    // ANFECA 1.1.1 · Escenario C: autorizaciones INDIVIDUALES de recuperación de cuentas administrativas existentes. Se verifican ANTES de escribir: firma con la raíz, estructura y
    // finalidad exclusiva, vigencia, origen; en producción además la huella DER fijada, el origen exacto y que NO sea material de laboratorio. Solo se imprimen id y huella.
    $publicaRec = openssl_pkey_get_details($res)['key'] ?? '';
    $derRec = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $publicaRec), true);
    if ($esProduccion && ($derRec === false || !hash_equals(PoliticaAltaAdmin::RAIZ, hash('sha256', $derRec)))) {
        $falla('La llave pública no es la raíz institucional original: no se incorporan recuperaciones en un paquete de producción.');
    }
    $lista = []; $ids = [];
    foreach ($archivosRecuperacion as $ruta) {
        $texto = @file_get_contents($ruta, false, null, 0, 16384);
        $doc = is_string($texto) ? json_decode($texto, true, 16) : null;
        $p = is_array($doc) && count($doc) === 2 ? AutorizacionInicialAdmin::payloadFirmado($doc, $llave) : null;
        $p !== null || $falla('La firma de una autorización de recuperación NO es válida con la llave pública indicada.');
        (AutorizacionRecuperacionCuenta::valida($p) && AutorizacionRecuperacionCuenta::vigente($p, time())) || $falla('Una autorización de recuperación no cumple la estructura/finalidad/vigencia institucional.');
        if ($esProduccion && ($p['origen'] !== ['hosts' => [PoliticaAltaAdmin::HOST], 'puertos' => [443]] || ($p['ambiente'] ?? null) !== 'produccion' || str_starts_with((string) $p['id'], 'rcuenta-lab'))) {
            $falla('Una autorización de recuperación no corresponde al origen de producción (o es material de laboratorio).');
        }
        isset($ids[$p['id']]) && $falla('Autorización de recuperación duplicada.');
        $ids[$p['id']] = true; $lista[] = $doc;
        fwrite(STDOUT, 'recuperacion_id='.$p['id'].' usuario_id='.$p['usuario_id'].' vence='.$p['vence'].' sha256_documento='.hash('sha256', $texto)."\n");
    }
    $b64Recuperaciones = base64_encode(json_encode($lista, JSON_THROW_ON_ERROR));
}
$mandatos = [];
foreach ((array) ($o['mandato'] ?? []) as $ruta) {
    $documento = json_decode(file_get_contents($ruta), true, 12, JSON_THROW_ON_ERROR);
    $p = MandatoAdmin::verificar($documento, $llave, $esProduccion);
    if (!$p || $p['desde'] > time() || $p['hasta'] <= time() || isset($mandatos[$p['id']]) || count($mandatos) >= 20) {
        $falla('Mandato inválido, repetido, fuera de vigencia o de otro ambiente.');
    }
    $mandatos[$p['id']] = $documento;
}
if ($esProduccion && $mandatos) {
    $payloads = array_column($mandatos, 'payload');
    $operaciones = array_column($payloads, 'operacion');
    if (count(array_unique(array_column($payloads, 'base'))) !== 1
        || !in_array('alta', $operaciones, true) || !in_array('recuperar', $operaciones, true)
        || hash_file('sha256', $destino.'/database/referencia_institucional/catalogos_referencia.json') !== MandatoAdmin::CATALOGO) {
        $falla('El candidato requiere catálogo ratificado, una sola base, recuperación y segunda alta aprobadas.');
    }
}
$b64Mandatos = $mandatos ? base64_encode(json_encode(array_values($mandatos), JSON_THROW_ON_ERROR)) : '';
$contenido = "<?php\n\n// Generado al empaquetar (Fase 18). Material PÚBLICO/firmado: sin llaves privadas. No editar a mano.\nreturn [\n    'invitaciones_b64' => '".$b64Mandatos."',\n    'llave_publica_b64' => '".base64_encode($llave)."',\n    'autorizacion_inicial_b64' => '".$b64Doc."',\n    'politica_alta_b64' => '".$b64Politica."',\n    'recuperaciones_cuenta_b64' => '".$b64Recuperaciones."',\n];\n";
file_put_contents($archivo, $contenido) !== false || $falla('No se pudo escribir el destino.');
fwrite(STDOUT, 'sha256_llave_publica='.hash('sha256', preg_replace('/\s+/', '', $llave))."\nincorporado=ok\n");
