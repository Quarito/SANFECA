<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Notifications\EnlaceActivacionAdmin;
use App\Notifications\EnlaceRecuperacionAdmin;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

final class InvitacionesAdmin
{
    public function __construct(private readonly AlmacenPrivado $archivos) {}

    private function revocaciones(): array
    {
        $r = AutorizacionTecnica::REVOCACIONES;
        $rev = $this->archivos->leer($r);
        if ($rev === null && $this->archivos->existe($r)) throw new \DomainException('revocaciones');
        return $rev ?? [];
    }

    private function documentos(): array
    {
        $raw = base64_decode((string) config('anfeca_institucional.invitaciones_b64'), true);
        $docs = json_decode((string) $raw, true, 12);
        if (!is_array($docs) || !array_is_list($docs) || count($docs) > 20) return [];
        $salida = [];
        foreach ($docs as $doc) {
            // Los bancos locales usan bases distintas y mandatos independientes para cada destino.
            if (app()->environment('local') && ($doc['payload']['base'] ?? null) !== DB::connection()->getDatabaseName()) {
                continue;
            }
            $p = MandatoAdmin::contexto($doc);
            if (!$p || isset($salida[$p['id']])) return [];
            $salida[$p['id']] = $doc;
        }
        return $salida;
    }

    private function autorizado(array $p, array $rev): Cuenta
    {
        if (isset($rev['operadores'][$p['operador']]) || isset($rev['autorizaciones'][$p['id']])
            || isset($rev['cuentas'][$p['operador']]) || isset($rev['cuentas'][$p['usuario']])
            || !InicializacionAdmin::rolAdminConPrivilegio()) throw new \DomainException('revocada');

        return MandatoAdmin::operador($p);
    }

    public function opciones(Cuenta $actor): array
    {
        if (!$actor->esCoordinadorNacional()) return [];
        $opciones = [];
        try {
            foreach ($this->documentos() as $id => $doc) {
                $p = $doc['payload'];
                if ($actor->id !== $p['operador']) continue;
                try {
                    $this->autorizado($p, $this->revocaciones());
                    $estado = $this->leerEstado($p);
                    $texto = $estado['estado'];
                    if ($texto === 'pendiente' && $estado['vence'] <= now()->timestamp) $texto = 'vencida';
                    if ($texto === 'confirmando') {
                        $texto = match ($this->estadoXid($estado['xid'])) {
                            'committed' => 'completada',
                            'aborted' => $estado['vence'] <= now()->timestamp ? 'vencida' : 'pendiente',
                            default => 'confirmando',
                        };
                    }
                    $opciones[] = compact('id') + ['operacion' => $p['operacion'], 'estado' => $texto,
                        'referencia' => substr($id, -8), 'hasta' => date('d/m/Y H:i', $p['hasta'])];
                } catch (\DomainException) {
                    continue;
                }
            }
        } catch (\Throwable) {
            return [];
        }
        return $opciones;
    }

    private static function ruta(string $id): string
    {
        return "admin_invitaciones/$id/estado.json";
    }

    private static function mac(array $estado): string
    {
        unset($estado['mac']);
        $clave = (string) config('app.key');
        if ($clave === '') throw new \DomainException('sin_clave');
        return hash_hmac('sha256', 'anfeca:plan-d:'.AutorizacionInicialAdmin::canonico($estado), $clave);
    }

    private function guardar(array $estado): void
    {
        $estado['mac'] = self::mac($estado);
        $this->archivos->escribir(self::ruta($estado['id']), $estado);
    }

    private function leerEstado(array $p): array
    {
        $ruta = self::ruta($p['id']);
        $huella = PoliticaAltaAdmin::huella($p);
        if (!$this->archivos->existe($ruta)) {
            return ['id' => $p['id'], 'huella' => $huella, 'estado' => 'autorizada', 'serie' => 0];
        }
        $s = $this->archivos->leer($ruta);
        if (($s['huella'] ?? null) !== $huella || !hash_equals(self::mac($s), $s['mac'] ?? '')) {
            throw new \DomainException('integridad');
        }
        return $s;
    }

