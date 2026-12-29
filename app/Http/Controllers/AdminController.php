<?php

namespace App\Http\Controllers;

use App\Services\AdminDashboardStats;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function __construct(private AdminDashboardStats $stats) {}

    public function dashboard(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/Dashboard', [
            'stats' => $this->stats->summarize(),
        ]);
    }

    private function ensureAdmin(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(401);
        }
    }
}
