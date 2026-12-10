<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Notifications\EnlaceActivacionAdmin;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

final class AltaIndependienteAdmin
{
    public function __construct(private readonly AlmacenPrivado $almacen)
    {
    }

    private function verificar(array $documento, string $correo, bool $produccion): array
    {
        if ($produccion) {
            [$politicaDoc, $politica] = PoliticaAltaAdmin::activa() ?? [null, null];
            $p = $politica === null ? null : PoliticaAltaAdmin::verificarAlta($documento, $politica, now()->getTimestamp());
            if (!$p || str_ends_with($correo, '.invalid') || !AutorizacionInicialAdmin::identidadCoincide($p, $correo)) {
                throw new \DomainException('alta_independiente_no_autorizada');
            }

            return [$p, $politica['base'], $politicaDoc];
        }
        $pem = AutorizacionAltaIndependiente::llaveQa();
        $p = $pem === null ? null : AutorizacionInicialAdmin::payloadFirmado($documento, $pem);
        $ahora = now()->getTimestamp();
        if (!$p || !AutorizacionAltaIndependiente::valida($p) || $ahora < $p['emitida'] || $ahora >= $p['vence']
            || !str_ends_with($correo, '@lab.invalid') || !AutorizacionInicialAdmin::identidadCoincide($p, $correo)) {
            throw new \DomainException('alta_independiente_no_autorizada');
        }

        return [$p, 'certificacion_anfeca_alta_qa', null];
    }

    private function conBloqueo(array $documento, string $correo, bool $produccion, callable $accion): mixed
    {
        // La validación de firma precede cualquier consulta. Confirma además el destino PostgreSQL efectivo.
        [, $baseDatos] = $this->verificar($documento, $correo, $produccion);
        return DB::transaction(function () use ($documento, $correo, $accion, $baseDatos, $produccion) {
            if ((DB::selectOne('select current_database() as nombre', [], false)->nombre ?? null) !== $baseDatos) {
                throw new \DomainException('base_no_autorizada');
            }
            DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:inicializacion-admin'))");
            [$p, $baseRevalidada, $politica] = $this->verificar($documento, $correo, $produccion);
            if ($baseRevalidada !== $baseDatos) {
                throw new \DomainException('base_no_autorizada');
            }

            return $this->almacen->bloqueado(AutorizacionTecnica::REVOCACIONES, function () use ($p, $accion, $produccion, $politica) {
                $rev = $this->almacen->leer(AutorizacionTecnica::REVOCACIONES);
                if (($rev === null && $this->almacen->existe(AutorizacionTecnica::REVOCACIONES))
                    || isset($rev['autorizaciones'][$p['id']])
                    || ($produccion && PoliticaAltaAdmin::revocada($rev ?? [], $p)) || !InicializacionAdmin::rolAdminConPrivilegio()) {
                    throw new \DomainException('alta_independiente_no_autorizada');
                }
                $base = ($produccion ? 'admin_alta_institucional/' : 'admin_alta_qa/').$p['id'];
                $huella = hash('sha256', AutorizacionInicialAdmin::canonico($p));
                $this->verificarIntento($base, $p, $huella);

                return $accion($base, $p, $huella, $rev, $politica);
            });
        });
    }

    private function autenticadorIntento(array $intento): string
    {
        $clave = (string) config('app.key');
        if ($clave === '') {
            throw new \RuntimeException('clave_alta_no_disponible');
        }
        unset($intento['hmac']);

        return hash_hmac('sha256', 'anfeca:alta-independiente-qa:'.AutorizacionInicialAdmin::canonico($intento), $clave);
    }

    private function verificarIntento(string $base, array $p, string $huella): void
    {
        $ruta = "$base/intento.json";
        $intento = $this->almacen->leer($ruta);
        if ($intento === null && !$this->almacen->existe($ruta)) {
            return;
        }
        if (($intento['huella'] ?? null) !== $huella || !is_int($intento['usuario'] ?? null)
            || !is_string($intento['xid'] ?? null) || !preg_match('/^[1-9][0-9]{0,19}$/D', $intento['xid'])
            || !is_string($intento['hmac'] ?? null) || !hash_equals($this->autenticadorIntento($intento), $intento['hmac'])) {
            throw new \DomainException('intento_no_verificable');
        }
        $estado = DB::selectOne('select pg_xact_status(?::xid8) as e', [$intento['xid']])->e ?? null;
        if ($estado === 'committed') {
            throw new \DomainException('autorizacion_ya_utilizada');
        }
        if ($estado !== 'aborted' || DB::table('usuario')->where('usua_id_usuario', $intento['usuario'])->exists()) {
            throw new \DomainException('intento_no_verificable');
        }

        $vinculo = AutorizacionTecnica::archivoCuenta($intento['usuario']);
        if ($this->almacen->existe($vinculo)) {
            $reg = $this->almacen->leer($vinculo) ?? [];
            if (($reg['usuario_id'] ?? null) !== $intento['usuario'] || ($reg['xid'] ?? null) !== $intento['xid']
                || hash('sha256', AutorizacionInicialAdmin::canonico((array) ($reg['autorizacion']['payload'] ?? []))) !== $huella
                || !AutorizacionTecnica::vinculoAutentico($reg, $p, (string) config('app.url'))) {
                throw new \DomainException('intento_no_verificable');
            }
            $resguardo = "$base/aborto-".$intento['xid'].'.json';
            if ($this->almacen->existe($resguardo)) {
                throw new \DomainException('intento_no_verificable');
            }
            $this->almacen->renombrar($vinculo, $resguardo);
        }
        // Se conserva el testigo abortado hasta reemplazarlo por un nuevo intento.
    }

