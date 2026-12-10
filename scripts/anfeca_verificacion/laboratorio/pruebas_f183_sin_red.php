<?php

declare(strict_types=1);

// Pruebas de componentes con OpenSSL, archivos reales y un doble de PostgreSQL.
// Ejecutar contra el commit base y el candidato. No arranca servicios ni abre sockets.
namespace Illuminate\Support {
    final class Str
    {
        public static function startsWith(string $valor, string $prefijo): bool
        {
            return str_starts_with($valor, $prefijo);
        }
    }
}

namespace Illuminate\Auth { trait Authenticatable {} }
namespace Illuminate\Notifications { trait Notifiable {} }
namespace Illuminate\Contracts\Auth { interface Authenticatable {} }
namespace App\Models\Pdm {
    class Usuario
    {
        public string $rol;
        public int $usua_id_usuario = 100;
        public int $usua_id_persona = 20;
        public int $usua_id_rol = 3;
        public string $usua_estatus = 'ACTIVO';
        public string $usua_nombre = 'qa@lab.invalid';
    }
}
namespace Illuminate\Support\Facades {
    final class DB
    {
        public static string $transaccion = 'aborted';
        public static bool $rolAdmin = true;
        public static array $evaluaciones = [];
        public static function selectOne(string $sql, array $valores = []): object
        {
            return match (true) {
                str_contains($sql, 'pg_get_serial_sequence') => (object) ['s' => 'usuario_seq'],
                str_contains($sql, 'last_value') => (object) ['last_value' => 100, 'is_called' => true],
                str_contains($sql, 'pg_xact_status') => (object) ['e' => self::$transaccion],
                default => (object) [],
            };
        }
        public static function transaction(callable $operacion): mixed { return $operacion(); }
        public static function table(string $tabla): Consulta { return new Consulta($tabla); }
    }
    final class Consulta
    {
        private array $filtros = [];
        public function __construct(private readonly string $tabla) {}
        public function __call(string $metodo, array $parametros): mixed
        {
            if ($metodo === 'where') {
                $this->filtros[$parametros[0]] = end($parametros);
            }

            return match ($metodo) {
                'exists' => $this->tabla !== 'usuario' && $this->tabla !== 'usuario as u'
                    && (($this->filtros['rol_nombre'] ?? '') !== 'admin' || DB::$rolAdmin),
                'value' => null,
                'max' => max([0, ...array_column(DB::$evaluaciones, 'eval_id_evaluacion')]),
                'get', 'lazyById' => array_map(fn (array $row) => (object) ($row + ['id' => $row['eval_id_evaluacion'], 's' => $row['eval_id_solicitud']]), array_filter(
                    DB::$evaluaciones,
                    fn (array $row) => !isset($this->filtros['eval_id_evaluacion']) || $row['eval_id_evaluacion'] >= $this->filtros['eval_id_evaluacion'],
                )),
                'pluck' => new class { public function all(): array { return ['qa@lab.invalid']; } },
                default => $this,
            };
        }
    }
    final class Log
    {
        public static function __callStatic(string $metodo, array $params): void {}
    }
}
namespace App\Services\Coordinacion {
    final class ConsultaSolicitudes {}
}
namespace App\Services\Zonas {
    final class ZonasAnfeca
    {
        public function deInstitucion(?int $institucion): object { return (object) ['etiqueta' => 'Zona de prueba']; }
    }
}

namespace {
    use App\Models\Cuenta;
    use App\Services\Admin\AutorizacionInicialAdmin as Autoriza;
    use App\Services\Admin\AutorizacionTecnica as Tecnica;
    use App\Services\Admin\InicializacionAdmin;
    use App\Services\Anfeca\AlmacenPrivado;
    use App\Services\Coordinacion\EvidenciaEvaluacion;
    use App\Services\Coordinacion\ReportesCoordinacion;
    use App\Services\Coordinacion\XlsxFlujo;
    use Illuminate\Support\Facades\DB;

