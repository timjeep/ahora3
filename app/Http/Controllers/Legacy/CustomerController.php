<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerController extends Controller
{
    public function dashboard(Request $request)
    {
        return Inertia::render('customer/Dashboard');
    }
}
