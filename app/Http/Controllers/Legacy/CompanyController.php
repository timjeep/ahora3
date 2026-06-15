<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function dashboard(Request $request)
    {
        return Inertia::render('company/Dashboard');
    }
}
