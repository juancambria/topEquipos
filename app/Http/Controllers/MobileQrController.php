<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class MobileQrController extends Controller
{
    public function index()
    {
        return view('mobile.home');
    }

    public function vinculacion(Request $request)
    {
        $request->attributes->set('mobile_qr', true);

        // La misma vista, filtros, tabla, lector y confirmación de la PC.
        return app(VinculacionQrController::class)->index($request);
    }
}
