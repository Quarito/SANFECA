<?php

declare(strict_types=1);

// Uso: php pruebas_alta_independiente_qa.php /ruta/checkout-qa
// Requiere PHP CLI 8.5 con OpenSSL, mbstring y ZipArchive.
// Ejecuta clases del commit 086d92238b70 con persistencia y correo en memoria.
// Solo lee el código instalado. No arranca Laravel ni lee .env, vendor o llaves reales.
// Un PASS de alta/login se refiere al servicio de alta y a la verificación de credenciales
// y autorización del perfil sobre el doble; no acredita HTTP, SMTP o PostgreSQL reales.
namespace Illuminate\Support {
    function defer(callable $tarea): void { $tarea(); }
    final class Str
    {
        public static function startsWith(string $valor, string $prefijo): bool
        {
            return str_starts_with($valor, $prefijo);
        }
    }
}

namespace Illuminate\Auth {
    trait Authenticatable {}
    class EloquentUserProvider
    {
        public function __construct(mixed $hash, string $modelo) {}
        public function validateCredentials(\Illuminate\Contracts\Auth\Authenticatable $user, array $credentials) { return false; }
        public function rehashPasswordIfRequired(\Illuminate\Contracts\Auth\Authenticatable $user, array $credentials, bool $force = false) {}
        public function retrieveById($identifier) { return null; }
    }
}
namespace App\Notifications {
    final class EnlaceActivacionAdmin
    {
        public function __construct(public readonly string $enlace, public readonly int $minutos) {}
    }
}
namespace App\Services\Anfeca {
    final class Catalogo
    {
        public static function tiposComunicacion(string $tipo): array { return [1]; }
        public static function tipoComunicacion(string $tipo): int { return 1; }
    }
}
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
        public string $usua_contrasenia = '';
        public function getAuthPassword(): string { return $this->usua_contrasenia; }
        public static function query(): \Illuminate\Support\Facades\Consulta
        {
            return \Illuminate\Support\Facades\DB::table('usuario');
        }
    }
}
namespace Illuminate\Support\Facades {
    final class DB
    {
        public static string $transaccion = 'aborted';
        public static bool $rolAdmin = true;
        public static bool $fallarPersonaActiva = false;
        public static string $baseQa = 'certificacion_anfeca_alta_qa';
        public static array $datos = ['usuario' => [], 'persona' => [], 'comunicacion' => []];
        private static int $ultimoId = 200;
        private static int $xid = 400;
        private static array $activos = [];
        private static array $estados = [];
        public static function agregar(string $tabla, array $fila, ?string $pk = null): int
        {
            $id = ++self::$ultimoId;
            self::$datos[$tabla][] = $pk === null ? $fila : $fila + [$pk => $id];
            return $id;
        }
        public static function selectOne(string $sql, array $valores = []): object
        {
            return match (true) {
                $sql === 'select current_database() as nombre' => (object) ['nombre' => self::$baseQa],
                str_contains($sql, 'pg_get_serial_sequence') => (object) ['s' => 'usuario_seq'],
                str_contains($sql, 'last_value') => (object) ['last_value' => 100, 'is_called' => true],
                str_contains($sql, 'pg_xact_status') => (object) ['e' => self::$estados[$valores[0]] ?? self::$transaccion],
                str_contains($sql, 'pg_current_xact_id') => (object) ['x' => (string) end(self::$activos)],
                default => (object) [],
            };
        }
        public static function transaction(callable $operacion): mixed
        {
            $antes = self::$datos;
            $xid = ++self::$xid;
            self::$activos[] = $xid;
            try {
                $valor = $operacion();
                self::$estados[$xid] = 'committed';
                return $valor;
            } catch (\Throwable $e) {
                self::$datos = $antes;
                self::$estados[$xid] = 'aborted';
                throw $e;
            } finally {
                array_pop(self::$activos);
            }
        }
        public static function table(string $tabla): Consulta { return new Consulta($tabla); }
    }
    final class Consulta
    {
        private array $filtros = [];
        public function __construct(private readonly string $tabla) {}
        private function filas(): array
        {
            $base = $this->tabla === 'usuario as u' ? 'usuario' : $this->tabla;
            return array_values(array_filter(DB::$datos[$base] ?? [], function ($fila) {
                foreach ($this->filtros as $k => $v) {
                    if ($k === 'r.rol_nombre') {
                        if ($v !== 'admin' || ($fila['usua_id_rol'] ?? null) !== 4) return false;
                    } elseif (($fila[$k] ?? null) !== $v) {
                        return false;
                    }
                }
                return true;
            }));
        }
        private function primera(): ?object
        {
            $fila = $this->filas()[0] ?? null;
            if ($fila === null || $this->tabla !== 'usuario') return $fila === null ? null : (object) $fila;
            $c = new \App\Models\Cuenta();
            foreach ($fila as $k => $v) $c->$k = $v;
            $c->rol = 'admin';
            return $c;
        }
        public function __call(string $metodo, array $parametros): mixed
        {
            if ($metodo === 'where') {
                $this->filtros[$parametros[0]] = end($parametros);
            }

            if ($metodo === 'whereRaw') {
                foreach (['usua_nombre', 'pers_curp', 'pers_rfc', 'comu_valor'] as $campo) {
                    if (str_contains($parametros[0], $campo)) $this->filtros[$campo] = $parametros[1][0];
                }
            }
            if (isset(DB::$datos[$this->tabla]) || $this->tabla === 'usuario as u') {
                if ($metodo === 'exists') {
                    if ($this->tabla === 'persona' && isset($this->filtros['pers_activo']) && DB::$fallarPersonaActiva) return false;
                    return $this->filas() !== [];
                }
                if ($metodo === 'first') return $this->primera();
                if ($metodo === 'insertGetId') return DB::agregar($this->tabla, $parametros[0], $parametros[1]);
                if ($metodo === 'insert') return DB::agregar($this->tabla, $parametros[0]) > 0;
            }
            return match ($metodo) {
                'exists'  => $this->tabla !== 'usuario' && $this->tabla !== 'usuario as u'
                    && (($this->filtros['rol_nombre'] ?? '') !== 'admin' || DB::$rolAdmin),
                'value' => $this->tabla === 'rol' && DB::$rolAdmin ? 4 : null,
                'max' => max([0, ...array_column(DB::$evaluaciones, 'eval_id_evaluacion')]),
                'get', 'lazyById' => array_map(fn (array $row) => (object) ($row + ['id' => $row['eval_id_evaluacion'], 's' => $row['eval_id_solicitud']]), array_filter(
                    DB::$evaluaciones,
                    fn (array $row) => !isset($this->filtros['eval_id_evaluacion']) || $row['eval_id_evaluacion'] >= $this->filtros['eval_id_evaluacion'],
                )),
                 'pluck' => new class(match ($parametros[0]) {
                    'rol_id_rol' => [4], 'p.priv_nombre' => ['admin_tecnico'],
                    default => array_column($this->filas(), $parametros[0]),
                }) {
                    public function __construct(private array $valores) {}
                    public function all(): array { return $this->valores; }
                },
                default => $this,
            };
        }
    }
    final class Hash
    {
        public static function make(string $password): string { return password_hash($password, PASSWORD_BCRYPT); }
    }
    final class Notification
    {
        public static array $bandeja = [];
        public static function route(string $tipo, string $correo): self { return new self(); }
        public function notify(\App\Notifications\EnlaceActivacionAdmin $notificacion): void
        {
            self::$bandeja[] = $notificacion;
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
    use Illuminate\Support\Facades\DB;

    if (PHP_SAPI !== 'cli' || $argc !== 2 || !($raiz = realpath($argv[1]))) {
        fwrite(STDERR, "Uso: php pruebas_alta_independiente_qa.php /ruta/checkout-qa\n");
        exit(2);
    }
    foreach (['openssl', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            fwrite(STDERR, "Falta extensión PHP: $extension\n");
            exit(2);
        }
    }
    $archivos = [
        'app/Models/Cuenta.php', 'app/Services/Anfeca/AlmacenPrivado.php',
        'app/Services/Admin/AutorizacionInicialAdmin.php', 'app/Services/Admin/AutorizacionTecnica.php',
        'app/Services/Admin/CuentasAdmin.php', 'app/Services/Admin/AutorizacionAdmin.php',
        'app/Services/Anfeca/Autenticacion/ProveedorCuentas.php',
        'app/Services/Admin/InicializacionAdmin.php',
        'app/Services/Admin/RegistroAdmin.php',
        'app/Services/Admin/AutorizacionAltaIndependiente.php',
        'app/Services/Admin/AltaIndependienteAdmin.php',
    ];
    $huellas = [
        'app/Models/Cuenta.php' => '747007bfb0b4a5909b3da96f42743769edfdebf72cfb0124c203581a63954cf2',
        'app/Services/Anfeca/AlmacenPrivado.php' => '8d97c3b400a532703a71b90c582cb8ec69b6cc53e9ea4ab5150b8cf1bc1a9ccb',
        'app/Services/Admin/AutorizacionInicialAdmin.php' => '1bab6957f4774a6b388a689172553043dc3669519b37b446d09511d064bb598f',
        'app/Services/Admin/AutorizacionTecnica.php' => '4b16ca488230df617cd9934b0a18f95936d00e28795e2610ac588159a30253d3',
        'app/Services/Admin/CuentasAdmin.php' => '5b05a7c6f705905bcbfcdcabb8d1c0a5030123fa70eb02d3f801287133ebd289',
        'app/Services/Admin/AutorizacionAdmin.php' => 'df0300d8cd6592eae84f551d59144bc8dbb8050a27db7dc0d680b26c3bdbc90a',
        'app/Services/Anfeca/Autenticacion/ProveedorCuentas.php' => 'aa5a02b73c9b4a773a9a9dfe25b18ba181017eea021169b4c41c6622743295d5',
        'app/Services/Admin/InicializacionAdmin.php' => '0e84351d6634062b6e7ec9c2cf9e7af0896e4854042f44c9ad181e76ba98bd06',
        'app/Services/Admin/RegistroAdmin.php' => 'd804e1b8e856ac0a76ac27ae1645c242dd8ac9d4f1c778b25cd718fbbc93b4a7',
        'app/Services/Admin/AutorizacionAltaIndependiente.php' => '93b2f6fd04dab23b62b8c0bbc6e9160cdffee9dba769589aab3aea2e8cf5adf3',
        'app/Services/Admin/AltaIndependienteAdmin.php' => '20948b83aefb536d8e62b81756e95dbf6f56e756bf635127cfab738b53943344',
    ];
    foreach ($archivos as $ruta) {
        if (!is_file("$raiz/$ruta") || hash_file('sha256', "$raiz/$ruta") !== $huellas[$ruta]) {
            fwrite(STDERR, "FAIL código distinto del commit del candidato QA o ilegible: $ruta\n");
            exit(2);
        }
    }
    foreach ($archivos as $ruta) require "$raiz/$ruta";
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
    foreach (['ventana', 'ventanas_previas', 'cierre', 'recuperaciones', 'enlace', 'eventos'] as $nombre) {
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
    function route(string $nombre): string { return 'https://anfeca.lab.invalid/activacion-admin'; }
    function app(?string $clase = null): object
    {
        if ($clase === AlmacenPrivado::class) {
            return new AlmacenPrivado();
        }
        return new class {
            public function environment(mixed ...$ambientes): bool { return in_array($GLOBALS['ambienteQa'] ?? 'testing', is_array($ambientes[0] ?? null) ? $ambientes[0] : $ambientes, true); }
            public function bound(string $nombre): bool { return false; }
        };
    }

    $llave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $publica = openssl_pkey_get_details($llave)['key'];
    $llaveInicial = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $config['anfeca_institucional.llave_publica_b64'] = base64_encode(openssl_pkey_get_details($llaveInicial)['key']);
    $firma = static function (array $p) use ($llave): array {
        openssl_sign(Autoriza::canonico($p), $bytes, $llave, OPENSSL_ALGO_SHA256);
        return ['payload' => $p, 'firma' => base64_encode($bytes)];
    };
    $almacen = new AlmacenPrivado();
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
    use App\Services\Admin\AltaIndependienteAdmin;
    use App\Services\Admin\AutorizacionAltaIndependiente as Q;
    $config['anfeca_admin.alta_independiente_qa'] = true;
    $config['anfeca_admin.llave_alta_independiente_qa_b64'] = base64_encode($publica);
    $almacen->escribir('admin_inicializacion/cierre.json', ['cerrada' => true, 'autorizacion_id' => 'historica']);
    $cierre = file_get_contents($almacen->ruta('admin_inicializacion/cierre.json'));
    $alta = new AltaIndependienteAdmin($almacen);
    $bandeja = \Illuminate\Support\Facades\Notification::class;
    $token = static function () use ($bandeja): string {
        $ultimo = $bandeja::$bandeja === [] ? null : end($bandeja::$bandeja);
        return $ultimo ? substr((string) parse_url($ultimo->enlace, PHP_URL_FRAGMENT), 2) : '';
    };
    $emitir = static function (string $correo, array $datos, ?int $vence = null) use ($firma): array {
        $salt = random_bytes(16);
        $ahora = now()->getTimestamp();
        return $firma([
            'proposito' => Q::PROPOSITO, 'ambiente' => 'alta-independiente-qa', 'version' => Autoriza::VERSION,
            'origen' => ['hosts' => ['anfeca.lab.invalid'], 'puertos' => [443]], 'facultades' => ['tecnico', 'usuarios'],
            'id' => 'aindqa-'.bin2hex(random_bytes(16)), 'emitida' => $ahora - 100, 'vence' => $vence ?? $ahora + 3600,
            'correo_kdf' => ['salt' => base64_encode($salt), 'iteraciones' => Autoriza::MIN_ITERACIONES, 'hash' => Autoriza::kdf($correo, $salt, Autoriza::MIN_ITERACIONES)],
            'persona_kdf' => Q::personaKdf($datos['curp'], $datos['rfc'], $salt),
        ]);
    };
    $datos = ['nombre' => 'Ficticia', 'apellido' => 'QA', 'curp' => 'FICTICIO0000000001', 'rfc' => 'FICTICIO00001', 'password' => bin2hex(random_bytes(16))];
    $datos2 = array_replace($datos, ['curp' => 'FICTICIO0000000002', 'rfc' => 'FICTICIO00002']);
    $correo1 = 'primera@lab.invalid';
    $correo2 = 'segunda@lab.invalid';
    $d1 = $emitir($correo1, $datos);
    $d2 = $emitir($correo2, $datos2);
    $probar('producción queda cerrada aunque se coloque llave y bandera QA', function () use ($alta, $d1, $correo1, $bandeja) {
        $GLOBALS['ambienteQa'] = 'production';
        try {
            $alta->solicitar($d1, $correo1);
            return Q::llaveQa() === null && $bandeja::$bandeja === [];
        } finally {
            $GLOBALS['ambienteQa'] = 'testing';
        }
    });
    $probar('sin habilitación explícita o con firma ajena no se emite liga', function () use ($alta, $d1, $correo1, $bandeja) {
        $GLOBALS['config']['anfeca_admin.alta_independiente_qa'] = false;
        $alta->solicitar($d1, $correo1);
        $GLOBALS['config']['anfeca_admin.alta_independiente_qa'] = true;
        $d1['firma'][0] = $d1['firma'][0] === 'A' ? 'B' : 'A';
        $alta->solicitar($d1, $correo1);
        return $bandeja::$bandeja === [];
    });
    $probar('la llave institucional configurada y el origen ajeno se excluyen de QA', function () use ($publica) {
        $GLOBALS['config']['anfeca_admin.llave_alta_independiente_qa_b64'] = config('anfeca_institucional.llave_publica_b64');
        $rechazaLlave = Q::llaveQa() === null;
        $GLOBALS['config']['anfeca_admin.llave_alta_independiente_qa_b64'] = base64_encode($publica);
        $GLOBALS['config']['app.url'] = 'https://certificacion.anfeca.unam.mx';
        $rechazaOrigen = Q::llaveQa() === null;
        $GLOBALS['config']['app.url'] = Q::ORIGEN_QA;
        return $rechazaLlave && $rechazaOrigen;
    });
    $probar('bloquea la base institucional aunque el proceso tenga configuración QA', function () use ($alta, $d1, $correo1, $bandeja) {
        DB::$baseQa = 'certificacion_anfeca_8097';
        try {
            $alta->solicitar($d1, $correo1);
            return $bandeja::$bandeja === [] && DB::$datos['usuario'] === [];
        } finally {
            DB::$baseQa = 'certificacion_anfeca_alta_qa';
        }
    });
    $probar('correo cruzado y documento vencido no emiten liga', function () use ($alta, $d1, $correo1, $correo2, $emitir, $datos, $bandeja) {
        $alta->solicitar($d1, $correo2);
        $alta->solicitar($emitir($correo1, $datos, now()->getTimestamp()), $correo1);
        return $bandeja::$bandeja === [];
    });
    $alta->solicitar($d1, $correo1);
    $t1 = $token();
    $probar('liga y autorización quedan utilizables tras identidad incorrecta', function () use ($alta, $d1, $correo1, $t1, $datos2) {
        return $t1 !== '' && $alta->completar($d1, $correo1, $t1, $datos2) === 'identidad_no_coincide' && DB::$datos['usuario'] === [];
    });
    $probar('fallo después de escribir vínculo revierte y conserva el derecho a reintentar', function () use ($alta, $d1, $correo1, $t1, $datos, $almacen) {
        DB::$fallarPersonaActiva = true;
        try {
            $r = $alta->completar($d1, $correo1, $t1, $datos);
        } finally {
            DB::$fallarPersonaActiva = false;
        }
        return $r === 'error_de_activacion' && DB::$datos['usuario'] === []
            && count($almacen->listar(Tecnica::DIRECTORIO, 'cuenta_*.json')) === 1;
    });
    $GLOBALS['reloj'] += 61;
    $alta->solicitar($d1, $correo1);
    $tn = $token();
    $probar('reintento resguarda solo el vínculo abortado e invalida la liga anterior', function () use ($alta, $d1, $correo1, $t1, $tn, $datos, $almacen) {
        return $tn !== $t1 && $alta->completar($d1, $correo1, $t1, $datos) === 'enlace_invalido'
            && count($almacen->listar('admin_alta_qa/'.$d1['payload']['id'], 'aborto-*.json')) === 1;
    });
    $probar('primera alta habilita una sola cuenta y consume tras commit', function () use ($alta, $d1, $correo1, $tn, $datos) {
        if ($alta->completar($d1, $correo1, $tn, $datos) !== null) return false;
        $cuenta = Cuenta::query()->where('usua_nombre', $correo1)->first();
        return $cuenta && \App\Services\Admin\AutorizacionAdmin::puedeAcceder($cuenta)
            && $alta->completar($d1, $correo1, $tn, $datos) === 'autorizacion_ya_utilizada';
    });
    $primera = DB::$datos['usuario'][0] ?? null;
    $rev = $emitir($correo2, $datos2);
    $almacen->escribir(Tecnica::REVOCACIONES, ['autorizaciones' => [$rev['payload']['id'] => true]]);
    $antes = $token();
    $probar('revocación bloquea la autorización individual', function () use ($alta, $rev, $correo2, $antes, $token) {
        $alta->solicitar($rev, $correo2);
        return $token() === $antes;
    });
    $alta->solicitar($d2, $correo2);
    $probar('segunda alta independiente conserva la primera, el cierre y la revocación', function () use ($alta, $d2, $correo2, $datos2, $token, $primera, $almacen, $cierre, $rev) {
        return $alta->completar($d2, $correo2, $token(), $datos2) === null
            && count(DB::$datos['usuario']) === 2 && DB::$datos['usuario'][0] === $primera
            && file_get_contents($almacen->ruta('admin_inicializacion/cierre.json')) === $cierre
            && $almacen->leer(Tecnica::REVOCACIONES) === ['autorizaciones' => [$rev['payload']['id'] => true]];
    });
    $otra = $emitir('tercera@lab.invalid', $datos2);
    $alta->solicitar($otra, 'tercera@lab.invalid');
    $probar('otra autorización no crea un segundo admin para la misma persona', fn () =>
        $alta->completar($otra, 'tercera@lab.invalid', $token(), $datos2) === 'cuenta_admin_existente' && count(DB::$datos['usuario']) === 2);
    echo "Fallas: $fallos\n";
    exit($fallos ? 1 : 0);
}
