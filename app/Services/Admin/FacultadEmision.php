<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ANFECA 1.1.1 · Plan D (RC4) · FACULTAD INSTITUCIONAL DE EMISIÓN DE INVITACIONES ADMINISTRATIVAS (control interno, sin firmas, mandatos, variables de entorno ni emisores preconfigurados).
 *
 * HABILITACIÓN POR ROL (OBS-D02): el superusuario NACIONAL legítimo — rol superusuario, alcance nacional, cuenta habilitada, persona activa y sin revocación técnica de cuenta — tiene la
 * facultad desde su primer inicio de sesión tras instalar el TAR. NO depende de un administrador técnico previo, de otorgamientos, de configuración inicial ni de variables de entorno: la
 * ausencia de registro significa «facultad por rol», nunca «revocación». Así se elimina la dependencia circular (el primer administrador técnico lo crea un superusuario).
 *
 * REVOCACIONES (prevalecen siempre sobre la facultad por rol):
 *   · RETIRO por un administrador técnico con la facultad `usuarios` de OTRA persona, o RENUNCIA voluntaria: quedan en el registro de emisores (almacén privado, MAC con APP_KEY) como
 *     «retirada». Esa entrada NO se borra al no haber administradores ni al reiniciar; solo un administrador técnico (otra persona) puede otorgarla de nuevo.
 *   · Revocación de la cuenta en `admin_tecnico/revocaciones.json` (mecanismo existente): deniega siempre.
 *   · El propio operador no puede otorgarse ni restituirse la facultad (no existe ruta para ello); nadie puede otorgársela a su propia persona.
 * GENERACIONES (OBS-E01): cada otorgamiento, retiro, renuncia y deshabilitación/rehabilitación de la cuenta desde la aplicación avanza la generación del emisor; los enlaces emitidos en una
 * generación anterior quedan inutilizables para siempre (rehabilitar no los reactiva).
 * El superusuario NO adquiere facultades técnicas: la facultad solo permite invitar; la cuenta técnica del invitado es otra cuenta, con otra contraseña.
 */
final class FacultadEmision
{
    public const RUTA = 'admin_invitaciones/emisores.json';

    private static function mac(array $r): string
    {
        unset($r['mac']);
        $clave = (string) config('app.key');
        if ($clave === '') {
            throw new \DomainException('sin_clave');
        }

        return hash_hmac('sha256', 'anfeca:plan-d:emisores:'.AutorizacionInicialAdmin::canonico($r), $clave);
    }

    /** @return array{emisores: array<string, array>} */
    public static function registro(): array
    {
        $a = app(AlmacenPrivado::class);
        if (!$a->existe(self::RUTA)) {
            return ['emisores' => []];
        }
        $r = $a->leer(self::RUTA);
        if (!is_array($r) || !is_array($r['emisores'] ?? null) || !hash_equals(self::mac($r), (string) ($r['mac'] ?? ''))) {
            throw new \DomainException('registro_emisores_integridad');
        }

        return $r;
    }

    private static function guardar(array $r): void
    {
        $r['mac'] = self::mac($r);
        app(AlmacenPrivado::class)->escribir(self::RUTA, $r);
    }

    /**
     * GENERACIÓN de la facultad de un emisor (OBS-E01): 0 mientras no haya registro; se incrementa en CADA otorgamiento, retiro o renuncia. Toda invitación guarda la generación vigente al emitir su
     * enlace: al retirar la facultad la generación cambia y los enlaces emitidos antes quedan inutilizables PARA SIEMPRE (rehabilitar al emisor no los reactiva; solo una renovación autorizada
     * genera un token nuevo con la generación vigente).
     */
    public static function generacion(int $usuarioId): int
    {
        return (int) (self::registro()['emisores'][(string) $usuarioId]['gen'] ?? 0);
    }

    public static function huella(Cuenta $c): string
    {
        return hash('sha256', mb_strtolower((string) $c->usua_nombre));
    }

    private static function elegible(Cuenta $c): bool
    {
        return $c->esCoordinadorNacional() && $c->tieneAlcanceNacional() && $c->cuentaHabilitada() && $c->personaActiva();
    }