    private function estadoXid(string $xid): string
    {
        return DB::selectOne('select pg_xact_status(?::xid8) as estado', [$xid], false)->estado ?? 'desconocido';
    }

    /** El acceso requiere vínculo auténtico y COMMIT, incluso tras una caída antes de sellar el estado. */
    public function confirmado(array $p, array $reg): bool
    {
        $s = $this->leerEstado($p);
        return ($s['xid'] ?? null) === $reg['xid'] && ($s['objetivo'] ?? null) === $reg['usuario_id']
            && ($s['estado'] === 'completada' || ($s['estado'] === 'confirmando'
                && $this->estadoXid($s['xid']) === 'committed'));
    }

    private function conciliar(array $p, array $s): array
    {
        if ($s['estado'] !== 'confirmando') return $s;
        $estado = $this->estadoXid($s['xid']);
        if ($estado === 'committed') {
            $s['estado'] = 'completada';
            $s['finalizada'] = now()->timestamp;
            unset($s['token'], $s['credencial']);
        } elseif ($estado === 'aborted') {
            $ruta = AutorizacionTecnica::archivoCuenta($s['objetivo']);
            if ($s['nuevo_vinculo'] && $this->archivos->existe($ruta)) {
                $reg = $this->archivos->leer($ruta);
                if (($reg['xid'] ?? null) !== $s['xid'] || $reg['usuario_id'] !== $s['objetivo']
                    || !AutorizacionTecnica::vinculoAutentico($reg, $p, $p['origen'])) {
                    throw new \DomainException('vinculo_distinto');
                }
                $this->archivos->renombrar($ruta, dirname(self::ruta($p['id'])).'/aborto-'.$s['xid'].'.json');
            }
            $s['estado'] = 'pendiente';
            unset($s['xid'], $s['objetivo'], $s['nuevo_vinculo']);
        } else {
            throw new \DomainException('transaccion_no_verificable');
        }
        $this->guardar($s);
        return $s;
    }

    private function objetivo(array $p, string $correo, array $rev): ?Cuenta
    {
        if (!AutorizacionInicialAdmin::identidadCoincide($p, $correo)) throw new \DomainException('correo');
        $personas = DB::table('comunicacion')->whereIn('comu_id_tipo_comunicacion', Catalogo::tiposComunicacion('CORREO'))
            ->whereRaw('lower(comu_valor) = ?', [$correo])->distinct()->pluck('comu_id_persona')->map(fn ($id) => (int) $id)->all();
        if ($personas !== ($p['persona'] ? [$p['persona']] : [])) throw new \DomainException('correo_ambiguo');
        if (!$p['persona']) {
            if (DB::table('usuario')->whereRaw('lower(usua_nombre) = ?', [$correo])->exists()) {
                throw new \DomainException('buzon_ocupado');
            }
            return null;
        }
        $persona = DB::table('persona')->where('pers_id_persona', $p['persona'])->lockForUpdate()->first();
        if (!$persona || !$persona->pers_activo || !MandatoAdmin::identidad($p, (string) $persona->pers_curp, (string) $persona->pers_rfc)) {
            throw new \DomainException('persona');
        }
        $admins = Cuenta::query()->where('usua_id_persona', $p['persona'])->whereIn('usua_id_rol',
            DB::table('rol')->select('rol_id_rol')->where('rol_nombre', Cuenta::ROL_ADMIN))->lockForUpdate()->get();
        if (!$p['usuario'] && $admins->isEmpty()) return null;
        $u = $admins->sole();
        if ($u->id !== $p['usuario'] || !$u->cuentaHabilitada() || isset($rev['cuentas'][$u->id])
            || hash('sha256', mb_strtolower($u->usua_nombre)) !== $p['identificador_objetivo']) throw new \DomainException('cuenta');
        AutorizacionTecnica::olvidar();
        if ($this->archivos->existe(AutorizacionTecnica::archivoCuenta($u->id)) && !AutorizacionAdmin::puedeAcceder($u)) {
            throw new \DomainException('autorizacion_previa');
        }
        return $u;
    }

