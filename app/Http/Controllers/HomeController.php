<?php

namespace App\Http\Controllers;

use App\Models\Installer;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            'installers' => Installer::public()->orderBy('name')->get(),
        ]);
    }
}
