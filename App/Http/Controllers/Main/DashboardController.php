<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Services\UsageMetrics;
use App\Services\WorkspaceDashboardData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('portal', ['locale' => $request->route('locale')]);
    }

    public function workspace(Request $request, UsageMetrics $usage, WorkspaceDashboardData $dashboard): Response
    {
        $data = $dashboard->forWorkspace($request->route('workspaceDashboard'), $request->user());
        $usage->recordDashboardVisit($request);

        return Inertia::render('Dashboard/Index', $data);
    }

    public function portal(): Response
    {
        return Inertia::render('Portal');
    }
}
