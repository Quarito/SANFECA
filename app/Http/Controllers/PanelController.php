<?php

namespace App\Http\Controllers;

use App\Services\Anfeca\SolicitudActiva;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PanelController extends Controller
{
    public function index(Request $request, SolicitudActiva $activa): RedirectResponse
    {
        return redirect()->route($activa->rutaInicio($request->user()));
    }
}
