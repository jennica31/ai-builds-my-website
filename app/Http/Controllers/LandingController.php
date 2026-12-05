<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function index(): View
    {
        return view('welcome', [
            'isAuthenticated' => Auth::check(),
        ]);
    }
}

