<?php

namespace App\Providers;

use App\Models\Cuenta;
use App\Services\Anfeca\Autenticacion\ProveedorCuentas;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // OBS-027: una sola lectura de convocatorias por petición.
        $this->app->scoped(\App\Services\Anfeca\Convocatorias::class);
        // Persistencia PROVISIONAL de incidencias de antecedentes (sustituible por otra implementación de la interfaz).
        $this->app->bind(\App\Services\Anfeca\RepositorioIncidencias::class, \App\Services\Anfeca\RepositorioIncidenciasArchivo::class);
        // H-20 / DT-001: persistencia de etapas detrás de una interfaz (hoy JSON privado; sustituible por PostgreSQL con autorización).
        $this->app->bind(\App\Services\Anfeca\RepositorioEtapas::class, \App\Services\Anfeca\RepositorioEtapasArchivo::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        // Transporte SMTP institucional ANFECA.
        \Illuminate\Support\Facades\Mail::extend('anfeca-smtp', function (array $config) {
            $transport = new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport(
                $config['host'],
                (int) $config['port'],
                false
            );

            $transport->setUsername($config['username']);
            $transport->setPassword($config['password']);
            $transport->setAuthenticators([
                new \Symfony\Component\Mailer\Transport\Smtp\Auth\CramMd5Authenticator()
            ]);

            $transport->getStream()->setTimeout(15);

            return $transport;
        });

        // Modelo físico = exclusivamente las 36 tablas del SQL oficial. Ningún comando de Laravel puede crear
        // (migrate → tabla migrations), vaciar ni volcar estructuras de la base institucional.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\CommandStarting::class, function ($evento) {
            $prohibidos = ['migrate', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'migrate:install',
                'db:wipe', 'schema:dump', 'session:table', 'cache:table', 'queue:table', 'queue:failed-table', 'queue:batches-table'];
            if (in_array($evento->command, $prohibidos, true)) {
                throw new \RuntimeException("«{$evento->command}» está deshabilitado: la base solo admite las 36 tablas del SQL oficial PowerDesigner.");
            }
        });

        Auth::provider('anfeca-cuentas', fn ($app, array $config) => new ProveedorCuentas($app['hash'], $config['model']));

        // V8: además del límite por IP (igual al anterior throttle:N,1),
        // se limita por cuenta para frenar intentos desde varias IP.
        $correo = fn (Request $r) => mb_strtolower(trim((string) $r->input('email')));

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login-ip:'.$r->ip()),
            Limit::perHour(15)->by('login-correo:'.$correo($r)),
        ]);

        RateLimiter::for('recuperacion', fn (Request $r) => [
            Limit::perMinute(3)->by('recuperacion-ip:'.$r->ip()),
            Limit::perHour(5)->by('recuperacion-correo:'.$correo($r)),
        ]);

        // Módulo de coordinación: perfiles con ROL institucional de coordinación (regional o superusuario académico), cuenta habilitada y persona activa.
        Gate::define('acceder-coordinacion', function (Cuenta $u) {
            // Capacidades por ROL institucional (sin depender de registros de PRIVILEGIO): ver Cuenta::puedeConsultarSolicitudes().
            if (!$u->esCoordinador() || !$u->puedeConsultarSolicitudes()) {
                return false;
            }

            if ($u->esCoordinadorNacional()) {
                return true;
            }

            $zonas = app(
                \App\Services\Coordinacion\AlcanceZona::class
            )->zonasAutorizadas($u);

            return is_array($zonas) && count($zonas) === 1;
        });

        Gate::policy(\App\Services\Anfeca\SolicitudVista::class, \App\Policies\SolicitudCertificacionPolicy::class);

        // F17-02: reautenticación del perfil técnico (contraseña propia): intentos limitados por usuario e IP.
        // Plan D · invitaciones administrativas: cubetas independientes (los límites numéricos `throttle:N,M` comparten cubeta por IP y se pisarían entre pantallas).
        RateLimiter::for('invitacion-operador', fn (Request $r) => [Limit::perMinute(10)->by('inv-op|'.($r->user()?->getAuthIdentifier() ?? $r->ip()))]);
        RateLimiter::for('invitacion-estado', fn (Request $r) => [Limit::perMinute(30)->by('inv-est|'.$r->ip())]);
        RateLimiter::for('invitacion-completar', fn (Request $r) => [Limit::perMinute(10)->by('inv-com|'.$r->ip()), Limit::perHour(40)->by('inv-com-h|'.$r->ip())]);
        RateLimiter::for('emisores', fn (Request $r) => [Limit::perMinute(10)->by('inv-em|'.($r->user()?->getAuthIdentifier() ?? $r->ip()))]);

        RateLimiter::for('reautenticacion', fn (Request $r) => [
            Limit::perMinute(5)->by('reauth-usuario:'.(int) $r->user()?->usua_id_usuario),
            Limit::perMinute(20)->by('reauth-ip:'.$r->ip()),
        ]);

        RateLimiter::for('restablecer', fn (Request $r) => [
            Limit::perMinute(5)->by('restablecer-ip:'.$r->ip()),
            Limit::perHour(10)->by('restablecer-correo:'.$correo($r)),
        ]);
    }
}
