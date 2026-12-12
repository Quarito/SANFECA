<?php

namespace App\Services\Admin;

use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

/** Mandato individual emitido fuera de línea. El operador no decide los destinatarios ni las facultades. */
final class MandatoAdmin
{
    public const CATALOGO = 'b0853998896d6f745bcfed565e36d05deadcfff9760c120d288d96b907891fca';

    public const FIN = 'invitacion_admin_delegada_v1';

    public static function verificar(array $doc, string $pem, bool $produccion): ?array
    {
        $pin = PoliticaAltaAdmin::huellaPublica($pem);
        if (!$pin || ($pin === PoliticaAltaAdmin::RAIZ) !== $produccion || count($doc) !== 2) {
            return null;
        }
        $p = AutorizacionInicialAdmin::payloadFirmado($doc, $pem);
        $origen = $produccion ? PoliticaAltaAdmin::ORIGEN : 'https://plan-d.test';
        if (!$p || count($p) !== 20 || ($p['catalogo'] ?? null) !== ($produccion ? self::CATALOGO : 'laboratorio') || ($p['proposito'] ?? null) !== self::FIN || ($p['origen'] ?? null) !== $origen
            || ($p['ambiente'] ?? null) !== ($produccion ? 'production' : 'local')
            || !is_string($p['id'] ?? null) || !preg_match('/^pd-[a-f0-9]{32}$/D', $p['id'])
            || !is_string($p['base'] ?? null) || !preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $p['base'])
            || (!$produccion && !in_array($p['base'], ['postgres', 'certificacion_anfeca_alta_qa'], true))
            || ($produccion && preg_match('/(_qa|_test|_lab)$/D', $p['base']))
            || !in_array($p['operacion'] ?? null, ['alta', 'recuperar'], true)
            || !in_array($p['facultades'] ?? null, [['tecnico'], ['tecnico','usuarios']], true)
            || !is_bool($p['propia_aprobada'] ?? null)) {
            return null;
        }
        foreach (['operador','persona_operadora','persona','usuario','desde','hasta'] as $campo) {
            if (!is_int($p[$campo] ?? null) || $p[$campo] < 0) return null;
        }
        if (!$p['operador'] || !$p['persona_operadora'] || !$p['desde'] || $p['hasta'] <= $p['desde']
            || ($p['usuario'] > 0) !== ($p['operacion'] === 'recuperar')
            || ($p['usuario'] && !$p['persona']) || $p['usuario'] === $p['operador']
            || ($p['persona'] === $p['persona_operadora'] && !$p['propia_aprobada'])) return null;

        foreach (['resolucion','identificador_operador','identificador_objetivo','persona_kdf'] as $campo) {
            if (!is_string($p[$campo] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $p[$campo])) return null;
        }
        $k = $p['correo_kdf'] ?? [];
        if (!is_array($k) || count($k) !== 3 || !is_string($k['salt'] ?? null) || strlen((string) base64_decode($k['salt'], true)) !== 16
            || !is_string($k['hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $k['hash'])
            || ($k['iteraciones'] ?? null) !== AutorizacionInicialAdmin::MIN_ITERACIONES) return null;

        return $p;
    }

    public static function contexto(array $doc): ?array
    {
        $prod = app()->environment('production');
        $p = self::verificar($doc, AutorizacionTecnica::llavePublica() ?? '', $prod);
        if (!$p || !app()->environment($p['ambiente']) || config('app.url') !== $p['origen']
            || request()->getSchemeAndHttpHost() !== $p['origen']
            || DB::selectOne('select current_database() as nombre', [], false)->nombre !== $p['base']) return null;

        return $p;
    }

    public static function operador(array $p): Cuenta
    {
        $u = Cuenta::find($p['operador']);
        $ahora = now()->timestamp;
        if (!$u || !$u->cuentaHabilitada() || !$u->personaActiva() || !$u->esCoordinadorNacional()
            || !$u->tieneAlcanceNacional() || (int) $u->usua_id_persona !== $p['persona_operadora']
            || hash('sha256', mb_strtolower($u->usua_nombre)) !== $p['identificador_operador']
            || $ahora < $p['desde'] || $ahora >= $p['hasta']) {
            throw new \DomainException('operador_no_habilitado');
        }

        return $u;
    }

    public static function identidad(array $p, string $curp, string $rfc): bool
    {
        return hash_equals($p['persona_kdf'], AutorizacionAltaIndependiente::personaKdf(
            $curp, $rfc, base64_decode($p['correo_kdf']['salt'], true)
        ));
    }

    /** El vínculo conserva el mandato firmado y el instante de ejecución incluso después de vencer la delegación. */
    public static function vigente(Cuenta $c, array $registro, array $rev): ?array
    {
        $p = self::contexto($registro['autorizacion'] ?? []);
        $momento = strtotime($registro['vinculado'] ?? '');
        if (!$p || !$momento || $momento < $p['desde'] || $momento >= $p['hasta']
            || $c->rol !== Cuenta::ROL_ADMIN || isset($rev['autorizaciones'][$p['id']])
            || ($p['usuario'] && $p['usuario'] !== $c->id)
            || ($p['persona'] && $p['persona'] !== (int) $c->usua_id_persona)
            || ($registro['usuario_id'] ?? null) !== $c->id || ($registro['persona_id'] ?? null) !== (int) $c->usua_id_persona
            || ($registro['version_vinculo'] ?? null) !== 2
            || !AutorizacionTecnica::vinculoAutentico($registro, $p, $p['origen'])) return null;

        $persona = DB::table('persona')->where('pers_id_persona', $c->usua_id_persona)->first();
        if (!$persona || !self::identidad($p, (string) $persona->pers_curp, (string) $persona->pers_rfc)) return null;
        if ($p['usuario'] && hash('sha256', mb_strtolower($c->usua_nombre)) !== $p['identificador_objetivo']) return null;
        $correos = DB::table('comunicacion')->where('comu_id_persona', $c->usua_id_persona)
            ->whereIn('comu_id_tipo_comunicacion', \App\Services\Anfeca\Catalogo::tiposComunicacion('CORREO'))->pluck('comu_valor');
        foreach ($correos as $correo) {
            if (AutorizacionInicialAdmin::identidadCoincide($p, $correo)) return $p;
        }

        return null;
    }
}
