<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * F17-04 · Auditoría ESTRUCTURAL de solo lectura entre las cuatro fuentes: modelo PowerDesigner vigente (36 tablas), modelo físico de
 * 8088 (37), modelo físico institucional de referencia (38) y la base conectada. Compara tablas, atributos, tipo, longitud y nulabilidad.
 * No ejecuta DDL ni escribe. La estructura realmente instalada en producción NO se consulta desde aquí: la base conectada es la del
 * ambiente donde se ejecute el comando (laboratorio, réplica o servidor).
 *   --md=ruta   escribe la matriz en Markdown   ·   --json   salida JSON
 * Código de salida: 0 sin diferencias entre la base y la referencia de 38 tablas; 2 con diferencias.
 */
class AuditarModeloAnfeca extends Command
{
    protected $signature = 'anfeca:auditar-modelo {--json : Salida JSON} {--md= : Ruta del informe Markdown}';

    protected $description = 'Compara el modelo de 36, 37 y 38 tablas con la base conectada (solo lectura, F17-04).';

    public function handle(): int
    {
        require_once base_path('scripts/anfeca_8088/ModeloOficial.php');
        require_once base_path('scripts/anfeca_8088/ModeloFisico.php');
        $fuentes = [
            'pdm36' => \ModeloOficial::leer(database_path('sql/oficial/anfeca_modelo_36_tablas_vigente.sql'))['tablas'],
            'fisico37' => \ModeloFisico::leer(database_path('modelo_actual_8088/esquema.sql'))['tablas'],
            'fisico38' => \ModeloFisico::leer(database_path('sql/oficial/anfeca_modelo_38_tablas_vigente.sql'))['tablas'],
            'base' => $this->base(),
        ];
        // SERIAL = INT4 con secuencia: se normaliza para no reportar ruido.
        $norm = fn (array $t) => collect($t)->mapWithKeys(fn ($v, $k) => [strtolower($k) => collect($v['columnas'])->mapWithKeys(fn ($c, $n) => [strtolower($n) => [
            'tipo' => str_replace('SERIAL', 'INT4', strtoupper((string) $c['tipo'])), 'longitud' => $c['longitud'] ?? null, 'nulo' => (bool) $c['nulo']]])->all()])->all();
        $f = array_map($norm, $fuentes);
        $tablas = collect($f)->flatMap(fn ($t) => array_keys($t))->unique()->sort()->values()->all();
        $dif = [];
        foreach ($tablas as $t) {
            $presentes = array_keys(array_filter($f, fn ($x) => isset($x[$t])));
            if (count($presentes) < 4) {
                $dif[] = ['tipo' => 'tabla', 'tabla' => $t, 'columna' => null, 'presente_en' => $presentes, 'detalle' => 'no existe en: '.implode(', ', array_diff(array_keys($f), $presentes))];
            }
            $cols = collect($f)->flatMap(fn ($x) => array_keys($x[$t] ?? []))->unique()->all();
            foreach ($cols as $c) {
                $p = array_keys(array_filter($f, fn ($x) => isset($x[$t][$c])));
                if (count($p) < 4) {
                    $dif[] = ['tipo' => 'columna', 'tabla' => $t, 'columna' => $c, 'presente_en' => $p, 'detalle' => 'no existe en: '.implode(', ', array_diff(array_keys($f), $p))];
                    continue;
                }
                foreach (['tipo', 'longitud', 'nulo'] as $a) {
                    $vals = array_map(fn ($x) => $x[$t][$c][$a], $f);
                    if (count(array_unique(array_map('json_encode', $vals))) > 1) {
                        $dif[] = ['tipo' => $a, 'tabla' => $t, 'columna' => $c, 'presente_en' => array_keys($f), 'detalle' => json_encode($vals, JSON_UNESCAPED_UNICODE)];
                    }
                }
            }
        }
        $resumen = ['tablas' => array_map('count', $f), 'atributos' => array_map(fn ($x) => array_sum(array_map('count', $x)), $f), 'diferencias' => count($dif)];
        $r = ['resumen' => $resumen, 'diferencias' => $dif, 'nota' => 'Compatibilidad física NO es autorización institucional. La base conectada no es necesariamente la de producción.'];
        if ($this->option('md')) {
            file_put_contents((string) $this->option('md'), $this->markdown($r));
        }
        $this->line($this->option('json') || !$this->option('md') ? json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : 'Informe escrito en '.$this->option('md'));
        $baseVs38 = collect($dif)->contains(fn ($d) => in_array('base', $d['presente_en'], true) !== in_array('fisico38', $d['presente_en'], true)
            || ($d['tipo'] !== 'tabla' && $d['tipo'] !== 'columna' && ($v = json_decode($d['detalle'], true)) && json_encode($v['base']) !== json_encode($v['fisico38'])));

        return $baseVs38 ? 2 : 0;
    }

    /** @return array<string, array> tablas de la base conectada con la misma forma que los modelos */
    private function base(): array
    {
        $tipos = ['integer' => 'INT4', 'character varying' => 'VARCHAR', 'boolean' => 'BOOL', 'date' => 'DATE', 'time without time zone' => 'TIME', 'money' => 'MONEY',
            'bigint' => 'INT8', 'smallint' => 'INT2', 'text' => 'TEXT', 'numeric' => 'NUMERIC', 'timestamp without time zone' => 'TIMESTAMP'];
        $t = [];
        foreach (DB::select("select table_name, column_name, data_type, character_maximum_length, is_nullable from information_schema.columns where table_schema = 'public' order by table_name, ordinal_position") as $c) {
            $t[$c->table_name]['columnas'][$c->column_name] = ['tipo' => $tipos[$c->data_type] ?? strtoupper($c->data_type), 'longitud' => $c->character_maximum_length !== null ? (int) $c->character_maximum_length : null, 'nulo' => $c->is_nullable === 'YES'];
        }

        return $t;
    }

    private function markdown(array $r): string
    {
        $m = "# F17-04 · Auditoría estructural de cuatro fuentes (generada por `anfeca:auditar-modelo`)\n\n| Fuente | Tablas | Atributos |\n|---|---|---|\n";
        foreach ($r['resumen']['tablas'] as $k => $n) {
            $m .= "| {$k} | {$n} | {$r['resumen']['atributos'][$k]} |\n";
        }
        $m .= "\nFuentes: `pdm36` = `anfeca_modelo_36_tablas_vigente.sql`; `fisico37` = `database/modelo_actual_8088/esquema.sql`; `fisico38` = `anfeca_modelo_38_tablas_vigente.sql`; `base` = base conectada.\n\n## Diferencias ({$r['resumen']['diferencias']})\n\n| Tipo | Tabla | Atributo | Detalle |\n|---|---|---|---|\n";
        foreach ($r['diferencias'] as $d) {
            $m .= "| {$d['tipo']} | `{$d['tabla']}` | ".($d['columna'] ? "`{$d['columna']}`" : '—')." | {$d['detalle']} |\n";
        }

        return $m."\n> {$r['nota']}\n";
    }
}