    private function auditar(array $p, string $accion, string $estado, array $s): void
    {
        AuditoriaAdmin::registrar(request(), 'plan_d_'.$accion, $s['objetivo'] ?? ($p['usuario'] ?: null), $estado,
            ['operacion' => $p['operacion'], 'codigo' => $p['id'], 'operador' => $p['operador'],
             'destinatario' => $p['persona'] ?: $p['id'], 'serie' => $s['serie']]);
    }

    public function ejecutar(string $accion, #[\SensitiveParameter] array $d, ?Cuenta $actor): array
    {
        $doc = $this->documentos()[$d['id']] ?? throw new \DomainException('sin_mandato');
        $p = $doc['payload'];
        if (($accion === 'completar') !== ($actor === null) || ($actor && $actor->id !== $p['operador'])) {
            throw new \DomainException('actor');
        }
        AuditoriaAdmin::exigirDisponible();
        return $this->archivos->bloqueado(self::ruta($p['id']), function () use ($p, $doc, $d, $actor, $accion) {
            $s = ['serie' => 0];
            try {
                $s = $this->leerEstado($p);
                $resultado = DB::transaction(function () use ($p, $doc, $d, $actor, $accion, &$s) {
                    DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:inicializacion-admin'))");
                    DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:operador:' || ?))", [$p['operador']]);
                    Cuenta::query()->whereKey($p['operador'])->lockForUpdate()->firstOrFail();
                    return $this->archivos->bloqueado(AutorizacionTecnica::REVOCACIONES, function () use ($p, $doc, $d, $actor, $accion, &$s) {
                        $rev = $this->revocaciones();
                        $op = $this->autorizado($p, $rev);
                        if ($actor && (!(new ProveedorCuentas(app('hash'), Cuenta::class))->validateCredentials($op, ['password' => $d['password']])
                            || !hash_equals($op->getAuthPassword(), $actor->getAuthPassword()))) throw new \DomainException('reautenticacion');
                        if ($accion === 'revocar_operador') {
                            $rev['operadores'][$p['operador']] = ['momento' => now()->toIso8601String()];
                            $this->auditar($p, $accion, 'renuncia', $s);
                            $this->archivos->escribir(AutorizacionTecnica::REVOCACIONES, $rev);
                            return [];
                        }
                        $s = $this->conciliar($p, $s);
                        if ($s['estado'] === 'completada') throw new \DomainException('consumida');
                        if ($accion === 'cancelar') {
                            if ($s['estado'] !== 'pendiente') throw new \DomainException('estado');
                            $s['estado'] = 'cancelada';
                            unset($s['token']);
                            $this->guardar($s);
                            $this->auditar($p, $accion, 'cancelada', $s);
                            return [];
                        }
                        $correo = AutorizacionInicialAdmin::normalizarCorreo($d['email']);
                        $cuenta = $this->objetivo($p, $correo, $rev);
                        $credencial = hash_hmac('sha256', $cuenta?->getAuthPassword() ?? 'alta', (string) config('app.key'));
                        if ($accion === 'enviar') {
                            if (($s['emitida'] ?? 0) > now()->timestamp - 60) throw new \DomainException('espera');
                            $token = bin2hex(random_bytes(32));
                            $s = ['id' => $p['id'], 'huella' => $s['huella'], 'serie' => $s['serie'] + 1,
                                'token' => hash('sha256', $token), 'credencial' => $credencial, 'estado' => 'pendiente',
                                'emitida' => now()->timestamp, 'vence' => min($p['hasta'], now()->timestamp + 1800)];
                            $this->auditar($p, $accion, 'emision', $s);
                            $url = route('invitacion.admin').'#'.$p['id'].'.'.$token;
                            Notification::route('mail', $correo)->notify($cuenta
                                ? new EnlaceRecuperacionAdmin($url, 30) : new EnlaceActivacionAdmin($url, 30));
                            $this->guardar($s);
                            $this->auditar($p, $accion, 'enviada', $s);
                            return [];
                        }
                        if ($accion !== 'completar' || $s['estado'] !== 'pendiente' || $s['vence'] <= now()->timestamp
                            || !hash_equals($s['token'], hash('sha256', $d['token'])) || !hash_equals($s['credencial'], $credencial)
                            || !MandatoAdmin::identidad($p, $d['curp'], $d['rfc'])) throw new \DomainException('invitacion');
                        if (!$cuenta) {
                            if (!$p['persona'] && DB::table('persona')->whereRaw('upper(pers_curp) = ?', [mb_strtoupper($d['curp'])])->exists()) {
                                throw new \DomainException('persona_ya_existe');
                            }
                            if (!$p['persona'] && (empty($d['nombre']) || empty($d['apellido']))) throw new \DomainException('nombre');
                            [$id, $persona] = RegistroAdmin::crear($correo, $d, independiente: true, aliasTecnico: true);
                            if ($p['persona'] && $persona !== $p['persona']) throw new \DomainException('persona_distinta');
                            $cuenta = Cuenta::findOrFail($id);
                        } else {
                            if (DB::table('usuario')->where('usua_id_usuario', $cuenta->id)
                                ->update(['usua_contrasenia' => Hash::make($d['password'])]) !== 1) throw new \DomainException('actualizacion');
                        }
                        $id = $cuenta->id;
                        if (isset($rev['cuentas'][$id])) throw new \DomainException('revocada');
                        $nuevo = !$this->archivos->existe(AutorizacionTecnica::archivoCuenta($id));
                        if (!$p['usuario'] && !$nuevo) throw new \DomainException('vinculo_existente');
                        $s['estado'] = 'confirmando';
                        $s['objetivo'] = $id;
                        $s['xid'] = DB::selectOne('select pg_current_xact_id()::text as xid')->xid;
                        $s['nuevo_vinculo'] = $nuevo;
                        $this->guardar($s);
                        if ($nuevo) AutorizacionTecnica::vincular($id, (int) $cuenta->usua_id_persona, $doc, $s['xid']);
                        $cuenta->refresh();
                        if ($nuevo) {
                            $registro = $this->archivos->leer(AutorizacionTecnica::archivoCuenta($id));
                            if (!MandatoAdmin::vigente($cuenta, $registro, $rev)) throw new \DomainException('vinculo_invalido');
                        }
                        if (!$nuevo && !$cuenta->esAdminTecnico()) throw new \DomainException('sin_acceso');
                        if (!password_verify($d['password'], $cuenta->getAuthPassword())) throw new \DomainException('clave');
                        if ($s['vence'] <= now()->timestamp) throw new \DomainException('vencida');
                        $this->auditar($p, $accion, 'confirmando', $s);
                        return ['identificador' => $cuenta->usua_nombre];
                    });
                });
                if ($accion === 'completar') {
                    AutorizacionTecnica::olvidar();
                    try {
                        $s = $this->conciliar($p, $s);
                        $this->auditar($p, $accion, 'completada', $s);
                    } catch (\Throwable) {
                        // DB::transaction ya confirmó el alta. El testigo verificable impide su reutilización.
                        \Illuminate\Support\Facades\Log::warning('plan_d.confirmacion_pendiente', ['codigo' => $p['id']]);
                    }
                }
                return $resultado;
            } catch (\Throwable $e) {
                $motivo = $e instanceof \DomainException && preg_match('/^[a-z_]{1,48}$/D', $e->getMessage())
                    ? $e->getMessage() : 'fallo';
                $this->auditar($p, $accion, $motivo, $s);
                throw $e;
            }
        });
    }
}