    /** @return 'nacional'|'otorgada'|'retirada' ('nacional' = facultad por rol, sin registro previo) */
    public static function origen(Cuenta $c): string
    {
        $e = self::registro()['emisores'][(string) $c->id] ?? null;
        if (is_array($e) && ($e['estado'] ?? '') !== 'gen') {   // «gen»: solo avanzó la generación (deshabilitación de la cuenta); no altera el origen de la facultad
            return $e['estado'] === 'otorgada' && ($e['ident'] ?? null) === self::huella($c) && ($e['persona'] ?? null) === (int) $c->usua_id_persona ? 'otorgada' : 'retirada';
        }

        return 'nacional';   // sin registro (o solo con la generación): facultad por rol del superusuario nacional legítimo
    }

    public static function tiene(?Cuenta $c): bool
    {
        if ($c === null || !self::elegible($c)) {
            return false;
        }
        try {
            if (isset(app(AlmacenPrivado::class)->leer(AutorizacionTecnica::REVOCACIONES)['cuentas'][(string) $c->id])) {
                return false;
            }

            return in_array(self::origen($c), ['nacional', 'otorgada'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Superusuarios nacionales y su situación (para la pantalla del administrador técnico). */
    public static function listar(): array
    {
        $rol = DB::table('rol')->where('rol_nombre', Cuenta::ROL_COORDINADOR_NACIONAL)->value('rol_id_rol');
        $out = [];
        foreach (Cuenta::query()->where('usua_id_rol', $rol)->orderBy('usua_id_usuario')->get() as $c) {
            if (!self::elegible($c)) {
                continue;
            }
            try {
                $o = self::origen($c);
            } catch (\Throwable) {
                $o = 'integridad';
            }
            $out[] = ['id' => (int) $c->id, 'identificador' => $c->usua_nombre, 'estado' => $o];
        }

        return $out;
    }

    private static function claveValida(Cuenta $c, string $clave): bool
    {
        $h = (string) $c->getAuthPassword();

        return $clave !== '' && ProveedorCuentas::esBcryptCompatible($h) && password_verify($clave, $h);
    }

    /** Otorga (o retira) la facultad. Solo un administrador técnico con la facultad `usuarios`; nunca a la propia persona. */
    public static function cambiar(Request $r, Cuenta $admin, int $objetivo, bool $otorgar, #[\SensitiveParameter] string $clave): void
    {
        AuditoriaAdmin::exigirDisponible();
        $accion = $otorgar ? 'plan_d_otorgar_emision' : 'plan_d_retirar_emision';
        try {
            // ORDEN ÚNICO DE BLOQUEOS (igual que InvitacionesAdmin): 1) cerradura del almacén `admin_invitaciones/cerrojo` → 2) transacción PostgreSQL → 3) advisory `anfeca:invitaciones`
            // → 4) advisory `anfeca:emisores` → 5) filas de cuenta. Así un retiro y la conclusión/emisión/renovación de una invitación se SERIALIZAN: no hay interbloqueo ni TOCTOU.
            app(AlmacenPrivado::class)->bloqueado(InvitacionesAdmin::CERROJO, function () use ($admin, $objetivo, $otorgar, $clave) {
                DB::transaction(function () use ($admin, $objetivo, $otorgar, $clave) {
                    DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:invitaciones'))");
                    DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:emisores'))");
                    $a = Cuenta::query()->whereKey($admin->id)->lockForUpdate()->firstOrFail();
                    if (!AutorizacionAdmin::administraUsuarios($a) || !self::claveValida($a, $clave)) {
                        throw new \DomainException('no_autorizado');
                    }
                    $c = Cuenta::query()->whereKey($objetivo)->lockForUpdate()->first();
                    if (!$c || !self::elegible($c)) {
                        throw new \DomainException('objetivo');
                    }
                    if ((int) $c->usua_id_persona === (int) $a->usua_id_persona) {
                        throw new \DomainException('autootorgamiento');
                    }
                    $r = self::registro();
                    $actual = self::origen($c);
                    if ($otorgar === in_array($actual, ['nacional', 'otorgada'], true)) {
                        throw new \DomainException('sin_cambio');
                    }
                    $r['emisores'][(string) $c->id] = ['estado' => $otorgar ? 'otorgada' : 'retirada', 'ident' => self::huella($c), 'persona' => (int) $c->usua_id_persona,
                        'por' => (int) $a->id, 'momento' => now()->toIso8601String(), 'gen' => (int) ($r['emisores'][(string) $c->id]['gen'] ?? 0) + 1];
                    self::guardar($r);
                });
            });
            AuditoriaAdmin::registrar($r, $accion, $objetivo, 'correcta');
        } catch (\Throwable $e) {
            try {
                AuditoriaAdmin::registrar($r, $accion, $objetivo, $e instanceof \DomainException ? $e->getMessage() : 'fallo');
            } catch (\Throwable) {
            }
            throw $e;
        }
    }
    /**
     * OBS-E01 (cuenta emisora deshabilitada y rehabilitada): ejecuta la operación que cambia el estatus de una cuenta DENTRO del orden único de bloqueos (cerradura del almacén → transacción →
     * advisory `invitaciones` → advisory `emisores` → filas) y, si la cuenta es de superusuario, AVANZA la generación de su facultad. Así las invitaciones emitidas antes de deshabilitarla
     * no recuperan vigencia al rehabilitarla (solo una renovación autorizada las revive con un enlace nuevo). No cambia el origen ni el estado de la facultad, ni toca cuentas ajenas.
     */
    public static function protegiendoEmision(int $usuarioId, callable $operacion): mixed
    {
        return app(AlmacenPrivado::class)->bloqueado(InvitacionesAdmin::CERROJO, fn () => DB::transaction(function () use ($usuarioId, $operacion) {
            DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:invitaciones'))");
            DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:emisores'))");
            $resultado = $operacion();
            $c = Cuenta::query()->whereKey($usuarioId)->first();
            if ($c && $c->rol === Cuenta::ROL_COORDINADOR_NACIONAL) {
                $r = self::registro();
                $e = $r['emisores'][(string) $usuarioId] ?? ['estado' => 'gen', 'ident' => self::huella($c), 'persona' => (int) $c->usua_id_persona, 'por' => 0, 'momento' => now()->toIso8601String()];
                $e['gen'] = (int) ($e['gen'] ?? 0) + 1;
                $r['emisores'][(string) $usuarioId] = $e;
                self::guardar($r);
            }

            return $resultado;
        }));
    }

    /** El propio emisor puede renunciar a su facultad (solo la quita: no escala privilegios). */
    public static function renunciar(Request $r, Cuenta $emisor, #[\SensitiveParameter] string $clave): void
    {
        AuditoriaAdmin::exigirDisponible();
        app(AlmacenPrivado::class)->bloqueado(InvitacionesAdmin::CERROJO, function () use ($emisor, $clave) {
            DB::transaction(function () use ($emisor, $clave) {
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:invitaciones'))");
                DB::selectOne("select pg_advisory_xact_lock(hashtext('anfeca:emisores'))");
                $c = Cuenta::query()->whereKey($emisor->id)->lockForUpdate()->firstOrFail();
                if (!self::claveValida($c, $clave) || !in_array(self::origen($c), ['nacional', 'otorgada'], true)) {
                    throw new \DomainException('no_autorizado');
                }
                $reg = self::registro();
                $reg['emisores'][(string) $c->id] = ['estado' => 'retirada', 'ident' => self::huella($c), 'persona' => (int) $c->usua_id_persona, 'por' => (int) $c->id, 'momento' => now()->toIso8601String(),
                    'gen' => (int) ($reg['emisores'][(string) $c->id]['gen'] ?? 0) + 1];
                self::guardar($reg);
            });
        });
        AuditoriaAdmin::registrar($r, 'plan_d_renunciar_emision', (int) $emisor->id, 'correcta');
    }
}
