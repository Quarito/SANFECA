<?php
// ANFECA · Laboratorio: emite una liga de recuperación válida (token firmado) para una cuenta ficticia «nav.*». Solo laboratorio.
require 'vendor/autoload.php';
$a = require 'bootstrap/app.php';
$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = Illuminate\Support\Facades\DB::table('usuario')->where('usua_nombre', 'like', 'nav.%')->first();
$u = App\Models\Cuenta::find($c->usua_id_usuario);
$servicio = app(App\Services\Anfeca\Autenticacion\RecuperacionCuentas::class);
$m = new ReflectionMethod($servicio, 'emitir');
$m->setAccessible(true);
echo $m->invoke($servicio, $u, $c->usua_nombre, time() + 3600), '|', $c->usua_nombre;
