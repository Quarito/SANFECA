<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * F17-04 · Auditoría ESTRUCTURAL de solo lectura. REFERENCIA PRINCIPAL: modelo institucional vigente de 38 tablas. Se conservan,
 * solo como antecedente histórico, el PowerDesigner anterior de 36 tablas y el modelo físico de 8088 (37). Compara tablas, atributos,
 * tipo, longitud y nulabilidad, y verifica individualmente las llaves foráneas, los índices y las secuencias asociados a cada elemento
 * que el modelo vigente incorpora respecto de los antecedentes.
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
        $m38 = \ModeloFisico::leer(database_path('sql/oficial/anfeca_modelo_38_tablas_vigente.sql'));
        foreach ($dif as &$d) {
            $d['clasificacion'] = $this->clasificar($d);
            $d['asociados'] = $this->asociados($d, $m38);
        }
        unset($d);
        $resumen = ['tablas' => array_map('count', $f), 'atributos' => array_map(fn ($x) => array_sum(array_map('count', $x)), $f), 'diferencias' => count($dif)];
        $r = ['resumen' => $resumen, 'diferencias' => $dif, 'nota' => 'La referencia principal es el modelo institucional vigente de 38 tablas; los de 36 y 37 son antecedentes históricos. Los elementos incorporados al modelo vigente no se clasifican como ampliaciones no autorizadas. La base conectada no es necesariamente la de producción.'];
        if ($this->option('md')) {
            file_put_contents((string) $this->option('md'), $this->markdown($r));
        }
        $this->line($this->option('json') || !$this->option('md') ? json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : 'Informe escrito en '.$this->option('md'));
        $baseVs38 = collect($dif)->contains(fn ($d) => in_array('base', $d['presente_en'], true) !== in_array('fisico38', $d['presente_en'], true)
            || ($d['tipo'] !== 'tabla' && $d['tipo'] !== 'columna' && ($v = json_decode($d['detalle'], true)) && json_encode($v['base']) !== json_encode($v['fisico38'])));

        return $baseVs38 ? 2 : 0;
    }

    /** Clasificación frente al modelo VIGENTE (38): un elemento presente en él y en la base es institucional. */
    private function clasificar(array $d): string
    {
        $en = $d['presente_en'];
        $v = in_array('fisico38', $en, true);
        $b = in_array('base', $en, true);
        if (in_array($d['tipo'], ['tipo', 'longitud', 'nulo'], true)) {
            $x = json_decode($d['detalle'], true);

            return json_encode($x['fisico38']) === json_encode($x['base'])
                ? 'definición del modelo vigente (38); la base coincide; difiere del antecedente de 36' : 'DIFERENCIA entre la base y el modelo vigente (38)';
        }

        return $v && $b ? 'incorporado al modelo vigente (38); presente en la base'
            : ($v ? 'DIFERENCIA: está en el modelo vigente (38) y falta en la base' : ($b ? 'DIFERENCIA: está en la base y no en el modelo vigente (38)' : 'antecedente histórico no vigente'));
    }

    /** FK, índices y secuencia asociados al elemento (38 → base): verificación individual. */
    private function asociados(array $d, array $m38): string
    {
        $t = $d['tabla'];
        $c = $d['columna'];
        $fks = array_values(array_filter($m38['fks'], fn ($k) => $k['tabla'] === $t && ($c === null || $k['columna'] === $c)));
        $ref = array_values(array_filter($m38['fks'], fn ($k) => $c === null && $k['referencia'] === $t));
        $idx = array_values(array_filter($m38['indices'], fn ($i) => $i['tabla'] === $t && ($c === null || in_array($c, $i['columnas'], true))));
        $bdFk = collect(DB::select("select conname from pg_constraint where contype = 'f' and connamespace = 'public'::regnamespace"))->pluck('conname')->all();
        $bdIx = collect(DB::select("select indexname from pg_indexes where schemaname = 'public'"))->pluck('indexname')->all();
        $seq = $c !== null && DB::selectOne("select 1 as x from information_schema.columns where table_schema='public' and table_name=? and column_name=? and column_default like 'nextval(%'", [$t, $c]) ? 'secuencia: sí' : null;
        $p = [];
        foreach (array_merge($fks, $ref) as $k) {
            $p[] = 'FK '.$k['nombre'].' → '.$k['referencia'].'.'.$k['columna_referencia'].': '.(in_array($k['nombre'], $bdFk, true) ? 'en la base' : 'FALTA en la base');
        }
        foreach ($idx as $i) {
            $p[] = 'índice '.$i['nombre'].': '.(in_array($i['nombre'], $bdIx, true) ? 'en la base' : 'FALTA en la base');
        }
        if ($seq) {
            $p[] = $seq;
        }

        return $p ? implode('; ', $p) : '—';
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
        $m = "# Auditoría estructural · referencia principal: modelo institucional vigente de 38 tablas (generada por `anfeca:auditar-modelo`)\n\n| Fuente | Tablas | Atributos |\n|---|---|---|\n";
        foreach ($r['resumen']['tablas'] as $k => $n) {
            $m .= "| {$k} | {$n} | {$r['resumen']['atributos'][$k]} |\n";
        }
        $m .= "\nFuentes: **`fisico38` = `anfeca_modelo_38_tablas_vigente.sql` (REFERENCIA VIGENTE)**; `base` = base conectada; antecedentes históricos (solo trazabilidad): `pdm36` = `anfeca_modelo_36_tablas_vigente.sql`, `fisico37` = `database/modelo_actual_8088/esquema.sql`.\n\n## Diferencias ({$r['resumen']['diferencias']})\n\n| Tipo | Tabla | Atributo | Detalle | Clasificación frente al modelo vigente (38) | FK / índices / secuencia (38 → base) |\n|---|---|---|---|---|---|\n";
        foreach ($r['diferencias'] as $d) {
            $m .= "| {$d['tipo']} | `{$d['tabla']}` | ".($d['columna'] ? "`{$d['columna']}`" : '—')." | {$d['detalle']} | {$d['clasificacion']} | {$d['asociados']} |\n";
        }

        return $m."\n> {$r['nota']}\n";
    }
}