    public function solicitar(array $documento, string $correo, bool $produccion = false): void
    {
        $correo = AutorizacionInicialAdmin::normalizarCorreo($correo);
        try {
            $token = $this->conBloqueo($documento, $correo, $produccion, function ($base, $p, $huella) {
                $ruta = "$base/enlace.json";
                $previo = $this->almacen->leer($ruta) ?? [];
                $ahora = now()->getTimestamp();
                if (($previo['emitido'] ?? 0) > $ahora - 60 || (isset($previo['huella']) && $previo['huella'] !== $huella)) {
                    return null;
                }
                $token = bin2hex(random_bytes(32));
                $this->almacen->escribir($ruta, ['hash' => hash('sha256', $token), 'huella' => $huella,
                    'emitido' => $ahora, 'vence' => min($ahora + 1800, $p['vence'])]);

                return $token;
            });
            if ($token !== null) {
                Notification::route('mail', $correo)->notify(new EnlaceActivacionAdmin(route($produccion ? 'admin.alta-institucional' : 'admin.alta-qa').'#t='.$token, 30));
            }
        } catch (\DomainException) {
            // Misma respuesta para evitar enumeración.
        } catch (\Throwable $e) {
            Log::warning('admin.alta_independiente.solicitud_fallida', ['tipo' => $e::class]);
        }
    }

    public function completar(array $documento, string $correo, #[\SensitiveParameter] string $token, #[\SensitiveParameter] array $datos, bool $produccion = false): ?string
    {
        $correo = AutorizacionInicialAdmin::normalizarCorreo($correo);
        try {
            $this->conBloqueo($documento, $correo, $produccion, function ($base, $p, $huella, $rev, $politica) use ($documento, $correo, $token, $datos) {
                $e = $this->almacen->leer("$base/enlace.json");
                if (($e['huella'] ?? null) !== $huella || ($e['vence'] ?? 0) <= now()->getTimestamp()
                    || !hash_equals((string) ($e['hash'] ?? ''), hash('sha256', $token))) {
                    throw new \DomainException('enlace_invalido');
                }
                if (!hash_equals($p['persona_kdf'], AutorizacionAltaIndependiente::personaKdf($datos['curp'], $datos['rfc'], base64_decode($p['correo_kdf']['salt'], true)))) {
                    throw new \DomainException('identidad_no_coincide');
                }
                [$usuario, $persona] = RegistroAdmin::crear($correo, $datos, independiente: true);
                if (isset($rev['cuentas'][(string) $usuario]) || $this->almacen->existe(AutorizacionTecnica::archivoCuenta($usuario))) {
                    throw new \DomainException('cuenta_admin_existente');
                }
                $xid = (string) (DB::selectOne('select pg_current_xact_id()::text as x')->x ?? '');
                if (!preg_match('/^[1-9][0-9]{0,19}$/D', $xid)) {
                    throw new \RuntimeException('testigo_no_disponible');
                }
                $intento = ['huella' => $huella, 'xid' => $xid, 'usuario' => $usuario];
                $this->almacen->escribir("$base/intento.json", $intento + ['hmac' => $this->autenticadorIntento($intento)]);
                if ($politica !== null) {
                    $documento['politica'] = $politica;
                }
                AutorizacionTecnica::vincular($usuario, $persona, $documento, $xid);
                $cuenta = Cuenta::query()->where('usua_id_usuario', $usuario)->first();
                if (!$cuenta || !(new ProveedorCuentas(app('hash'), Cuenta::class))->validateCredentials($cuenta, ['password' => $datos['password']])
                    || !AutorizacionAdmin::puedeAcceder($cuenta)) {
                    throw new \RuntimeException('acceso_no_verificado');
                }
            });
        } catch (\DomainException $e) {
            return $e->getMessage();
        } catch (\Throwable $e) {
            Log::warning('admin.alta_independiente.alta_fallida', ['tipo' => $e::class]);
            return 'error_de_activacion';
        }

        Log::info('admin.alta_independiente.alta_confirmada');
        return null;
    }
}
