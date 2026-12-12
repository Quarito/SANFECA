<?php

namespace App\Services\Anfeca\Autenticacion;

use App\Models\Cuenta;
use App\Services\Admin\AutorizacionInicialAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\MandatoAdmin;
use App\Services\Anfeca\AlmacenPrivado;
use App\Notifications\EnlaceRecuperacion;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Recuperación de contraseña DIRECTA sobre el modelo institucional (sin Password Broker, sin tablas y sin guardar
 * tokens). La cuenta debe coincidir en CURP (PERSONA.PERS_CURP) y correo (USUARIO.USUA_NOMBRE y COMUNICACION
 * «Correo electrónico»). La respuesta pública es idéntica exista o no la cuenta.
 *
 * Token = base64url(usuario.expiración) + "." + HMAC-SHA256(APP_KEY derivada; usuario | expiración | correo |
 * hash vigente de USUA_CONTRASENIA). Propiedades:
 *  - criptográficamente seguro e infalsificable sin APP_KEY; caduca (60 min);
 *  - uso único: al restablecer, el hash de la contraseña cambia y todo token emitido antes deja de ser válido
 *    (también si la persona cambia su contraseña por otra vía);
 *  - no se guarda en ninguna parte (ni base, ni caché, ni archivos), así que no puede filtrarse desde el servidor;
 *  - los intentos se limitan con los limitadores «recuperacion» y «restablecer» (AppServiceProvider);
 *  - el enlace lleva el token en el fragmento (#t=…): no aparece en registros de Apache/Laravel ni en Referer;
 *  - concurrencia: restablecer() bloquea la fila de USUARIO (SELECT … FOR UPDATE) y vuelve a firmar con el hash leído
 *    tras el bloqueo; de dos usos simultáneos del mismo token solo el primero cambia la contraseña.
 * Limitación documentada: varios enlaces solicitados dentro de su vigencia son válidos hasta que uno se use.
 */
final class RecuperacionCuentas
{
    public const MINUTOS = 60;

    /** Vigencia de la liga de activación de una cuenta de coordinación. */
    public const HORAS_ACTIVACION = 24;

    public const PATRON_CURP = '/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/';

    /**
     * 1.1.1: la cuenta a recuperar la determina el IDENTIFICADOR DE ACCESO (correo completo del solicitante o identificador/alias administrativo) más la CURP; el correo institucional
     * confirmado de esa cuenta es solo el medio de comunicación. Una persona con perfil de solicitante y perfil administrativo recupera cada cuenta por separado.
     */
    public function enviar(string $curp, string $identificador): void
    {
        $identificador = ResolucionIdentificador::normalizar($identificador);
        [$cuenta, $destino] = $this->cuentaYCorreo($identificador);
        if (!$cuenta || mb_strtoupper((string) $cuenta->persona?->pers_curp) !== $curp) {
            return;   // misma respuesta pública: no se revela si existe la cuenta
        }
        $token = $this->emitir($cuenta, $identificador, now()->addMinutes(self::MINUTOS)->getTimestamp());
        // Token e identificador en el FRAGMENTO: el navegador no los envía al servidor (no quedan en registros ni en Referer).
        $enlace = route('password.reset').'#'.http_build_query(['t' => $token, 'e' => $identificador], '', '&', PHP_QUERY_RFC3986);
        // Se envía al terminar la respuesta (tiempo de respuesta uniforme) y SIEMPRE al buzón confirmado de ESA cuenta.
        \Illuminate\Support\defer(fn () => $this->notificar($cuenta, $destino, new EnlaceRecuperacion($enlace, self::MINUTOS)));
    }

    /**
     * Liga de activación de una cuenta de COORDINACIÓN (24 h, un solo uso). Reutiliza el mismo token firmado y la misma
     * pantalla de contraseña que la recuperación: queda atada al hash vigente de la contraseña, así que se invalida al
     * usarse y también cuando se emite una contraseña aleatoria nueva (nueva liga). No muestra ni guarda contraseñas.
     * Devuelve false si la cuenta no puede recibirla (inexistente, inactiva o sin correo confirmado).
     */
    public function enviarActivacionCoordinador(int $usuario): bool
    {
        $fila = DB::table('usuario')->where('usua_id_usuario', $usuario)->first();

        if (!$fila) {
            return false;
        }

        // 1.1.1: se activa EXACTAMENTE la cuenta del coordinador por su identificador (alias o correo), aunque la misma persona (o el mismo buzón) tenga una cuenta de solicitante.
        $identificador = ResolucionIdentificador::normalizar((string) $fila->usua_nombre);
        [$cuenta, $destino] = $this->cuentaYCorreo($identificador);

        if (!$cuenta || (int) $cuenta->usua_id_usuario !== $usuario || !$cuenta->esCoordinadorZona()) {
            return false;
        }

        $token = $this->emitir($cuenta, $identificador, now()->addHours(self::HORAS_ACTIVACION)->getTimestamp());
        $enlace = route('password.reset').'#'.http_build_query(['t' => $token, 'e' => $identificador], '', '&', PHP_QUERY_RFC3986);

        try {
            $this->notificar($cuenta, $destino, new \App\Notifications\EnlaceActivacionCoordinador($enlace, self::HORAS_ACTIVACION));
        } catch (\Throwable $e) {
            report($e);

            return false;   // nunca se informa «enviada» si el correo no pudo entregarse al transporte
        }

        return true;
    }

    public function restablecer(#[\SensitiveParameter] array $datos): bool
    {
        $email = ResolucionIdentificador::normalizar((string) $datos['email']);   // identificador de acceso (correo completo o alias)

        return DB::transaction(function () use ($datos, $email): bool {
            $cuenta = $this->validar((string) $datos['token'], $email, bloquear: true);
            if (!$cuenta) {
                return false;
            }
            DB::table('usuario')->where('usua_id_usuario', $cuenta->usua_id_usuario)
                ->update(['usua_contrasenia' => Hash::make((string) $datos['password'])]);

            return true;
        });
    }

    /** Cuenta del token si es auténtico, vigente, del mismo correo y emitido para la contraseña actual. */
    public function validar(#[\SensitiveParameter] string $token, string $email, bool $bloquear = false): ?Cuenta
    {
        if (!preg_match('/^([A-Za-z0-9_-]{4,64})\.([A-Za-z0-9_-]{43})$/', $token, $m)) {
            return null;
        }
        $carga = base64_decode(strtr($m[1], '-_', '+/'), true);
        if ($carga === false || !preg_match('/^(\d{1,10})\.(\d{10})$/', $carga, $c) || (int) $c[2] < now()->getTimestamp()) {
            return null;
        }
        $fila = DB::table('usuario')->where('usua_id_usuario', (int) $c[1])->when($bloquear, fn ($q) => $q->lockForUpdate())->first();
        if (!$fila || !ResolucionIdentificador::coincide((string) $fila->usua_nombre, $this->esAdministrativa((int) $fila->usua_id_rol), $email)) {
            return null;
        }
        $cuenta = Cuenta::find((int) $c[1]);
        [$confirmada, ] = $this->cuentaYCorreo($email);
        if (!$cuenta || !$confirmada || (int) $confirmada->usua_id_usuario !== (int) $cuenta->usua_id_usuario) {
            return null;
        }
        $esperado = $this->firma((int) $c[1], (int) $c[2], $email, (string) $fila->usua_contrasenia);

        return hash_equals($esperado, $m[2]) ? $cuenta : null;
    }

    private function emitir(Cuenta $cuenta, string $email, int $expira): string
    {
        $id = (int) $cuenta->usua_id_usuario;
        $hash = (string) DB::table('usuario')->where('usua_id_usuario', $id)->value('usua_contrasenia');
        $carga = rtrim(strtr(base64_encode("{$id}.{$expira}"), '+/', '-_'), '=');

        return $carga.'.'.$this->firma($id, $expira, $email, $hash);
    }

    private function firma(int $id, int $expira, string $email, string $hashContrasenia): string
    {
        $clave = hash_hmac('sha256', 'anfeca:recuperacion-contrasena', $this->claveAplicacion(), true);

        return rtrim(strtr(base64_encode(hash_hmac('sha256', "{$id}|{$expira}|{$email}|{$hashContrasenia}", $clave, true)), '+/', '-_'), '=');
    }

    private function claveAplicacion(): string
    {
        $k = (string) config('app.key');

        return Str::startsWith($k, 'base64:') ? base64_decode(substr($k, 7)) : $k;
    }

    private function esAdministrativa(int $rolId): bool
    {
        return in_array((string) DB::table('rol')->where('rol_id_rol', $rolId)->value('rol_nombre'), [Cuenta::ROL_COORDINADOR_NACIONAL, Cuenta::ROL_COORDINADOR_REGIONAL, Cuenta::ROL_ADMIN], true);
    }

    /**
     * Cuenta CORRECTA del identificador: exactamente UNA cuenta habilitada coincide (misma resolución que el acceso) y su persona tiene un correo institucional REGISTRADO que sirve de
     * buzón: el propio identificador si es un correo; si es un alias administrativo, el ÚNICO correo registrado de su persona cuya parte local es ese alias. Con coincidencias
     * múltiples o buzón ambiguo no se elige (respuesta pública idéntica y sin envío).
     *
     * @return array{0: ?Cuenta, 1: ?string} cuenta y correo de destino
     */
    private function cuentaYCorreo(string $identificador): array
    {
        $habilitadas = ResolucionIdentificador::habilitadas(ResolucionIdentificador::candidatas($identificador));
        $cuenta = $habilitadas->count() === 1 ? $habilitadas->first() : null;
        if (!$cuenta) {
            return [null, null];
        }
        $q = DB::table('comunicacion')->where('comu_id_persona', $cuenta->usua_id_persona)->where('comu_id_tipo_comunicacion', Catalogo::tipoComunicacion('CORREO'));
        if ($cuenta->rol === Cuenta::ROL_ADMIN) {
            $archivo = AutorizacionTecnica::archivoCuenta($cuenta->id);
            $registro = app(AlmacenPrivado::class)->leer($archivo);
            $p = $registro['autorizacion']['payload'] ?? [];
            if (($p['proposito'] ?? null) === MandatoAdmin::FIN) {
                if (!AutorizacionTecnica::vigente($cuenta)
                    || $identificador !== ResolucionIdentificador::normalizar($cuenta->usua_nombre)) return [null, null];
                $buzones = $q->pluck('comu_valor')->filter(fn ($email) =>
                    AutorizacionInicialAdmin::identidadCoincide($p, (string) $email))->unique();
                return $buzones->count() === 1 ? [$cuenta, $buzones->first()] : [null, null];
            }
        }
        if (str_contains($identificador, '@')) {
            $destino = (clone $q)->whereRaw('lower(comu_valor) = ?', [$identificador])->exists() ? $identificador : null;
        } else {
            $correos = (clone $q)->whereRaw("lower(split_part(comu_valor, '@', 1)) = ?", [$identificador])->pluck('comu_valor')->map(fn ($c) => mb_strtolower((string) $c))->unique()->values()->all();
            $destino = count($correos) === 1 ? $correos[0] : null;
        }

        return $destino === null ? [null, null] : [$cuenta, $destino];
    }

    /** Notifica a la cuenta cuando su identificador es el propio correo; si es alias administrativo, al buzón confirmado en COMUNICACION. */
    private function notificar(Cuenta $cuenta, string $destino, $notificacion): void
    {
        if (mb_strtolower($destino) === mb_strtolower((string) $cuenta->email)) {
            $cuenta->notify($notificacion);

            return;
        }
        \Illuminate\Support\Facades\Notification::route('mail', $destino)->notify($notificacion);
    }
}
