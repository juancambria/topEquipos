<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index()
    {
        if (auth()->user()?->nivel === 1) {
            return redirect()->route('equipos.index');
        }

        return view('dashboard.index');
    }
}
