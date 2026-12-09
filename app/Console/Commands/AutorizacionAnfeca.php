<?php

namespace App\Console\Commands;

use App\Services\Anfeca\AutorizacionDatos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fase 17 · Operación de la autorización de datos personales (evidencia JSON por persona). No crea ni altera estructuras.
 *   diagnosticar       solo lectura: almacenamiento, integridad, pérdida probable y estatus de cuentas (código 1 si hay problemas graves).
 *   estatus            solo lectura: conteo de USUARIO.USUA_ESTATUS por perfil y casos que requieren decisión (sin datos personales).
 *   recuperar          resuelve evidencias pendientes por el testigo de commit (--simular: solo cuenta).
 *   tras-restauracion  marca como «ambigua» toda evidencia pendiente (ejecutar tras restaurar una copia).
 *   exportar-a-legado  REVERSIÓN: marca DATOS_AUTORIZADOS en cuentas ACTIVAS cuya autorización existe solo en JSON (--aplicar; simula por omisión).
 */
class AutorizacionAnfeca extends Command
{
    protected $signature = 'anfeca:autorizacion {accion : diagnosticar|estatus|recuperar|tras-restauracion|exportar-a-legado} {--simular : No escribe nada} {--aplicar : Aplica exportar-a-legado}';

    protected $description = 'Opera y verifica la autorización de datos personales como evidencia independiente del estatus de la cuenta (Fase 17).';

    public function handle(AutorizacionDatos $autorizacion): int
    {
        switch ($this->argument('accion')) {
            case 'diagnosticar':
                $r = $autorizacion->diagnosticar();
                $this->line(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

                return $r['graves'] === [] ? self::SUCCESS : self::FAILURE;
            case 'estatus':
                $this->line(json_encode($this->estatus(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

                return self::SUCCESS;
            case 'recuperar':
                $r = $autorizacion->recuperar(!$this->option('simular'));
                break;
            case 'tras-restauracion':
                $r = ['pendientes_marcadas_ambiguas' => $autorizacion->marcarPendientesAmbiguas(!$this->option('simular'))];
                break;
            case 'exportar-a-legado':
                $r = $autorizacion->exportarALegado((bool) $this->option('aplicar'));
                break;
            default:
                $this->error('Acción no válida.');

                return self::FAILURE;
        }
        $this->line(json_encode($r, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }

    /** Solo lectura y sin datos personales: conteos por perfil y estatus. */
    private function estatus(): array
    {
        $filas = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')
            ->selectRaw('r.rol_nombre as rol, u.usua_estatus as estatus, count(*) as n')->groupBy('r.rol_nombre', 'u.usua_estatus')
            ->orderBy('r.rol_nombre')->orderBy('u.usua_estatus')->get();
        $conteos = [];
        foreach ($filas as $f) {
            $conteos[] = ['rol' => $f->rol, 'estatus' => $f->estatus, 'cuentas' => (int) $f->n];
        }
        $historico = (string) config('anfeca_8088.estatus_usuario.AUTORIZADO');
        $coordinadoresConValorHistorico = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')
            ->where('u.usua_estatus', $historico)->where('r.rol_nombre', '<>', 'solicitante')->selectRaw('r.rol_nombre as rol, count(*) as n')->groupBy('r.rol_nombre')->get()
            ->map(fn ($f) => ['rol' => $f->rol, 'cuentas' => (int) $f->n])->all();

        // F17-03: simulación del cambio de efecto para cuentas ADMINISTRATIVAS con el valor histórico (sin nombres ni correos).
        $historicas = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')
            ->where('u.usua_estatus', $historico)->where('r.rol_nombre', '<>', 'solicitante')->orderBy('u.usua_id_usuario')
            ->get(['u.usua_id_usuario as id', 'r.rol_nombre as rol'])
            ->map(fn ($f) => [
                'usuario_id' => (int) $f->id, 'rol' => $f->rol,
                'acceso_antes' => $f->rol === 'superusuario' ? 'permitido (excepción nacional)' : ($f->rol === 'coordinador' ? 'BLOQUEADO' : 'no aplica (rol no reconocido como coordinador)'),
                'acceso_ahora' => in_array($f->rol, ['superusuario', 'coordinador'], true) ? 'permitido' : 'no aplica (rol no reconocido como coordinador)',
                'requiere_decision' => $f->rol === 'coordinador',
            ])->all();

        return [
            'cuentas_administrativas_con_valor_historico' => $historicas,
            'conteos' => $conteos,
            'coordinadores_con_DATOS_AUTORIZADOS' => $coordinadoresConValorHistorico,
            'estatus_desconocidos' => DB::table('usuario')->whereNotIn('usua_estatus', ['ACTIVO', 'INACTIVO', $historico])->count(),
            'bandera_autorizacion_json' => (bool) config('anfeca_8088.autorizacion_datos_json.activa'),
        ];
    }
}
