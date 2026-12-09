<?php

namespace App\Services\Anfeca\Autenticacion;

use App\Models\Cuenta;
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

    public function enviar(string $curp, string $email): void
    {
        $cuenta = $this->cuentaConCorreoConfirmado($email);
        if (!$cuenta || mb_strtoupper((string) $cuenta->persona?->pers_curp) !== $curp) {
            return;   // misma respuesta pública: no se revela si existe la cuenta
        }
        $token = $this->emitir($cuenta, $email, now()->addMinutes(self::MINUTOS)->getTimestamp());
        // Token y correo en el FRAGMENTO: el navegador no los envía al servidor (no quedan en registros ni en Referer).
        $enlace = route('password.reset').'#'.http_build_query(['t' => $token, 'e' => $email], '', '&', PHP_QUERY_RFC3986);
        // Se envía al terminar la respuesta: el tiempo de respuesta no distingue cuentas existentes de inexistentes.
        \Illuminate\Support\defer(fn () => $cuenta->notify(new EnlaceRecuperacion($enlace, self::MINUTOS)));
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

        $email = mb_strtolower((string) $fila->usua_nombre);
        if (!str_contains($email, '@')) {   // cuenta administrativa almacenada como identificador local: el buzón es el correo registrado en COMUNICACION de su persona
            $correos = DB::table('comunicacion')->where('comu_id_persona', $fila->usua_id_persona)->where('comu_id_tipo_comunicacion', Catalogo::tipoComunicacion('CORREO'))
                ->whereRaw("lower(split_part(comu_valor, '@', 1)) = ?", [$email])->pluck('comu_valor')->unique()->all();
            $email = count($correos) === 1 ? mb_strtolower((string) $correos[0]) : $email;
        }
        $cuenta = $this->cuentaConCorreoConfirmado($email);

        if (!$cuenta || (int) $cuenta->usua_id_usuario !== $usuario || !$cuenta->esCoordinadorZona()) {
            return false;
        }

        $token = $this->emitir($cuenta, $email, now()->addHours(self::HORAS_ACTIVACION)->getTimestamp());
        $enlace = route('password.reset').'#'.http_build_query(['t' => $token, 'e' => $email], '', '&', PHP_QUERY_RFC3986);

        try {
            $cuenta->notify(new \App\Notifications\EnlaceActivacionCoordinador($enlace, self::HORAS_ACTIVACION));
        } catch (\Throwable $e) {
            report($e);

            return false;   // nunca se informa «enviada» si el correo no pudo entregarse al transporte
        }

        return true;
    }

    public function restablecer(#[\SensitiveParameter] array $datos): bool
    {
        $email = mb_strtolower(trim((string) $datos['email']));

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
        if (!$cuenta || !$this->cuentaConCorreoConfirmado($email)) {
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
     * Cuenta CORRECTA del correo: exactamente UNA cuenta habilitada coincide con el identificador (misma resolución que el acceso) y el correo está registrado en
     * COMUNICACION de SU persona. Con coincidencias múltiples no se elige (respuesta pública idéntica y sin envío).
     */
    private function cuentaConCorreoConfirmado(string $email): ?Cuenta
    {
        $habilitadas = ResolucionIdentificador::habilitadas(ResolucionIdentificador::candidatas($email));
        $cuenta = $habilitadas->count() === 1 ? $habilitadas->first() : null;
        $confirmado = $cuenta && DB::table('comunicacion')->where('comu_id_persona', $cuenta->usua_id_persona)
            ->where('comu_id_tipo_comunicacion', Catalogo::tipoComunicacion('CORREO'))
            ->whereRaw('lower(comu_valor) = ?', [$email])->exists();

        return $confirmado ? $cuenta : null;
    }
}
