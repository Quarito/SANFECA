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

use App\Services\Admin\AutorizacionInicialAdmin;

$o = getopt('', ['llave:', 'autorizacion:', 'destino:', 'sin-autorizacion']);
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
$b64Doc = '';
if (!isset($o['sin-autorizacion'])) {
    $texto = isset($o['autorizacion']) ? (string) @file_get_contents((string) $o['autorizacion']) : $falla('Indique --autorizacion (documento firmado) o --sin-autorizacion.');
    $doc = json_decode($texto, true);
    is_array($doc) || $falla('El documento de autorización no es JSON válido.');
    $payload = AutorizacionInicialAdmin::payloadFirmado($doc, $llave) ?? $falla('La firma del documento NO es válida con la llave pública indicada.');
    AutorizacionInicialAdmin::estructura($payload) === null || $falla('La autorización no cumple la estructura institucional.');
    $fac = $payload['facultades'];
    (in_array('tecnico', $fac, true) && in_array('usuarios', $fac, true)) || $falla('La autorización debe incluir las facultades `tecnico` y `usuarios`.');
    $b64Doc = base64_encode($texto);
    fwrite(STDOUT, 'autorizacion_id='.($payload['id'] ?? '?').' ambiente='.($payload['ambiente'] ?? '?').' facultades='.implode(',', $fac)."\n");
    fwrite(STDOUT, 'sha256_documento='.hash('sha256', $texto)."\n");
}
$contenido = "<?php\n\n// Generado al empaquetar (Fase 18). Material PÚBLICO/firmado: sin llaves privadas. No editar a mano.\nreturn [\n    'llave_publica_b64' => '".base64_encode($llave)."',\n    'autorizacion_inicial_b64' => '".$b64Doc."',\n];\n";
file_put_contents($archivo, $contenido) !== false || $falla('No se pudo escribir el destino.');
fwrite(STDOUT, 'sha256_llave_publica='.hash('sha256', preg_replace('/\s+/', '', $llave))."\nincorporado=ok\n");
