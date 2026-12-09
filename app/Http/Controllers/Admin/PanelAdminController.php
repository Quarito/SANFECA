<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\CuentasAdmin;
use App\Services\Admin\PanelTecnico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** F17-02 · Páginas y consultas del módulo técnico. Solo lectura; la autorización se vuelve a comprobar en cada acción (backend). */
class PanelAdminController extends Controller
{
    public function __construct(private readonly PanelTecnico $panel, private readonly CuentasAdmin $cuentas)
    {
    }

    private function pagina(string $vista, string $titulo, array $props)
    {
        return response()->view($vista, ['titulo' => $titulo, 'props' => $props]);
    }

    public function inicio(Request $r)
    {
        return $this->pagina('admin.inicio', 'Inicio', ['indicadores' => $this->panel->inicio($r->user())]);
    }

    public function usuarios(Request $r)
    {
        AutorizacionAdmin::exigir($r->user());
        $instituciones = \Illuminate\Support\Facades\DB::table('institucion')->orderBy('inst_zona')->orderBy('inst_nombre')->get(['inst_id_institucion as id', 'inst_nombre as nombre', 'inst_zona as zona'])
            ->map(fn ($i) => ['id' => (int) $i->id, 'nombre' => $i->nombre, 'zona' => app(\App\Services\Zonas\ZonasAnfeca::class)->resolver(null, null, null, $i->zona)->numero])->filter(fn ($i) => $i['zona'])->values()->all();

        return $this->pagina('admin.usuarios', 'Usuarios', [
            'urls' => ['datos' => route('admin.usuarios.datos'), 'reautenticar' => route('admin.reautenticar'), 'alta' => route('admin.usuarios.alta'), 'detalle' => url('/admin/usuarios/{id}/detalle'), 'operacion' => url('/admin/usuarios/{id}/{op}')],
            'puedeGestionar' => AutorizacionAdmin::administraUsuarios($r->user()),
            'perfiles' => [['valor' => 'superusuario', 'etiqueta' => 'Superusuario (Coordinación Nacional)'], ['valor' => 'coordinador', 'etiqueta' => 'Coordinador regional']],
            'zonas' => [1, 2, 3, 4, 5, 6, 7], 'instituciones' => $instituciones,
        ]);
    }

    public function usuariosDatos(Request $r): JsonResponse
    {
        AutorizacionAdmin::exigir($r->user());
        $f = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'rol' => ['nullable', 'in:superusuario,coordinador,admin,solicitante'], 'estatus' => ['nullable', 'in:ACTIVO,INACTIVO,DATOS_AUTORIZADOS'],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:100000'], 'por_pagina' => ['nullable', 'in:10,25,50']]);

        return response()->json($this->cuentas->listar($f));
    }

    public function usuarioDetalle(Request $r, int $id): JsonResponse
    {
        AutorizacionAdmin::exigir($r->user());

        return response()->json($this->cuentas->detalle($id));
    }

    public function seguimiento(Request $r)
    {
        return $this->pagina('admin.seguimiento', 'Seguimiento', ['seguimiento' => $this->panel->seguimiento($r->user())]);
    }

    public function diagnostico(Request $r)
    {
        return $this->pagina('admin.panel', 'Diagnóstico', ['titulo' => 'Diagnóstico', 'datos' => $this->panel->diagnostico($r->user())]);
    }

    public function sistema(Request $r)
    {
        return $this->pagina('admin.panel', 'Estado del sistema', ['titulo' => 'Estado del sistema', 'datos' => $this->panel->sistema($r->user())]);
    }

    public function incidencias(Request $r)
    {
        return $this->pagina('admin.incidencias', 'Incidencias', ['incidencias' => $this->panel->incidencias($r->user())]);
    }

    /** Reautenticación (contraseña propia) para abrir la ventana de operaciones sensibles. */
    public function reautenticar(Request $r): JsonResponse
    {
        AutorizacionAdmin::exigir($r->user());
        $d = $r->validate(['password' => ['required', 'string', 'max:200']]);
        if (!AutorizacionAdmin::reautenticar($r, $d['password'])) {
            return response()->json(['message' => 'La contraseña no es correcta.'], 422);
        }

        return response()->json(['reautenticado' => true, 'minutos' => AutorizacionAdmin::MINUTOS_REAUTENTICACION]);
    }
}