    $raiz = $argv[1] ?? dirname(__DIR__, 3);
    foreach ([
        'app/Models/Cuenta.php', 'app/Services/Anfeca/AlmacenPrivado.php',
        'app/Services/Admin/AutorizacionInicialAdmin.php', 'app/Services/Admin/AutorizacionTecnica.php',
        'app/Services/Admin/InicializacionAdmin.php', 'app/Services/Coordinacion/ValidadorExcelEvidencia.php',
        'app/Services/Coordinacion/EvidenciaEvaluacion.php', 'app/Services/Coordinacion/ReportesCoordinacion.php',
        'app/Services/Coordinacion/XlsxFlujo.php',
    ] as $ruta) {
        require "$raiz/$ruta";
    }
    $tmp = sys_get_temp_dir().'/anfeca-f183-'.bin2hex(random_bytes(10));
    mkdir($tmp, 0700);
    register_shutdown_function(static function () use ($tmp): void {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $archivo) {
            $archivo->isDir() ? rmdir($archivo->getPathname()) : unlink($archivo->getPathname());
        }
        rmdir($tmp);
    });

    $config = [
        'app.key' => 'solo-fixture-f183',
        'app.url' => 'https://anfeca.lab.invalid',
        'mail.default' => 'array',
        'anfeca_8088.estatus_usuario.ACTIVO' => 'ACTIVO',
        'anfeca_8088.almacen_privado' => $tmp,
    ];
    foreach (['ventana', 'ventanas_previas', 'cierre', 'recuperaciones'] as $nombre) {
        $config['anfeca_admin.inicializacion.marca_'.$nombre] = 'admin_inicializacion/'.$nombre.'.json';
    }
    $reloj = 1796900000;
    function config(string $clave, mixed $defecto = null): mixed { return $GLOBALS['config'][$clave] ?? $defecto; }
    function now(): object
    {
        return new readonly class($GLOBALS['reloj']) {
            public function __construct(private int $fecha) {}
            public function getTimestamp(): int { return $this->fecha; }
            public function toIso8601String(): string { return gmdate('c', $this->fecha); }
            public function format(string $formato): string { return gmdate($formato, $this->fecha); }
        };
    }
    function app(?string $clase = null): object
    {
        if ($clase === AlmacenPrivado::class) {
            return new AlmacenPrivado();
        }
        return new class {
            public function environment(mixed $ambientes = null): bool { return $ambientes !== 'production'; }
            public function bound(string $nombre): bool { return false; }
        };
    }

    $llave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $publica = openssl_pkey_get_details($llave)['key'];
    $config['anfeca_institucional.llave_publica_b64'] = base64_encode($publica);
    $correo = 'qa@lab.invalid';
    $salt = str_repeat('q', 16);
    $payload = [
        'version' => Autoriza::VERSION, 'id' => 'laboratorio-original', 'ambiente' => 'pruebas-lab',
        'origen' => ['hosts' => ['anfeca.lab.invalid'], 'puertos' => [443]], 'ventana_horas' => 24,
        'facultades' => ['tecnico', 'usuarios'],
        'correo_kdf' => ['salt' => base64_encode($salt), 'iteraciones' => 200000, 'hash' => Autoriza::kdf($correo, $salt, 200000)],
    ];
    $firma = static function (array $p) use ($llave): array {
        openssl_sign(Autoriza::canonico($p), $bytes, $llave, OPENSSL_ALGO_SHA256);
        return ['payload' => $p, 'firma' => base64_encode($bytes)];
    };
    $usar = static function (array $p) use ($firma): InicializacionAdmin {
        $GLOBALS['config']['anfeca_institucional.autorizacion_inicial_b64'] = base64_encode(json_encode($firma($p), JSON_THROW_ON_ERROR));
        $servicio = new InicializacionAdmin(new AlmacenPrivado());
        $servicio->registrarPrimeraOperacion();

        return $servicio;
    };
    $almacen = new AlmacenPrivado();
    $ruta = Tecnica::archivoCuenta(100);
    $historico = [
        'tipo' => 'vinculo', 'usuario_id' => 100, 'persona_id' => 20, 'autorizacion' => $firma($payload),
        'vinculado' => now()->toIso8601String(), 'hmac' => Tecnica::hmacVinculo(100, 20, $payload['id'], $payload['facultades']),
    ];
    $probar = static function (string $nombre, callable $caso): void {
        try {
            if (!$caso()) {
                throw new RuntimeException('resultado inesperado');
            }
            echo "PASS $nombre\n";
        } catch (Throwable $e) {
            $GLOBALS['fallos']++;
            echo "FAIL $nombre — {$e->getMessage()}\n";
        }
    };
    $fallos = 0;
    $orig = $usar($payload);
    $almacen->escribir($ruta, $historico);
    $probar('A18-01 secuencia consumida sin testigo ni directiva', fn () => !$orig->estado()['abierta'] && $almacen->existe($ruta));

    // El baseline antiguo pudo mover el archivo. Se restaura una copia limpia para los casos siguientes.
    $almacen->escribir($ruta, $historico);
    $bytesHistoricos = file_get_contents($almacen->ruta($ruta));
    $renovada = array_replace($payload, ['id' => 'laboratorio-renovada']);
    $renovada['recuperacion'] = [
        'proposito' => 'recuperar_activacion_historica', 'autorizacion_original' => $payload['id'],
        'autorizacion_nueva' => $renovada['id'], 'sha256_vinculo' => hash('sha256', $bytesHistoricos),
        'origen' => config('app.url'), 'caduca' => $reloj + 350,
    ];
    $nueva = $usar($renovada);
    $probar('A18-04 A → B → A conserva B y deniega reinstalación', fn () => $usar($payload)->ventana() === null && $nueva->ventana() !== null);
    if (method_exists(Autoriza::class, 'recuperacionCoincide')) {
        $probar('A18-01 aprobación no aplica a bytes cambiados, otro correo, origen o vencimiento', fn () =>
            !Autoriza::recuperacionCoincide($renovada, $payload, str_repeat('0', 64), config('app.url'), $reloj, $correo)
            && !Autoriza::recuperacionCoincide($renovada, $payload, hash('sha256', $bytesHistoricos), config('app.url'), $reloj, 'ajeno@lab.invalid')
            && !Autoriza::recuperacionCoincide($renovada, $payload, hash('sha256', $bytesHistoricos), 'https://otro.lab.invalid', $reloj, $correo)
            && !Autoriza::recuperacionCoincide($renovada, $payload, hash('sha256', $bytesHistoricos), config('app.url'), $reloj + 350, $correo));
        $probar('A18-01 cierre y revocación bloquean la directiva firmada', function () use ($nueva, $correo, $almacen, $ruta, $payload) {
            $almacen->escribir('admin_inicializacion/cierre.json', ['cerrada' => true]);
            $marca = !$nueva->estado($correo)['abierta'] && $almacen->existe($ruta);
            $almacen->eliminar('admin_inicializacion/cierre.json');
            $almacen->escribir(Tecnica::REVOCACIONES, ['autorizaciones' => [$payload['id'] => true]]);
            $revocacion = !$nueva->estado($correo)['abierta'] && $almacen->existe($ruta);
            $almacen->eliminar(Tecnica::REVOCACIONES);

            return $marca && $revocacion;
        });
        $probar('A18-01 vista, identidad y uso único con resguardo exacto', function () use ($nueva, $correo, $almacen, $ruta, $bytesHistoricos) {
            $previa = $nueva->estado(permitirSolicitud: true)['abierta'] && $almacen->existe($ruta);
            $ajena = !$nueva->estado('ajeno@lab.invalid')['abierta'] && $almacen->existe($ruta);
            $autoriza = $nueva->estado($correo)['abierta'] && !$almacen->existe($ruta);
            $resguardos = $almacen->listar('admin_inicializacion/resguardo', 'historico-*.json');
            $identicos = count($resguardos) === 1 && file_get_contents($almacen->ruta($resguardos[0])) === $bytesHistoricos;
            file_put_contents($almacen->ruta($ruta), $bytesHistoricos);

            return $previa && $ajena && $autoriza && $identicos && !$nueva->estado($correo)['abierta'];
        });
        $probar('A18-01 directiva específica sin vínculo ni resguardo no habilita el alta', function () use ($nueva, $correo, $almacen, $ruta) {
            $almacen->eliminar($ruta);
            foreach ($almacen->listar('admin_inicializacion/resguardo', 'historico-*.json') as $archivo) {
                $almacen->eliminar($archivo);
            }

            return !$nueva->estado($correo)['abierta'];
        });
    }
    if (method_exists(InicializacionAdmin::class, 'diagnosticarHistorico')) {
        $almacen->eliminar($ruta);
        $almacen->escribir($ruta, $historico);
        $codigo = bin2hex(random_bytes(32));
        $diag = array_replace($payload, ['id' => 'laboratorio-diagnostico', 'diagnostico_sha256' => hash('sha256', $codigo)]);
        $instalado = $usar($diag);
        $probar('Cierre: navegador emite referencia mínima y acepta solo directiva firmada para el mismo TAR', function () use ($instalado, $diag, $correo, $codigo, $almacen, $ruta, $firma, $usar) {
            if ($instalado->estado()['abierta'] || $instalado->diagnosticarHistorico($correo, str_repeat('0', 64)) !== null) {
                return false;
            }
            $ref = $instalado->diagnosticarHistorico($correo, $codigo);
            if (!is_array($ref) || count($ref) !== 6 || $ref['sha256_vinculo'] !== hash_file('sha256', $almacen->ruta($ruta))) {
                return false;
            }
            $grant = $firma($diag + ['recuperacion' => $ref]);
            $alterado = $grant;
            $alterado['payload']['recuperacion']['sha256_vinculo'] = str_repeat('0', 64);
            if ($instalado->diagnosticarHistorico($correo, $codigo, $alterado) !== null
                || $instalado->diagnosticarHistorico($correo, $codigo, $grant) !== ['recibida' => true]) {
                return false;
            }
            $recargado = $usar($diag);

            return $recargado->estado($correo)['abierta'] && !$almacen->existe($ruta)
                && $recargado->diagnosticarHistorico($correo, $codigo, $grant) === null;
        });
    }
    $almacen->eliminar($ruta);
    $tercera = array_replace($payload, ['id' => 'laboratorio-tercera']);
    $servicio = $usar($tercera);
    $probar('A18-02 instalación de tres roles conserva el bloqueo del alta técnica', function () use ($servicio) {
        DB::$rolAdmin = false;
        try {
            $estado = $servicio->estado();

            return !$estado['abierta'] && $estado['motivo'] === 'rol_admin_no_existe';
        } finally {
            DB::$rolAdmin = true;
        }
    });
    $probar('A18-03 testigo alterado no se toma como aborto', function () use ($servicio, $tercera, $firma, $almacen, $ruta) {
        Tecnica::vincular(100, 20, $firma($tercera), '42');
        $vinculo = $almacen->leer($ruta);
        $vinculo['xid'] = '43';
        $almacen->escribir($ruta, $vinculo);

        return !$servicio->estado()['abierta'] && $almacen->existe($ruta);
    });
    $probar('A18-03 confirmado y desconocido quedan cerrados; aborto se resguarda', function () use ($servicio, $tercera, $firma, $almacen, $ruta) {
        Tecnica::vincular(100, 20, $firma($tercera), '44');
        DB::$transaccion = 'committed';
        $confirmado = !$servicio->estado()['abierta'] && $almacen->existe($ruta);
        DB::$transaccion = '';
        $desconocido = !$servicio->estado()['abierta'] && $almacen->existe($ruta);
        DB::$transaccion = 'aborted';

        return $confirmado && $desconocido && $servicio->estado()['abierta'] && !$almacen->existe($ruta);
    });
    $probar('A18-02 Superusuario con firma válida no adquiere acceso técnico', function () use ($tercera, $firma, $almacen, $ruta) {
        Tecnica::vincular(100, 20, $firma($tercera), '45');
        $cuenta = new Cuenta();
        $cuenta->rol = Cuenta::ROL_COORDINADOR_NACIONAL;
        $ok = !$cuenta->esAdminTecnico();
        $almacen->eliminar($ruta);
        Tecnica::olvidar();

        return $ok;
    });

    $ref = new ReflectionClass(EvidenciaEvaluacion::class);
    $evidencia = $ref->newInstanceWithoutConstructor();
    $ref->getProperty('almacen')->setValue($evidencia, $almacen);
    $dir = 'evaluaciones/solicitud_7/evidencias';
    $libro = '1234';
    $m = ['version' => 1, 'estado' => 'confirmada', 'solicitud' => 7, 'evaluacion' => 2, 'tamano' => 4, 'sha256' => hash('sha256', $libro), 'nombre' => 'prueba.xlsx', 'puntuacion' => 2400];
    DB::$evaluaciones = [['eval_id_evaluacion' => 2, 'eval_id_solicitud' => 7, 'eval_puntuacion' => 2400]];
    $probar('A18-05 frontera ausente no acredita una evaluación numérica', fn () => !$evidencia->situacion(7, true, 2)['concluida']);
    $probar('A18-05 corte se fija antes del primer ID nuevo', function () use ($evidencia, $almacen) {
        $evidencia->fijarCorteAntesDeRegistrar();

        return $almacen->leer('evaluaciones/corte.json')['primera_evaluacion'] === 3;
    });
    $almacen->escribir('evaluaciones/corte.json', ['primera_evaluacion' => 3]);
    $almacen->escribir("$dir/ev_2.json", array_replace($m, ['estado' => 'pendiente']));
    $probar('A18-05 pendiente por debajo del corte prevalece en la lista para indicadores', function () use ($evidencia) {
        if (method_exists($evidencia, 'situacionesNumericas')) {
            return $evidencia->situacionesNumericas()[2]['estado'] === 'pendiente_confirmacion';
        }

        return isset($evidencia->noConcluidas()[2]);
    });
    $almacen->escribir("$dir/ev_2.json", $m);
    file_put_contents($almacen->ruta("$dir/ev_2.xlsx"), $libro);
    $probar('A18-06 estado confirmado, correspondencias y SHA correctos', fn () => $evidencia->situacion(7, true, 2, 2400)['estado'] === 'registrada');
    file_put_contents($almacen->ruta("$dir/ev_2.xlsx"), '4321');
    $probar('A18-06 modificación del Excel con tamaño constante', fn () => !$evidencia->situacion(7, true, 2, 2400)['concluida']);
    file_put_contents($almacen->ruta("$dir/ev_2.xlsx"), $libro);
    foreach (['estado' => 'desconocido', 'solicitud' => 8, 'evaluacion' => 3, 'puntuacion' => 2500] as $campo => $valor) {
        $almacen->escribir("$dir/ev_2.json", array_replace($m, [$campo => $valor]));
        $probar("A18-06 metadato alterado ($campo)", fn () => !$evidencia->situacion(7, true, 2, 2400)['concluida']);
    }
    $probar('A18-07 contexto recibe el total de filas efectivamente escritas', function () use ($tmp) {
        $destino = "$tmp/reporte.xlsx";
        $filas = (static function () { yield ['001']; yield ['=1+1']; })();
        $n = XlsxFlujo::escribir($destino, 'Evaluaciones', static fn (int $total) => [['Total de registros exportados', (string) $total]], ['Folio'], $filas);
        $zip = new ZipArchive();
        $zip->open($destino);
        $datos = $zip->getFromName('xl/worksheets/sheet1.xml');
        $contexto = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();

        return $n === 2 && str_contains($datos, 'autoFilter ref="A1:A3"') && !str_contains($datos, '<f>')
            && str_contains($contexto, '>2</t>');
    });
    $probar('A18-08 fila histórica ambigua presenta el caso sin puntaje ni aprobación', function () use ($evidencia) {
        $ref = new ReflectionClass(ReportesCoordinacion::class);
        $reporte = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('zonas')->setValue($reporte, new App\Services\Zonas\ZonasAnfeca());
        $ref->getProperty('evidencia')->setValue($reporte, $evidencia);
        $fila = $ref->getMethod('fila')->invoke($reporte, 'evaluaciones', (object) [
            'folio' => 7, 'tipo_tramite' => 'inicial', 'art13' => false, 'art14' => false, 'institucion' => null, 'institucion_id' => null,
            'area_certificacion' => null, 'convocatoria' => null, 'cantidad_evaluaciones' => 2, 'evaluacion_id' => null, 'puntaje' => null,
        ], 1, []);

        return $fila[9] === 'Evaluaciones históricas múltiples (2)' && $fila[10] === null && $fila[11] === 'Requiere conciliación institucional';
    });
    exit($fallos === 0 ? 0 : 1);
}
