<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Services\Dashboard\DashboardService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, TenantContext $tenant, DashboardService $dashboard): View
    {
        return view('clinic.dashboard', [
            'clinic' => Clinic::findOrFail($tenant->id()),
            'metrics' => $dashboard->metrics($request->user()),
        ]);
    }
}
